<?php

use App\Http\Controllers\AuthController;
use App\Http\Middleware\CheckTokenVersion;
use Illuminate\Support\Facades\Route;

Route::post('/auth/login', [AuthController::class, 'login']);
Route::post('/auth/refresh', [AuthController::class, 'refresh']);
Route::post('/auth/forgot-password', [AuthController::class, 'forgot']);
Route::get('/auth/reset-password/{token}', [AuthController::class, 'showResetForm'])
    ->name('password.reset');
Route::post('/auth/reset-password', [AuthController::class, 'resetPassword']);

Route::middleware('auth:api')->group(function () {
    Route::middleware([CheckTokenVersion::class])->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/me', [AuthController::class, 'me']);
    });
});
