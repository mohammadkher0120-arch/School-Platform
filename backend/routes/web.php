<?php

use App\Http\Controllers\AuthenticationController;
use App\Http\Controllers\PasswordController;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::prefix('api/auth')->group(function (): void {
    // The frontend calls this once before its first write. The response carries the XSRF-TOKEN cookie, whose value it
    // sends back in the X-XSRF-TOKEN header of every POST, PUT, PATCH and DELETE.
    Route::get('csrf-cookie', fn () => response()->noContent())->middleware('throttle:api');

    Route::post('login', [AuthenticationController::class, 'login']);

    Route::post('forgot-password', [PasswordController::class, 'forgot'])->middleware('throttle:password-reset');
    Route::post('reset-password', [PasswordController::class, 'reset'])->middleware('throttle:password-reset');
    Route::post('password', [PasswordController::class, 'change'])->middleware(['auth:web', EnsureUserIsActive::class, 'throttle:password-change']);
    Route::post('logout', [AuthenticationController::class, 'logout'])->middleware('auth:web');
    Route::get('me', [AuthenticationController::class, 'me'])->middleware(['auth:web', EnsureUserIsActive::class]);
});
