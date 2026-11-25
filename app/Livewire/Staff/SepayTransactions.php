<?php

declare(strict_types=1);

namespace App\Livewire\Staff;

use App\Enums\Payment\SepayEventResult;
use App\Enums\User\Permission;
use App\Models\User;
use App\Services\Payment\SepayReconciliationService;
use App\Support\BranchScope;
use App\Support\StaffBranch;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.staff', ['title' => 'Giao dịch SePay'])]
final class SepayTransactions extends Component
{
    use WithPagination;

    #[Locked]
    public ?int $staffBranchId = null;

    #[Url(as: 'q')]
    public string $search = '';

    public ?int $branchId = null;

    public string $from = '';

    public string $through = '';

    public string $result = '';

    public function mount(): void
    {
        $user = $this->user();
        abort_unless($user->hasPermission(Permission::SepayTransactionsView), 403);
        if (request()->routeIs('staff.sepay')) {
            $this->staffBranchId = StaffBranch::current($user)->id;
        } else {
            abort_unless($user->role->canAccessAdmin(), 403);
            $this->branchId = BranchScope::defaultBranchId($user);
        }

        $today = CarbonImmutable::today($this->timezone());
        $this->from = $today->subDays(6)->toDateString();
        $this->through = $today->toDateString();
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['search', 'branchId', 'from', 'through', 'result'], true)) {
            $this->resetPage();
        }
    }

    public function refreshTransactions(): void
    {
        $this->resetPage();
    }

    public function render(SepayReconciliationService $service): View
    {
        $user = $this->user();
        abort_unless($user->hasPermission(Permission::SepayTransactionsView), 403);
        abort_unless($this->staffBranchId !== null || $user->role->canAccessAdmin(), 403);

        $branchId = $this->staffBranchId ?? $this->branchId;
        $valid = Validator::make(['from' => $this->from, 'through' => $this->through], [
            'from' => ['required', 'date_format:Y-m-d'],
            'through' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ])->passes();
        $events = $summary = null;
        $error = null;

        if ($valid) {
            $from = CarbonImmutable::parse($this->from, $this->timezone())->startOfDay();
            $through = CarbonImmutable::parse($this->through, $this->timezone())->startOfDay();
            if ($from->diffInDays($through) > 92) {
                $error = 'Chọn khoảng thời gian tối đa 93 ngày.';
            } else {
                $query = $service->query($user, $branchId, $from, $through);
                $search = mb_substr(trim($this->search), 0, 100);
                $result = SepayEventResult::tryFrom($this->result);
                $query->when($search !== '', fn (Builder $query) => $query->where(
                    fn (Builder $scope) => $scope->where('event_id', 'like', '%'.$search.'%')
                        ->orWhere('payload->referenceCode', 'like', '%'.$search.'%')
                        ->orWhere('payload->content', 'like', '%'.$search.'%')
                        ->orWhereHas('payment', fn (Builder $payment) => $payment->where('reference', 'like', '%'.$search.'%')),
                ))->when($result, fn (Builder $query) => $query->where('sepay_result', $result));

                $summary = $service->summary($query);
                $events = $query->with('payment.branch:id,name')->latest('created_at')->orderByDesc('id')->paginate(25);
            }
        } else {
            $error = 'Chọn ngày bắt đầu và kết thúc hợp lệ.';
        }

        return view($this->staffBranchId === null ? 'livewire.staff.sepay-admin' : 'livewire.staff.sepay-transactions', [
            'events' => $events,
            'summary' => $summary,
            'filterError' => $error,
            'branches' => $this->staffBranchId === null ? BranchScope::options($user) : [],
            'timezone' => $this->timezone(),
            'results' => SepayEventResult::cases(),
        ]);
    }

    private function timezone(): string
    {
        return (string) config('campe.display_timezone', 'Asia/Ho_Chi_Minh');
    }

    private function user(): User
    {
        return auth()->user();
    }
}
