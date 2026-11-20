<?php

declare(strict_types=1);

namespace App\Livewire\Staff;

use App\Models\Branch;
use App\Models\User;
use App\Services\Staff\StaffOperationsService;
use App\Support\BranchScope;
use App\Support\StaffBranch;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** /staff/reservations, /staff/check-in, /staff/check-out — one list, different starting tab. */
#[Layout('components.layouts.staff', ['title' => 'Đặt chỗ'])]
final class ReservationBoard extends Component
{
    use WithPagination;

    #[Locked]
    public int $branchId;

    #[Locked]
    public ?string $board = null;

    #[Url]
    public string $tab = 'arrivals';

    #[Url(as: 'q')]
    public string $search = '';

    public function mount(?string $board = null): void
    {
        $this->branchId = StaffBranch::current($this->user())->id;
        $this->board = $board;

        $valid = ['all' => true] + StaffOperationsService::BOARD_TABS;

        $this->tab = match (true) {
            $board === 'check-in' => 'arrivals',
            $board === 'check-out' => 'departures',
            // A search from the dashboard looks across every tab until one is picked.
            $this->search !== '' && request()->query('tab') === null => 'all',
            default => array_key_exists($this->tab, $valid) ? $this->tab : 'arrivals',
        };
    }

    public function updating(string $name): void
    {
        if (in_array($name, ['tab', 'search'], true)) {
            $this->resetPage();
        }
    }

    public function render(StaffOperationsService $ops): View
    {
        $branch = $this->branch();
        $tabs = ['all' => 'Tất cả'] + StaffOperationsService::BOARD_TABS;
        $tab = array_key_exists($this->tab, $tabs) ? $this->tab : 'arrivals';

        return view('livewire.staff.reservation-board', [
            'branch' => $branch,
            'tabs' => $tabs,
            'counts' => $ops->tabCounts($this->user(), $branch),
            'today' => $branch->today(),
            'reservations' => $ops->board($this->user(), $branch, $tab, $this->search ?: null)
                ->when($tab === 'all', fn ($q) => $q->latest('check_in'))
                ->paginate(20),
            'heading' => match ($this->board) {
                'check-in' => 'Nhận phòng',
                'check-out' => 'Trả phòng',
                default => 'Đặt chỗ & nhận/trả phòng',
            },
        ])->title(match ($this->board) {
            'check-in' => 'Nhận phòng', 'check-out' => 'Trả phòng', default => 'Đặt chỗ'
        });
    }

    private function branch(): Branch
    {
        return BranchScope::resolve($this->user(), $this->branchId);
    }

    private function user(): User
    {
        /** @var User */
        return auth()->user();
    }
}
