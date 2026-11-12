<?php

declare(strict_types=1);

namespace App\Livewire\Account;

use App\Enums\Reservation\ReservationStatus;
use App\Models\Branch;
use App\Models\Reservation;
use App\Services\Stay\FolioService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** The customer's reservations: search, filters (URL-synced), cards on phones, rows on desktop. */
final class TripList extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: 'all')]
    public string $tab = 'all';

    #[Url(except: '')]
    public string $branch = '';

    #[Url(except: '')]
    public string $from = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    public function clear(): void
    {
        $this->reset(['search', 'tab', 'branch', 'from']);
        $this->resetPage();
    }

    /** @return array<string, string> */
    public static function tabs(): array
    {
        return ['all' => __('Tất cả'), 'upcoming' => __('Sắp tới'), 'active' => __('Đang lưu trú'), 'done' => __('Đã hoàn thành'), 'cancelled' => __('Đã hủy')];
    }

    private function query(): Builder
    {
        $q = Reservation::query()->where('user_id', auth()->id());

        match ($this->tab) {
            'upcoming' => $q->whereIn('status', [ReservationStatus::PendingPayment, ReservationStatus::Confirmed]),
            'active' => $q->where('status', ReservationStatus::CheckedIn),
            'done' => $q->where('status', ReservationStatus::CheckedOut),
            'cancelled' => $q->whereIn('status', [ReservationStatus::Cancelled, ReservationStatus::Expired, ReservationStatus::NoShow]),
            default => null,
        };

        if (($term = trim($this->search)) !== '') {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
            $q->where(fn (Builder $w) => $w->where('code', 'like', $like)->orWhere('guest_name', 'like', $like)->orWhere('guest_phone', 'like', $like));
        }

        if ($this->branch !== '' && ctype_digit($this->branch)) {
            $q->where('branch_id', (int) $this->branch);
        }

        if ($this->from !== '' && preg_match('/^\d{4}-\d{2}$/', $this->from)) {
            $q->where('check_out', '>=', $this->from.'-01')->where('check_in', '<', date('Y-m-d', strtotime($this->from.'-01 +1 month')));
        }

        return $q;
    }

    public function render(FolioService $folios): View
    {
        $reservations = $this->query()
            ->with(['branch', 'accommodationType', 'units', 'payments.refunds', 'orders.items', 'charges', 'nightsBreakdown'])
            // Active first, then upcoming by arrival, then the rest newest first.
            ->orderByRaw('CASE status WHEN ? THEN 0 WHEN ? THEN 1 WHEN ? THEN 1 ELSE 2 END', [ReservationStatus::CheckedIn->value, ReservationStatus::Confirmed->value, ReservationStatus::PendingPayment->value])
            ->orderByRaw('CASE WHEN status IN (?, ?) THEN check_in END ASC', [ReservationStatus::Confirmed->value, ReservationStatus::PendingPayment->value])
            ->orderByDesc('check_in')
            ->paginate(10);

        $branchIds = Reservation::query()->where('user_id', auth()->id())->distinct()->pluck('branch_id');

        return view('livewire.account.trip-list', [
            'reservations' => $reservations,
            'folios' => $reservations->getCollection()->mapWithKeys(fn (Reservation $r) => [$r->id => $folios->for($r)]),
            'branches' => Branch::query()->whereIn('id', $branchIds)->orderBy('name')->pluck('name', 'id')->all(),
            'months' => collect(range(-6, 6))->mapWithKeys(fn (int $i) => [now()->addMonths($i)->format('Y-m') => __('Tháng :m/:y', ['m' => now()->addMonths($i)->format('n'), 'y' => now()->addMonths($i)->format('Y')])])->all(),
            'tabs' => self::tabs(),
            'filtered' => $this->search !== '' || $this->branch !== '' || $this->from !== '' || $this->tab !== 'all',
        ]);
    }
}
