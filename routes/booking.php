<?php

declare(strict_types=1);

use App\Http\Controllers\Account\AccountController;
use App\Http\Controllers\Account\OrderController;
use App\Http\Controllers\Account\ProfileController;
use App\Http\Controllers\Account\ReservationController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\Public\BranchServiceController;
use App\Http\Controllers\Public\QrOrderingController;
use App\Http\Controllers\SandboxPaymentController;
use Illuminate\Support\Facades\Route;

/*
| Public booking & menu pages (browsing needs no account)
*/
Route::get('/co-so/{branch:slug}/luu-tru', [BranchServiceController::class, 'rooms'])->name('branches.rooms');
Route::get('/co-so/{branch:slug}/thuc-don', [BranchServiceController::class, 'menu'])->name('branches.menu');
Route::get('/quet-ma/{token}', [QrOrderingController::class, 'menu'])->where('token', '[0-9a-f]{64}')
    ->middleware('throttle:90,1')->name('qr.menu');
Route::get('/quet-ma/{token}/thanh-toan', [QrOrderingController::class, 'checkout'])->where('token', '[0-9a-f]{64}')
    ->middleware('throttle:orders')->name('qr.checkout');
Route::get('/quet-ma/don/{code}', [QrOrderingController::class, 'track'])
    ->middleware(['signed', 'throttle:60,1'])->name('qr.orders.track');
Route::get('/service-qr/{location}/print', [QrOrderingController::class, 'print'])->whereNumber('location')
    ->middleware(['auth', 'throttle:60,1'])->name('qr.print');
// Both owners and authorized branch operators can view invoices.
Route::get('/invoices/{kind}/{code}', InvoiceController::class)->where('kind', 'stay|order')->middleware(['auth', 'throttle:60,1'])->name('invoices.show');

/*
| Customer area — everything below is scoped to the signed-in user
*/
Route::middleware(['auth', 'can:access-customer-area'])->group(function (): void {
    Route::get('/checkout/stay/{branch:slug}', [BranchServiceController::class, 'stayCheckout'])->name('checkout.stay');
    Route::get('/checkout/order/{branch:slug}', [BranchServiceController::class, 'orderCheckout'])->name('checkout.order');

    Route::get('/account', AccountController::class)->name('account');
    Route::middleware('auth.session')->prefix('account')->name('account.')->group(function (): void {
        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile');
        Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::put('/password', [ProfileController::class, 'password'])->middleware('throttle:6,1')->name('password.update');
    });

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

    Route::get('/payments/{payment:reference}/pay', [PaymentController::class, 'pay'])->name('payments.pay');

    // Development-only hosted page of the sandbox gateway.
    Route::get('/payments/sandbox/{reference}', [SandboxPaymentController::class, 'show'])->name('payments.sandbox.show');
    Route::post('/payments/sandbox/{reference}', [SandboxPaymentController::class, 'complete'])->middleware('throttle:orders')->name('payments.sandbox.complete');
});
