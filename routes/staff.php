<?php

declare(strict_types=1);

use App\Http\Controllers\Pos\PosPrintController;
use App\Http\Controllers\Staff\HandoverFileController;
use App\Http\Controllers\Staff\PaymentProofController;
use App\Http\Controllers\Staff\StaffDashboardController;
use App\Http\Controllers\Staff\WorkforceController;
use App\Livewire\Handover\SignHandover;
use App\Livewire\Pos\CustomerDisplay;
use App\Livewire\Pos\PosOrders;
use App\Livewire\Pos\PosTerminal;
use App\Livewire\Staff\HandoverChecklist;
use App\Livewire\Staff\ReservationBoard;
use App\Livewire\Staff\ReservationDetail;
use App\Livewire\Staff\SepayTransactions;
use App\Livewire\Staff\StaffPerformance;
use App\Livewire\Staff\StaffReceipts;
use App\Livewire\Staff\StaffReports;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
| Staff Operations Portal — Branch Staff, Branch Admin, Super Admin (middleware "staff").
| Every screen also checks its own permission and the branch (StaffBranch / BranchScope).
*/
Route::middleware(['auth', 'staff', 'throttle:240,1'])->prefix('staff')->name('staff.')->group(function (): void {
    Route::redirect('/', '/staff/dashboard')->name('home');
    Route::get('/dashboard', StaffDashboardController::class)->name('dashboard');
    Route::get('/attendance', [WorkforceController::class, 'index'])->name('attendance');
    Route::post('/attendance/{action}', [WorkforceController::class, 'change'])
        ->whereIn('action', ['punch', 'request', 'review', 'swap', 'swap-reply', 'swap-review'])
        ->middleware('throttle:30,1')->name('attendance.change');

    // Existing POS module, moved from /pos (same components and services).
    Route::get('/pos', PosTerminal::class)->name('pos');
    Route::get('/orders', PosOrders::class)->name('orders');
    Route::get('/orders/{order:code}/print', PosPrintController::class)->name('orders.print');
    Route::get('/orders/{order:code}/display', CustomerDisplay::class)->name('orders.display');

    Route::get('/reservations', ReservationBoard::class)->name('reservations');
    Route::get('/reservations/{reservation:code}', ReservationDetail::class)->name('reservations.show');
    Route::get('/check-in', ReservationBoard::class)->defaults('board', 'check-in')->name('check-in');
    Route::get('/check-out', ReservationBoard::class)->defaults('board', 'check-out')->name('check-out');

    Route::get('/handovers/{handover}', HandoverChecklist::class)->name('handovers.show');
    Route::get('/handovers/{handover}/customer', SignHandover::class)->defaults('mode', 'in_person')->name('handovers.customer');
    Route::get('/handovers/{handover}/pdf', [HandoverFileController::class, 'pdf'])->name('handovers.pdf');
    Route::get('/handovers/{handover}/items/{item}/photos/{index}', [HandoverFileController::class, 'photo'])
        ->whereNumber(['item', 'index'])->name('handovers.photo');

    Route::get('/payments/{reference}/proof', PaymentProofController::class)->where('reference', '[A-Z0-9]+')->name('payments.proof');

    Route::get('/receipts', StaffReceipts::class)->name('receipts');
    Route::get('/sepay', SepayTransactions::class)->name('sepay');
    Route::get('/reports', StaffReports::class)->name('reports');
    Route::get('/performance', StaffPerformance::class)->name('performance');
});

/*
| Guest signing on their own phone: signed, expiring URL + single-use token (checked again on every action).
*/
Route::get('/handover/{handover}/sign', SignHandover::class)->middleware(['signed', 'throttle:30,1'])->name('handover.sign');
Route::get('/handover/{handover}/pdf', [HandoverFileController::class, 'customerPdf'])->middleware(['auth', 'throttle:30,1'])->name('handover.pdf');

/*
| Legacy POS URLs (GET only): permanent redirect, query string kept. The target
| applies auth + staff + pos.operate; no POST endpoint ever existed here
| (POS actions run through Livewire), so nothing can be re-submitted.
*/
Route::middleware(['auth', 'staff'])->group(function (): void {
    Route::get('/pos', fn (Request $r) => redirect()->to(route('staff.pos', $r->query()), 301))->name('pos.terminal');
    Route::get('/pos/orders', fn (Request $r) => redirect()->to(route('staff.orders', $r->query()), 301))->name('pos.orders');
    Route::get('/pos/orders/{code}/print', fn (Request $r, string $code) => redirect()->to(route('staff.orders.print', ['order' => $code] + $r->query()), 301))
        ->where('code', '[A-Z0-9]+')->name('pos.print');
});
