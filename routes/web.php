<?php

declare(strict_types=1);

use App\Http\Controllers\PaymentWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/payments/webhooks/{gateway}', PaymentWebhookController::class)
    ->where('gateway', '[a-z_]+')
    ->middleware('throttle:webhooks')
    ->name('payments.webhook');

Route::get('/payments/sandbox/{reference}', fn () => abort(501))->name('payments.sandbox.show');
Route::get('/login', fn () => abort(501))->name('login');
Route::get('/account', fn () => abort(501))->name('account');
