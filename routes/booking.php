<?php

declare(strict_types=1);

use App\Http\Controllers\Account\AccountController;
use App\Http\Controllers\Account\OrderController;
use App\Http\Controllers\Account\ReservationController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\Public\BranchServiceController;
use App\Http\Controllers\SandboxPaymentController;
use Illuminate\Support\Facades\Route;

/*
| Public booking & menu pages (browsing needs no account)
*/
Route::get('/branches/{branch:slug}/rooms', [BranchServiceController::class, 'rooms'])->name('branches.rooms');
Route::get('/branches/{branch:slug}/menu', [BranchServiceController::class, 'menu'])->name('branches.menu');

/*
| Customer area — everything below is scoped to the signed-in user
*/
Route::middleware('auth')->group(function (): void {
    Route::get('/checkout/stay/{branch:slug}', [BranchServiceController::class, 'stayCheckout'])->name('checkout.stay');
    Route::get('/checkout/order/{branch:slug}', [BranchServiceController::class, 'orderCheckout'])->name('checkout.order');

    Route::get('/account', AccountController::class)->name('account');

    Route::get('/reservations', [ReservationController::class, 'index'])->name('reservations.index');
    Route::get('/reservations/{reservation:code}', [ReservationController::class, 'show'])->name('reservations.show');
    Route::get('/reservations/{reservation:code}/check-in', [ReservationController::class, 'checkIn'])->name('reservations.checkin');
    Route::get('/reservations/{reservation:code}/check-out', [ReservationController::class, 'checkOut'])->name('reservations.checkout');
    Route::post('/reservations/{reservation:code}/cancel', [ReservationController::class, 'cancel'])->name('reservations.cancel');
    Route::post('/reservations/{reservation:code}/pay', [ReservationController::class, 'pay'])->middleware('throttle:bookings')->name('reservations.pay');
    Route::post('/reservations/{reservation:code}/review', [ReservationController::class, 'review'])->middleware('throttle:bookings')->name('reservations.review');

    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{order:code}', [OrderController::class, 'show'])->name('orders.show');
    Route::post('/orders/{order:code}/pay', [OrderController::class, 'pay'])->middleware('throttle:orders')->name('orders.pay');

    Route::get('/invoices/{kind}/{code}', InvoiceController::class)->where('kind', 'stay|order')->middleware('throttle:60,1')->name('invoices.show');

    Route::get('/payments/{payment:reference}/pay', [PaymentController::class, 'pay'])->name('payments.pay');

    // Development-only hosted page of the sandbox gateway.
    Route::get('/payments/sandbox/{reference}', [SandboxPaymentController::class, 'show'])->name('payments.sandbox.show');
    Route::post('/payments/sandbox/{reference}', [SandboxPaymentController::class, 'complete'])->middleware('throttle:orders')->name('payments.sandbox.complete');
});
