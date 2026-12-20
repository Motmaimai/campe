<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegistrationController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\Auth\SocialLoginController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [SessionController::class, 'create'])->name('login');
    Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:login');
    Route::get('/register', [RegistrationController::class, 'create'])->name('register');
    Route::post('/register', [RegistrationController::class, 'store'])->middleware('throttle:login');
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:login')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:login')->name('password.store');

    // Customer sign-in with Google (docs/SOCIAL_LOGIN.md).
    Route::get('/auth/google/redirect', [SocialLoginController::class, 'redirect'])->middleware('throttle:20,1')->name('auth.google.redirect');
    Route::get('/auth/google/callback', [SocialLoginController::class, 'callback'])->middleware('throttle:20,1')->name('auth.google.callback');
});

Route::post('/logout', [SessionController::class, 'destroy'])->middleware('auth')->name('logout');
