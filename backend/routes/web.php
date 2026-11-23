<?php

use App\Http\Controllers\AuthenticationController;
use App\Http\Controllers\PasswordController;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::prefix('api/auth')->group(function (): void {
    Route::post('login', [AuthenticationController::class, 'login']);

    Route::post('forgot-password', [PasswordController::class, 'forgot'])->middleware('throttle:password-reset');
    Route::post('reset-password', [PasswordController::class, 'reset'])->middleware('throttle:password-reset');
    Route::post('password', [PasswordController::class, 'change'])->middleware(['auth:web', EnsureUserIsActive::class, 'throttle:password-change']);
    Route::post('logout', [AuthenticationController::class, 'logout'])->middleware('auth:web');
    Route::get('me', [AuthenticationController::class, 'me'])->middleware(['auth:web', EnsureUserIsActive::class]);
});
