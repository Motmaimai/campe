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

/** Operational report (counts). Sales figures appear only with reports.branch. */
#[Layout('components.layouts.staff', ['title' => 'Báo cáo'])]
final class StaffReports extends Component
{
    #[Locked]
    public int $branchId;

    #[Url]
    public string $range = 'today';

    public function mount(): void
    {
        $this->branchId = StaffBranch::current($this->user())->id;
    }

    public function render(StaffOperationsService $ops): View
    {
        $branch = BranchScope::resolve($this->user(), $this->branchId);
        $today = $branch->today()->toImmutable();
        $from = match ($this->range) {
            '7d' => $today->subDays(6), '30d' => $today->subDays(29), default => $today
        };

        return view('livewire.staff.reports', [
            'branch' => $branch,
            'report' => $ops->report($this->user(), $branch, $from->shiftTimezone($branch->timezone), $today->shiftTimezone($branch->timezone)),
            'from' => $from,
            'to' => $today,
        ]);
    }

    private function user(): User
    {
        /** @var User */
        return auth()->user();
    }
}
