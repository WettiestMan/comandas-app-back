# Comandas App Back

Backend desacoplado para la gestión de restaurante (comandas, cocina, inventario y más). Realizado con Laravel 13

## Stack

- PHP + Laravel 13
- PostgreSQL
- php-open-source-saver/jwt-auth (autenticación JWT)
- pint (linting)
- phpunit (testing)

## Agentic Development

Este proyecto cuenta con [Laravel Boost](https://laravel.com/docs/ai) para asistir con el desarrollo de la aplicación. Boost es un conjunto de herramientas y habilidades que ayudan a los agentes a construir aplicaciones Laravel siguiendo las mejores prácticas.

Instálalo con los siguientes comandos:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

## Configuración del proyecto

Para ejecutar el proyecto localmente (una vez clonado), asegúrate de tener instalado PHP, Composer y PostgreSQL. Luego, sigue estos pasos:

- Instala las dependencias de Composer:

```bash
composer install
```

- configura el archivo `.env` con tus credenciales de base de datos y otros parámetros necesarios. Puedes copiar el archivo de ejemplo `.env.example`:

```bash
cp .env.example .env
```

```pwsh
Copy-Item .env.example .env
```

> Nota: también considera modificar la variable FRONTEND_URL en el archivo `.env` para que apunte a la URL de tu frontend (por ejemplo, `http://localhost:5173`).

- Genera la clave de la aplicación:

```bash
php artisan key:generate
```

- Crea la base de datos en PostgreSQL y ejecuta las migraciones:

```bash
createdb comandas_software -U <tu_usuario>
php artisan migrate --seed
```

- Genera las credenciales JWT para la autenticación:

```bash
php artisan jwt:generate-certs --force --algo=rsa --bits=4096 --sha=512
```

- Ejecuta la aplicación localmente:

```bash
php artisan serve
```

- Para el restablecimiento de contraseñas, asegúrate de configurar un servicio de correo electrónico en tu archivo `.env`. Actualmente, el proyecto emplea el proveedor SMTP de Gmail para enviar correos electrónicos. Puedes configurar las variables `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` y `MAIL_ENCRYPTION` en tu archivo `.env` según tus necesidades.

- El envío de correos electrónicos para el restablecimiento de contraseñas está implementado de tal manera que cargue las solicitues en cola para su posterior envío. Para procesar la cola de correos electrónicos, ejecuta el siguiente comando en una terminal separada (o en un proceso en segundo plano):

```bash
php artisan queue:work
```

## Otros comandos

Puedes utilizar pint para formatear el código. Puedes usarlo de la siguiente manera:

```bash
vendor/bin/pint --dirty --format agent
```
