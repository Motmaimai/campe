<?php

declare(strict_types=1);

namespace App\Livewire\Staff;

use App\Enums\Staff\ReferralChannel;
use App\Exceptions\Domain\DomainException;
use App\Models\Branch;
use App\Models\Commission;
use App\Models\ReferralLink;
use App\Models\User;
use App\Services\Performance\KpiService;
use App\Services\Performance\ReferralService;
use App\Services\Performance\StaffIncentivePolicyService;
use App\Support\BranchScope;
use App\Support\StaffBranch;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * "Hiệu suất & hoa hồng" in /staff: the staff member's own monthly KPI and
 * their referral links and commissions. Managers rate, finalize and pay in
 * /admin (Filament), never here.
 */
#[Layout('components.layouts.staff', ['title' => 'Hiệu suất & hoa hồng'])]
final class StaffPerformance extends Component
{
    #[Locked]
    public int $branchId;

    #[Url]
    public string $tab = 'kpi';

    #[Url]
    public string $month = '';

    public string $linkChannel = 'facebook';

    public string $linkLabel = '';

    public string $claimCode = '';

    public string $claimChannel = 'facebook';

    public string $claimNote = '';

    public function mount(): void
    {
        $this->branchId = StaffBranch::current($this->user())->id;
        $this->tab = in_array($this->tab, ['kpi', 'hoa-hong'], true) ? $this->tab : 'kpi';
    }

    public function createLink(ReferralService $referrals): void
    {
        $this->validate([
            'linkChannel' => ['required', Rule::enum(ReferralChannel::class)],
            'linkLabel' => ['nullable', 'string', 'max:80'],
        ], [], ['linkChannel' => 'kênh', 'linkLabel' => 'ghi chú']);

        $this->attempt(function () use ($referrals): void {
            $link = $referrals->createLink($this->user(), $this->branch(), ReferralChannel::from($this->linkChannel), $this->linkLabel);
            $this->reset('linkLabel');
            session()->flash('performance.status', 'Đã tạo link '.$link->code.'. Bấm "Sao chép" hoặc "Chia sẻ" để đăng lên kênh của bạn.');
        }, 'link');
    }

    public function archiveLink(int $linkId, ReferralService $referrals): void
    {
        $link = ReferralLink::query()->where('branch_id', $this->branchId)->where('user_id', $this->user()->id)->findOrFail($linkId);
        $this->attempt(function () use ($referrals, $link): void {
            $referrals->archiveLink($this->user(), $link);
            session()->flash('performance.status', 'Đã ngừng link '.$link->code.'. Người mở link này sẽ không còn được ghi nhận.');
        }, 'link');
    }

    public function claim(ReferralService $referrals): void
    {
        $this->validate([
            'claimCode' => ['required', 'string', 'max:20'],
            'claimChannel' => ['required', Rule::enum(ReferralChannel::class)],
            'claimNote' => ['required', 'string', 'min:10', 'max:1000'],
        ], [], ['claimCode' => 'mã đặt chỗ', 'claimChannel' => 'kênh', 'claimNote' => 'mô tả']);

        $this->attempt(function () use ($referrals): void {
            $commission = $referrals->claim($this->user(), $this->branch(), $this->claimCode, ReferralChannel::from($this->claimChannel), $this->claimNote);
            $this->reset('claimCode', 'claimNote');
            session()->flash('performance.status', 'Đã gửi khai báo cho đặt chỗ '.$commission->reservation->code.'. Quản lý sẽ xem xét sau khi khách trả phòng.');
        }, 'claim');
    }

    public function render(KpiService $kpi, ReferralService $referrals, StaffIncentivePolicyService $policies): View
    {
        $branch = $this->branch();
        $user = $this->user();
        $period = $kpi->normalizePeriod($branch, $this->month);
        $this->month = $period;
        $earner = $referrals->isEarner($user, $branch);
        $first = CarbonImmutable::parse($period.'-01', $branch->timezone);

        return view('livewire.staff.performance', [
            'branch' => $branch,
            'period' => $period,
            'periodLabel' => $kpi->periodLabel($period),
            'previousMonth' => $first->subMonth()->format('Y-m'),
            'nextMonth' => $period < $kpi->currentPeriod($branch) ? $first->addMonth()->format('Y-m') : null,
            'card' => $kpi->scorecard($user, $branch, $user, $period),
            'history' => $kpi->history($user, $branch, $user),
            'policy' => $policies->effective($branch),
            'earner' => $earner,
            'summary' => $referrals->summary($user, $branch),
            'links' => ReferralLink::query()->where('branch_id', $branch->id)->where('user_id', $user->id)
                ->whereNull('archived_at')->withCount('commissions')->latest()->get(),
            'commissions' => Commission::query()->where('branch_id', $branch->id)->where('user_id', $user->id)
                ->with('reservation:id,code,check_in,check_out,status')->latest()->limit(30)->get(),
            'channels' => ReferralChannel::cases(),
        ]);
    }

    private function attempt(\Closure $operation, string $errorKey): void
    {
        try {
            $operation();
        } catch (DomainException|AuthorizationException $e) {
            $this->addError($errorKey, $e->getMessage());
        }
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
