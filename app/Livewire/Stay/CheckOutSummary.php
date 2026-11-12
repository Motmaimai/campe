<?php

declare(strict_types=1);

namespace App\Livewire\Stay;

use App\Enums\Reservation\ReservationStatus;
use App\Exceptions\Domain\DomainException;
use App\Models\Reservation;
use App\Services\Reservation\ReservationService;
use App\Services\Stay\FolioService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Check-out: what the stay cost, what is left to pay, and the request staff confirm. Polls while waiting. */
final class CheckOutSummary extends Component
{
    #[Locked]
    public string $code;

    public function mount(Reservation $reservation): void
    {
        abort_unless($reservation->user_id === auth()->id(), 404);
        $this->code = $reservation->code;
    }

    public function requestCheckOut(ReservationService $reservations): void
    {
        try {
            $reservations->requestCheckOut(auth()->user(), $this->reservation());
        } catch (DomainException $e) {
            $this->addError('request', __($e->getMessage()));
        }
    }

    private function reservation(): Reservation
    {
        return Reservation::query()->where('user_id', auth()->id())->where('code', $this->code)
            ->with(['branch', 'accommodationType', 'units', 'nightsBreakdown'])->firstOrFail();
    }

    public function render(FolioService $folios): View
    {
        $reservation = $this->reservation();

        return view('livewire.stay.check-out-summary', [
            'reservation' => $reservation,
            'folio' => $folios->for($reservation),
            'waiting' => $reservation->status === ReservationStatus::CheckedIn && $reservation->checkout_requested_at !== null,
            'done' => $reservation->status === ReservationStatus::CheckedOut,
        ]);
    }
}
