<?php

declare(strict_types=1);

use App\Http\Controllers\PaymentWebhookController;
use App\Http\Controllers\Pos\PosPrintController;
use App\Http\Controllers\Public\BranchController;
use App\Http\Controllers\Public\DestinationController;
use App\Http\Controllers\Public\HomeController;
use App\Http\Controllers\Public\SearchController;
use App\Http\Controllers\Public\SitemapController;
use App\Livewire\Pos\PosOrders;
use App\Livewire\Pos\PosTerminal;
use Illuminate\Support\Facades\Route;

/*
| Public website
*/
Route::get('/', HomeController::class)->name('home');
Route::get('/search', SearchController::class)->name('search');
Route::get('/destinations', [DestinationController::class, 'index'])->name('destinations.index');
Route::get('/destinations/{province:slug}', [DestinationController::class, 'province'])->name('destinations.province');
Route::get('/branches/{branch:slug}', [BranchController::class, 'show'])->name('branches.show');
Route::get('/branches/{branch:slug}/experience', [BranchController::class, 'experience'])->name('branches.experience');
Route::view('/policies', 'public.policies')->name('policies');
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('/robots.txt', [SitemapController::class, 'robots'])->name('robots');

/*
| Payments
*/
Route::post('/payments/webhooks/{gateway}', PaymentWebhookController::class)
    ->where('gateway', '[a-z_]+')
    ->middleware('throttle:webhooks')
    ->name('payments.webhook');

require __DIR__.'/booking.php';
require __DIR__.'/auth.php';

/*
| Branch POS (counter sales) — staff only; every action re-checks pos.operate + branch.
*/
Route::middleware(['auth', 'throttle:120,1'])->prefix('pos')->name('pos.')->group(function (): void {
    Route::get('/', PosTerminal::class)->name('terminal');
    Route::get('/orders', PosOrders::class)->name('orders');
    Route::get('/orders/{order:code}/print', PosPrintController::class)->name('print');
});
