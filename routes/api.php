<?php

use App\Http\Middleware\CheckTokenVersion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;

Route::post('/login', [AuthController::class, 'login']);
Route::post('/refresh', [AuthController::class, 'refresh']);
Route::post('/forgot', [AuthController::class, 'forgot']);

Route::middleware('auth:api')->group(function() {
    Route::middleware([CheckTokenVersion::class])->group(function() {
        Route::post('/logout', [AuthController::class, 'logout']);
    });
});
