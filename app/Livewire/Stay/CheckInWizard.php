<?php

declare(strict_types=1);

namespace App\Livewire\Stay;

use App\Data\CheckInDetails;
use App\Exceptions\Domain\DomainException;
use App\Models\Reservation;
use App\Services\Reservation\ReservationService;
use App\Services\Stay\FolioService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Online check-in in six short steps (one decision per screen on a phone).
 * Submitting only *requests* check-in: staff verify the guest at the desk.
 */
final class CheckInWizard extends Component
{
    public const STEPS = 6;

    #[Locked]
    public string $code;

    public int $step = 1;

    public string $guestName = '';

    public string $guestPhone = '';

    public int $guests = 1;

    public string $arrivalTime = '';

    public string $note = '';

    public bool $confirmed = false;

    public function mount(Reservation $reservation): void
    {
        abort_unless($reservation->user_id === auth()->id(), 404);
        $this->code = $reservation->code;

        $details = (array) $reservation->checkin_details;
        $this->guestName = (string) ($details['guest_name'] ?? $reservation->guest_name);
        $this->guestPhone = (string) ($details['guest_phone'] ?? $reservation->guest_phone);
        $this->guests = (int) ($details['guests'] ?? $reservation->guests);
        $this->arrivalTime = (string) ($details['arrival_time'] ?? '');
        $this->note = (string) ($details['note'] ?? '');
    }

    /** @return array<string, mixed> */
    protected function rulesFor(int $step): array
    {
        return match ($step) {
            2 => [
                'guestName' => ['required', 'string', 'min:2', 'max:120'],
                'guestPhone' => ['required', 'string', 'max:20', 'regex:/^[0-9+\s().-]{8,20}$/'],
            ],
            3 => [
                'guests' => ['required', 'integer', 'min:1', 'max:'.$this->capacity()],
                'arrivalTime' => ['nullable', 'date_format:H:i'],
                'note' => ['nullable', 'string', 'max:300'],
            ],
            6 => ['confirmed' => ['accepted']],
            default => [],
        };
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return ['guestName' => __('họ và tên'), 'guestPhone' => __('số điện thoại'), 'guests' => __('số khách'), 'arrivalTime' => __('giờ đến dự kiến'), 'note' => __('ghi chú'), 'confirmed' => __('xác nhận')];
    }

    public function next(): void
    {
        $rules = $this->rulesFor($this->step);
        if ($rules !== []) {
            $this->validate($rules);
        }

        $this->step = min(self::STEPS, $this->step + 1);
    }

    public function back(): void
    {
        $this->step = max(1, $this->step - 1);
    }

    public function incrementGuests(): void
    {
        $this->guests = min($this->capacity(), $this->guests + 1);
    }

    public function decrementGuests(): void
    {
        $this->guests = max(1, $this->guests - 1);
    }

    public function submit(ReservationService $reservations): void
    {
        $this->validate([...$this->rulesFor(2), ...$this->rulesFor(3), ...$this->rulesFor(6)]);

        try {
            $reservations->requestCheckIn(auth()->user(), $this->reservation(), new CheckInDetails(
                trim($this->guestName), trim($this->guestPhone), $this->guests, $this->arrivalTime ?: null, trim($this->note) ?: null,
            ));
        } catch (DomainException $e) {
            $this->addError('submit', __($e->getMessage()));

            return;
        }

        $this->redirectRoute('reservations.checkin', ['reservation' => $this->code]);
    }

    private function capacity(): int
    {
        $r = $this->reservation();

        return $r->accommodationType->max_guests * $r->quantity;
    }

    private function reservation(): Reservation
    {
        return Reservation::query()->where('user_id', auth()->id())->where('code', $this->code)
            ->with(['branch', 'accommodationType', 'units'])->firstOrFail();
    }

    public function render(FolioService $folios): View
    {
        $reservation = $this->reservation();

        return view('livewire.stay.check-in-wizard', [
            'reservation' => $reservation,
            'folio' => $folios->for($reservation),
            'capacity' => $reservation->accommodationType->max_guests * $reservation->quantity,
            'open' => $reservation->onlineCheckInOpen(),
            'requested' => $reservation->checkin_requested_at !== null,
        ]);
    }
}
