<?php

declare(strict_types=1);

namespace App\Http\Controllers\Account;

use App\Enums\Handover\HandoverStatus;
use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentPurpose;
use App\Enums\Payment\PaymentStatus;
use App\Enums\Reservation\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Services\Payment\PaymentService;
use App\Services\Reservation\ReservationService;
use App\Services\Review\ReviewService;
use App\Services\Stay\FolioService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The signed-in customer's own reservations. Every lookup is scoped to the owner. */
final class ReservationController extends Controller
{
    public function show(Request $request, string $reservation, PaymentService $payments, ReviewService $reviews, FolioService $folios): View
    {
        $reservation = $this->owned($request, $reservation)->load([
            'branch.province', 'accommodationType', 'nightsBreakdown', 'units', 'payments.refunds', 'review',
            'orders' => fn ($q) => $q->with('items')->latest(), 'invoices' => fn ($q) => $q->latest('id'),
            'handovers' => fn ($q) => $q->whereIn('status', [HandoverStatus::Completed, HandoverStatus::Disputed])->whereNotNull('pdf_path'),
        ]);
        $pending = $reservation->status === ReservationStatus::PendingPayment
            ? $reservation->payments->where('purpose', PaymentPurpose::Initial)->firstWhere('status', PaymentStatus::Pending)
            : null;
        $folio = $folios->for($reservation);

        return view('account.reservations.show', [
            'reservation' => $reservation,
            'phase' => $reservation->stayPhase(),
            'folio' => $folio,
            'pendingPayment' => $pending,
            'canPayBalance' => ! $folio->isSettled() && in_array($reservation->status, [ReservationStatus::Confirmed, ReservationStatus::CheckedIn, ReservationStatus::CheckedOut], true),
            'canReview' => $reviews->canReview($request->user(), $reservation),
            'canCancel' => in_array($reservation->status, [ReservationStatus::PendingPayment, ReservationStatus::Confirmed], true)
                && $reservation->branch->today()->lt($reservation->check_in),
            'canOrder' => $reservation->status === ReservationStatus::CheckedIn && $reservation->branch->isOrderable(),
        ]);
    }

    public function index(Request $request): View
    {
        return view('account.reservations.index');
    }

    /** Online check-in wizard (the Livewire component re-scopes to the owner on every request). */
    public function checkIn(Request $request, string $reservation): View
    {
        return view('account.reservations.checkin', ['reservation' => $this->owned($request, $reservation)->load('branch')]);
    }

    /** Check-out summary, balance payment and request. */
    public function checkOut(Request $request, string $reservation): View
    {
        return view('account.reservations.checkout', ['reservation' => $this->owned($request, $reservation)->load('branch')]);
    }

    public function cancel(Request $request, string $reservation, ReservationService $service): RedirectResponse
    {
        $reservation = $this->owned($request, $reservation);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        $service->cancel($reservation, $request->user(), $data['reason'] ?? 'Cancelled by guest');

        return redirect()->route('reservations.show', $reservation)->with('status', 'Your reservation has been cancelled.');
    }

    public function pay(Request $request, string $reservation, ReservationService $service): RedirectResponse
    {
        $reservation = $this->owned($request, $reservation);
        $data = $request->validate(['method' => ['required', Rule::enum(PaymentMethod::class)]]);

        $payment = $service->retryPayment($request->user(), $reservation, PaymentMethod::from($data['method']));

        return redirect()->route('payments.pay', $payment);
    }

    public function review(Request $request, string $reservation, ReviewService $reviews): RedirectResponse
    {
        $reservation = $this->owned($request, $reservation);
        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'title' => ['nullable', 'string', 'max:120'],
            'body' => ['required', 'string', 'min:20', 'max:2000'],
        ]);

        $reviews->submit($request->user(), $reservation, (int) $data['rating'], $data['title'] ?? null, $data['body']);

        return redirect()->route('reservations.show', $reservation)->with('status', 'Thank you! Your review will appear once the team has checked it.');
    }

    private function owned(Request $request, string $code): Reservation
    {
        return Reservation::query()->where('user_id', $request->user()->id)->where('code', $code)->firstOrFail();
    }
}
