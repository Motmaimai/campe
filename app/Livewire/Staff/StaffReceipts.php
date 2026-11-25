<?php

declare(strict_types=1);

namespace App\Livewire\Staff;

use App\Enums\User\Permission;
use App\Models\User;
use App\Services\Staff\StaffOperationsService;
use App\Support\BranchScope;
use App\Support\StaffBranch;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Reprint receipts, show a bill to the guest, open stay/order invoices. */
#[Layout('components.layouts.staff', ['title' => 'Hóa đơn'])]
final class StaffReceipts extends Component
{
    use WithPagination;

    #[Locked]
    public int $branchId;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'loai')]
    public string $kind = 'orders';

    #[Url(as: 'ngay')]
    public string $date = '';

    public int $perPage = 25;

    public function mount(): void
    {
        $this->branchId = StaffBranch::current($this->user())->id;
    }

    public function updated(string $field): void
    {
        if (in_array($field, ['search', 'kind', 'date', 'perPage'], true)) {
            $this->resetPage();
        }
    }

    public function selectKind(string $kind): void
    {
        abort_unless(in_array($kind, ['orders', 'stays'], true), 404);
        $this->kind = $kind;
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('date', 'search');
        $this->resetPage();
    }

    public function render(StaffOperationsService $ops): View
    {
        $user = $this->user();
        $branch = BranchScope::resolve($user, $this->branchId);
        abort_unless($user->hasPermission(Permission::OrdersView), 403);
        $canViewStays = $user->hasPermission(Permission::ReservationsView);
        $kind = $this->kind === 'stays' && $canViewStays ? 'stays' : 'orders';
        $validDate = Validator::make(['date' => $this->date], ['date' => 'nullable|date_format:Y-m-d'])->passes();
        $date = $validDate && $this->date !== '' ? CarbonImmutable::parse($this->date, $branch->timezone) : null;
        $perPage = in_array($this->perPage, [25, 50, 100], true) ? $this->perPage : 25;

        return view('livewire.staff.receipts', [
            'branch' => $branch, 'activeKind' => $kind, 'canViewStays' => $canViewStays,
            'receipts' => $validDate ? $ops->receipts($user, $branch, $kind, $this->search, $date, $perPage) : null,
        ]);
    }

    private function user(): User
    {
        /** @var User */
        return auth()->user();
    }
}
