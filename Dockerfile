FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-interaction --prefer-dist --no-scripts --no-dev --optimize-autoloader

FROM php:8.4-apache
RUN apt-get update && apt-get install -y --no-install-recommends libsqlite3-dev libpq-dev libonig-dev libxml2-dev libcurl4-openssl-dev \
    && docker-php-ext-install pdo_sqlite pdo_pgsql pgsql mbstring xml curl opcache \
    && rm -rf /var/lib/apt/lists/*

# Enable Apache mod_rewrite and mod_headers
RUN a2enmod rewrite headers

WORKDIR /app

ENV PORT=8000

COPY docker/php/php-production.ini /usr/local/etc/php/conf.d/production.ini
COPY docker/apache/port.conf /etc/apache2/ports.conf
COPY docker/apache/apache-vhost.conf /etc/apache2/sites-available/000-default.conf

COPY --from=vendor /app/vendor ./vendor
COPY . .

RUN mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views bootstrap/cache \
    && php artisan package:discover --ansi \
    && chown -R www-data:www-data storage bootstrap/cache

EXPOSE 8000

# Apache master needs to run as root for its configuration. It will
# spawn child processes that will run as www-data, so we don't need to change the user here (I believe).
CMD ["sh", "-c", "rm -f /etc/apache2/mods-enabled/mpm_*.load /etc/apache2/mods-enabled/mpm_*.conf && a2enmod mpm_prefork && php artisan optimize && exec apache2-foreground"]
