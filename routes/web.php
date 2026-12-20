<?php

declare(strict_types=1);

use App\Http\Controllers\PaymentWebhookController;
use App\Http\Controllers\Public\AnalyticsController;
use App\Http\Controllers\Public\ArticleController;
use App\Http\Controllers\Public\BranchController;
use App\Http\Controllers\Public\DestinationController;
use App\Http\Controllers\Public\HomeController;
use App\Http\Controllers\Public\ReferralController;
use App\Http\Controllers\Public\SearchController;
use App\Http\Controllers\Public\SitemapController;
use Illuminate\Support\Facades\Route;

/*
| Public website
*/
Route::get('/', HomeController::class)->name('home');
Route::get('/tim-kiem', SearchController::class)->name('search');
Route::get('/diem-den', [DestinationController::class, 'index'])->name('destinations.index');
Route::get('/diem-den/{province:slug}', [DestinationController::class, 'province'])->name('destinations.province');
Route::get('/co-so/{branch:slug}', [BranchController::class, 'show'])->name('branches.show');
Route::get('/co-so/{branch:slug}/trai-nghiem', [BranchController::class, 'experience'])->name('branches.experience');
Route::get('/co-so/{branch:slug}/luu-tru/{stay}', [BranchController::class, 'accommodation'])->name('branches.accommodation');
Route::view('/chinh-sach', 'public.policies')->name('policies');
Route::get('/tin-tuc', [ArticleController::class, 'index'])->name('articles.index');
Route::get('/tin-tuc/chuyen-muc/{category:slug}', [ArticleController::class, 'category'])->name('articles.category');
Route::get('/tin-tuc/the/{tag}', [ArticleController::class, 'tag'])->where('tag', '[a-z0-9-]{1,60}')->name('articles.tag');
Route::get('/tin-tuc/{article:slug}', [ArticleController::class, 'show'])->name('articles.show');
Route::get('/gioi-thieu/{code}', ReferralController::class)->where('code', '[A-Za-z0-9]{4,16}')
    ->middleware('throttle:60,1')->name('referral.visit');
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('/sitemaps/{group}/{page}.xml', [SitemapController::class, 'segment'])
    ->whereIn('group', ['pages', 'branches', 'stays', 'articles'])->whereNumber('page')->name('sitemap.segment');
Route::get('/robots.txt', [SitemapController::class, 'robots'])->name('robots');

Route::post('/website-analytics/events', [AnalyticsController::class, 'events'])
    ->middleware('throttle:90,1,analytics-events')->block(5, 3)->name('analytics.events');
Route::post('/website-analytics/consent', [AnalyticsController::class, 'consent'])
    ->middleware('throttle:20,1,analytics-consent')->block(5, 3)->name('analytics.consent');

/*
| Payments
*/
Route::post('/payments/webhooks/{gateway}', PaymentWebhookController::class)
    ->where('gateway', '[a-z_]+')
    ->middleware('throttle:webhooks')
    ->name('payments.webhook');

require __DIR__.'/booking.php';
require __DIR__.'/public-legacy.php';
require __DIR__.'/auth.php';

require __DIR__.'/staff.php';
