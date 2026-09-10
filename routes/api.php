<?php

use App\Http\Controllers\AuthController;
use App\Http\Middleware\CheckTokenVersion;
use Illuminate\Support\Facades\Route;

Route::post('/auth/login', [AuthController::class, 'login']);
Route::post('/auth/refresh', [AuthController::class, 'refresh']);
Route::post('/auth/forgot', [AuthController::class, 'forgot']);

Route::middleware('auth:api')->group(function () {
    Route::middleware([CheckTokenVersion::class])->group(function () {
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);
    });
});
