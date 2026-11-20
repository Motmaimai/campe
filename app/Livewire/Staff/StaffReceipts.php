<?php

declare(strict_types=1);

namespace App\Livewire\Staff;

use App\Models\User;
use App\Services\Staff\StaffOperationsService;
use App\Support\BranchScope;
use App\Support\StaffBranch;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Reprint receipts, show a bill to the guest, open stay/order invoices. */
#[Layout('components.layouts.staff', ['title' => 'Hóa đơn'])]
final class StaffReceipts extends Component
{
    #[Locked]
    public int $branchId;

    #[Url(as: 'q')]
    public string $search = '';

    public function mount(): void
    {
        $this->branchId = StaffBranch::current($this->user())->id;
    }

    public function render(StaffOperationsService $ops): View
    {
        $branch = BranchScope::resolve($this->user(), $this->branchId);

        return view('livewire.staff.receipts', ['branch' => $branch] + $ops->receipts($this->user(), $branch, $this->search ?: null));
    }

    private function user(): User
    {
        /** @var User */
        return auth()->user();
    }
}
