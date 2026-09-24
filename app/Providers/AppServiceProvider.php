<?php

namespace App\Providers;

use App\Models\Table;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        ResetPassword::createUrlUsing(function (User $user, string $token): string {
            return rtrim(config('app.frontend_url'), '/').'/reset-password?'.http_build_query([
                'email' => $user->getEmailForPasswordReset(),
                'token' => $token,
            ]);
        });

        Route::bind('table', function (string $value): Table {
            $table = Table::query()->find($value);
            if ($table === null) {
                throw new NotFoundHttpException('La mesa no existe.');
            }

            return $table;
        });
    }
}
