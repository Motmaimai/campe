<?php

declare(strict_types=1);

namespace App\Livewire\Booking;

use App\Data\StayPeriod;
use App\Enums\Accommodation\AccommodationKind;
use App\Exceptions\Domain\InvalidStayDates;
use App\Models\Branch;
use App\Services\Reservation\BranchAvailabilityService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Availability search for one branch. Results are informational; the booking
 * itself re-checks availability under a lock in ReservationService.
 */
final class StaySearch extends Component
{
    #[Locked]
    public int $branchId;

    #[Locked]
    public bool $showCatalog = false;

    #[Url(as: 'check_in', except: '')]
    public string $checkIn = '';

    #[Url(as: 'check_out', except: '')]
    public string $checkOut = '';

    #[Url(except: 2)]
    public int $guests = 2;

    #[Url(as: 'stay', except: '')]
    public string $kind = '';

    public function mount(Branch $branch, bool $showCatalog = false): void
    {
        $this->branchId = $branch->id;
        $this->showCatalog = $showCatalog;
        $this->guests = max(1, min($this->guests, 20));
    }

    public function render(BranchAvailabilityService $availability): View
    {
        $branch = Branch::query()->with([
            'accommodationTypes' => fn ($query) => $query->active()->with('amenities'),
        ])->findOrFail($this->branchId);
        $this->guests = max(1, min((int) $this->guests, 20));

        $period = null;
        $error = null;
        $results = collect();
        $kind = AccommodationKind::tryFrom($this->kind);

        if ($this->checkIn !== '' && $this->checkOut !== '') {
            try {
                $period = StayPeriod::fromDates($this->checkIn, $this->checkOut, $branch->today());
                $results = $availability->search($branch, $period, $this->guests, $kind);
            } catch (InvalidStayDates $e) {
                $error = $e->getMessage();
            }
        }

        return view('livewire.booking.stay-search', [
            'branch' => $branch,
            'period' => $period,
            'error' => $error,
            'results' => $results,
            'catalog' => $kind === null ? $branch->accommodationTypes : $branch->accommodationTypes->where('kind', $kind),
            'today' => $branch->today()->toDateString(),
            'kindOptions' => [
                ['value' => '', 'label' => __('Tất cả loại chỗ ở')],
                ...$branch->accommodationTypes->pluck('kind')->unique()
                    ->map(fn (AccommodationKind $k) => ['value' => $k->value, 'label' => __($k->getLabel())])->values()->all(),
            ],
        ]);
    }
}
