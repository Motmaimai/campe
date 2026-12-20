<?php

declare(strict_types=1);

namespace App\Services\Performance;

use App\Enums\Order\OrderChannel;
use App\Enums\Order\OrderStatus;
use App\Enums\Review\ReviewStatus;
use App\Enums\Staff\CommissionStatus;
use App\Enums\Staff\KpiGrade;
use App\Enums\Staff\KpiMetric;
use App\Enums\Staff\KpiScorecardStatus;
use App\Enums\User\Permission;
use App\Enums\User\UserRole;
use App\Exceptions\Domain\InvalidAssignment;
use App\Exceptions\Domain\InvalidStateTransition;
use App\Models\Branch;
use App\Models\KpiScorecard;
use App\Models\Order;
use App\Models\Reservation;
use App\Models\Review;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Monthly KPI of a staff member at a branch, computed only from database
 * facts (attendance, stays handled, sales, referrals, reviews) plus the
 * manager's 1–5 rating. A month stays "Tạm tính" (live) until a manager
 * finalizes it; finalizing freezes the numbers into kpi_scorecards.
 *
 * Categories without data (no shifts, no rating yet, no reviews…) are left
 * out and the remaining weights are scaled back to 100%, so nobody is
 * penalized for something that could not be measured.
 *
 * @see docs/STAFF_PERFORMANCE.md
 */
final class KpiService
{
    public function __construct(
        private readonly StaffIncentivePolicyService $policies,
        private readonly AuditLogger $audit,
    ) {}

    public function manages(User $user, Branch $branch): bool
    {
        return $user->hasPermission(Permission::StaffPerformanceManage) && $user->canAccessBranch($branch);
    }

    /** Branch staff whose KPI is tracked at this branch. @return Collection<int, User> */
    public function team(Branch $branch): Collection
    {
        return User::query()->where('role', UserRole::BranchStaff->value)
            ->whereHas('branches', fn ($query) => $query->whereKey($branch->id))
            ->orderBy('name')->get();
    }

    public function currentPeriod(Branch $branch): string
    {
        return CarbonImmutable::now($branch->timezone)->format('Y-m');
    }

    public function normalizePeriod(Branch $branch, ?string $period): string
    {
        $period = (string) $period;
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period) || $period > $this->currentPeriod($branch)) {
            return $this->currentPeriod($branch);
        }

        return $period;
    }

    /**
     * @return array{period: string, status: KpiScorecardStatus, metrics: array<string, array{score: float|null, weight: int, detail: string}>, score: float|null, grade: KpiGrade|null, rating: int|null, note: string|null, finalized_at: CarbonImmutable|null}
     */
    public function scorecard(User $actor, Branch $branch, User $employee, string $period): array
    {
        $this->assertCanView($actor, $branch, $employee);
        $period = $this->normalizePeriod($branch, $period);
        $card = KpiScorecard::query()->where('branch_id', $branch->id)->where('user_id', $employee->id)->where('period', $period)->first();

        if ($card?->status === KpiScorecardStatus::Finalized) {
            return [
                'period' => $period,
                'status' => KpiScorecardStatus::Finalized,
                'metrics' => $card->metrics ?? [],
                'score' => $card->score !== null ? (float) $card->score : null,
                'grade' => $card->grade,
                'rating' => $card->manager_rating,
                'note' => $card->manager_note,
                'finalized_at' => $card->finalized_at?->toImmutable(),
            ];
        }

        return ['period' => $period, 'status' => KpiScorecardStatus::Draft, 'finalized_at' => null]
            + $this->compute($branch, $employee, $period, $card?->manager_rating, $card?->manager_note);
    }

    /** @return Collection<int, array{user: User}&array<string, mixed>> */
    public function teamScorecards(User $actor, Branch $branch, string $period): Collection
    {
        $this->assertManages($actor, $branch);

        return $this->team($branch)->map(fn (User $member): array => ['user' => $member] + $this->scorecard($actor, $branch, $member, $period));
    }

    /** Finalized months of a staff member, newest first. @return Collection<int, KpiScorecard> */
    public function history(User $actor, Branch $branch, User $employee, int $months = 6): Collection
    {
        $this->assertCanView($actor, $branch, $employee);

        return KpiScorecard::query()->where('branch_id', $branch->id)->where('user_id', $employee->id)
            ->where('status', KpiScorecardStatus::Finalized->value)->orderByDesc('period')->limit($months)->get();
    }

    public function rate(User $actor, Branch $branch, User $employee, string $period, int $rating, ?string $note): void
    {
        $this->assertManages($actor, $branch);
        if ($actor->id === $employee->id) {
            throw new AuthorizationException('Bạn không thể tự chấm điểm cho mình.');
        }
        if (! $this->team($branch)->contains('id', $employee->id)) {
            throw new InvalidAssignment('Chỉ chấm điểm nhân viên đang thuộc chi nhánh này.');
        }
        if ($rating < 1 || $rating > 5) {
            throw new InvalidAssignment('Điểm đánh giá từ 1 đến 5 sao.');
        }
        $period = $this->normalizePeriod($branch, $period);

        DB::transaction(function () use ($actor, $branch, $employee, $period, $rating, $note): void {
            $card = $this->lockCard($branch, $employee, $period);
            if ($card->status === KpiScorecardStatus::Finalized) {
                throw new InvalidAssignment('KPI tháng '.$this->periodLabel($period).' đã chốt, không thể chấm lại.');
            }
            $before = $card->manager_rating;
            $card->forceFill([
                'manager_rating' => $rating,
                'manager_note' => filled($note) ? Str::limit(trim((string) $note), 2000, '') : null,
                'rated_by' => $actor->id,
            ])->save();
            $this->audit->log('kpi.rated', $card, ['period' => $period, 'employee_id' => $employee->id, 'from' => $before, 'to' => $rating], $actor, $branch->id);
        });
    }

    /** Freeze every team member's month. Only once the month is over. Returns how many were finalized. */
    public function finalize(User $actor, Branch $branch, string $period): int
    {
        $this->assertManages($actor, $branch);
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period) || $period >= $this->currentPeriod($branch)) {
            throw new InvalidAssignment('Chỉ chốt KPI khi tháng đã kết thúc.');
        }

        $count = 0;
        foreach ($this->team($branch) as $member) {
            DB::transaction(function () use ($actor, $branch, $member, $period, &$count): void {
                $card = $this->lockCard($branch, $member, $period);
                if ($card->status === KpiScorecardStatus::Finalized) {
                    return;
                }
                if (! $card->status->canTransitionTo(KpiScorecardStatus::Finalized)) {
                    throw InvalidStateTransition::between('KPI scorecard', $card->status, KpiScorecardStatus::Finalized);
                }
                $result = $this->compute($branch, $member, $period, $card->manager_rating, $card->manager_note);
                $card->forceFill([
                    'status' => KpiScorecardStatus::Finalized,
                    'metrics' => $result['metrics'],
                    'score' => $result['score'] !== null ? number_format($result['score'], 2, '.', '') : null,
                    'grade' => $result['grade'],
                    'finalized_at' => now(),
                    'finalized_by' => $actor->id,
                ])->save();
                $count++;
            });
        }
        $this->audit->log('kpi.finalized', $branch, ['period' => $period, 'count' => $count], $actor, $branch->id);

        return $count;
    }

    public function periodLabel(string $period): string
    {
        return substr($period, 5, 2).'/'.substr($period, 0, 4);
    }

    /**
     * @return array{metrics: array<string, array{score: float|null, weight: int, detail: string}>, score: float|null, grade: KpiGrade|null, rating: int|null, note: string|null}
     */
    private function compute(Branch $branch, User $employee, string $period, ?int $rating, ?string $note): array
    {
        $policy = $this->policies->effective($branch);
        $from = CarbonImmutable::parse($period.'-01 00:00', $branch->timezone);
        $until = $from->addMonth();
        [$fromUtc, $untilUtc] = [$from->utc(), $until->utc()];

        $metrics = [
            KpiMetric::Attendance->value => $this->attendance($branch, $employee, $fromUtc, $untilUtc),
            KpiMetric::Service->value => $this->service($branch, $employee, $fromUtc, $untilUtc, $policy['service_target']),
            KpiMetric::Sales->value => $this->sales($branch, $employee, $fromUtc, $untilUtc, $policy['sales_target']),
            KpiMetric::Manager->value => $rating === null
                ? ['score' => null, 'detail' => 'Quản lý chưa chấm điểm tháng này']
                : ['score' => (float) $rating * 20, 'detail' => $rating.'/5 sao'],
            KpiMetric::Guest->value => $this->guests($branch, $fromUtc, $untilUtc),
        ];

        $weighted = 0.0;
        $weights = 0;
        foreach ($metrics as $key => $metric) {
            $weight = (int) ($policy['weights'][$key] ?? 0);
            $metrics[$key]['weight'] = $weight;
            if ($metric['score'] !== null && $weight > 0) {
                $weighted += $metric['score'] * $weight;
                $weights += $weight;
            }
        }
        $score = $weights > 0 ? round($weighted / $weights, 1) : null;

        return [
            'metrics' => $metrics,
            'score' => $score,
            'grade' => $score !== null ? KpiGrade::fromScore($score) : null,
            'rating' => $rating,
            'note' => $note,
        ];
    }

    /** @return array{score: float|null, detail: string} */
    private function attendance(Branch $branch, User $employee, CarbonImmutable $from, CarbonImmutable $until): array
    {
        $now = CarbonImmutable::now('UTC');
        $shifts = DB::table('workforce_shifts as s')
            ->join('workforce_templates as t', 't.id', '=', 's.template_id')
            ->leftJoin('workforce_attendance as a', 'a.shift_id', '=', 's.id')
            ->where('s.branch_id', $branch->id)->where('s.user_id', $employee->id)
            ->whereNotNull('s.published_at')
            ->where('s.starts_at', '>=', $from)->where('s.starts_at', '<', $until)->where('s.starts_at', '<', $now)
            ->get(['s.id', 's.starts_at', 't.grace_minutes', 'a.clock_in_at']);
        // Workforce requests keep their kind/approval as plain columns (see WorkforceService).
        $approved = DB::table('workforce_requests')->whereIn('shift_id', $shifts->pluck('id'))
            ->where('approved', true)->whereIn('kind', ['leave', 'correction'])->get()->keyBy('shift_id');

        $scheduled = $attended = $late = 0;
        foreach ($shifts as $shift) {
            $request = $approved->get($shift->id);
            if ($request?->kind === 'leave') {
                continue;
            }
            $start = CarbonImmutable::parse($shift->starts_at, 'UTC');
            $in = $request?->proposed_in ?? $shift->clock_in_at;
            if ($in === null && $start->addMinutes((int) $shift->grace_minutes)->gt($now)) {
                continue; // still inside its grace period
            }
            $scheduled++;
            if ($in !== null) {
                $attended++;
                if (CarbonImmutable::parse($in, 'UTC')->gt($start->addMinutes((int) $shift->grace_minutes))) {
                    $late++;
                }
            }
        }

        if ($scheduled === 0) {
            return ['score' => null, 'detail' => 'Chưa có ca làm đã diễn ra trong tháng'];
        }
        $rate = $attended / $scheduled;
        $punctuality = $attended > 0 ? ($attended - $late) / $attended : 0;

        return [
            'score' => round(70 * $rate + 30 * $punctuality, 1),
            'detail' => "Nhận {$attended}/{$scheduled} ca · ".($late === 0 ? 'không trễ lần nào' : "trễ {$late} lần"),
        ];
    }

    /** @return array{score: float|null, detail: string} */
    private function service(Branch $branch, User $employee, CarbonImmutable $from, CarbonImmutable $until, int $target): array
    {
        $checkIns = Reservation::query()->where('branch_id', $branch->id)->where('checked_in_by', $employee->id)
            ->where('checked_in_at', '>=', $from)->where('checked_in_at', '<', $until)->count();
        $checkOuts = Reservation::query()->where('branch_id', $branch->id)->where('checked_out_by', $employee->id)
            ->where('checked_out_at', '>=', $from)->where('checked_out_at', '<', $until)->count();
        $handovers = DB::table('room_handovers')->where('branch_id', $branch->id)->where('created_by', $employee->id)
            ->where('completed_at', '>=', $from)->where('completed_at', '<', $until)->count();
        $total = $checkIns + $checkOuts + $handovers;

        return [
            'score' => round(min(100, $total / max(1, $target) * 100), 1),
            'detail' => "{$checkIns} nhận phòng · {$checkOuts} trả phòng · {$handovers} bàn giao (chỉ tiêu {$target})",
        ];
    }

    /** @return array{score: float|null, detail: string} */
    private function sales(Branch $branch, User $employee, CarbonImmutable $from, CarbonImmutable $until, Money $target): array
    {
        $pos = Order::query()->where('branch_id', $branch->id)->where('created_by', $employee->id)
            ->where('channel', OrderChannel::Pos->value)->where('status', OrderStatus::Completed->value)
            ->where('created_at', '>=', $from)->where('created_at', '<', $until)
            ->pluck('total')->reduce(fn (Money $sum, $total): Money => $sum->plus(Money::of((string) $total)), Money::zero());
        $referred = DB::table('commissions as c')->join('reservations as r', 'r.id', '=', 'c.reservation_id')
            ->where('c.branch_id', $branch->id)->where('c.user_id', $employee->id)
            ->whereIn('c.status', array_map(fn (CommissionStatus $s) => $s->value, CommissionStatus::countingCases()))
            ->where('r.created_at', '>=', $from)->where('r.created_at', '<', $until)
            ->pluck('c.base_amount')->reduce(fn (Money $sum, $base): Money => $sum->plus(Money::of((string) $base)), Money::zero());
        $total = $pos->plus($referred);
        $ratio = $target->minor > 0 ? $total->minor / $target->minor : 0;

        return [
            'score' => round(min(100, $ratio * 100), 1),
            'detail' => 'POS '.$pos->format().' · giới thiệu '.$referred->format().' (chỉ tiêu '.$target->format().')',
        ];
    }

    /** @return array{score: float|null, detail: string} */
    private function guests(Branch $branch, CarbonImmutable $from, CarbonImmutable $until): array
    {
        $reviews = Review::query()->where('branch_id', $branch->id)->where('status', ReviewStatus::Published->value)
            ->where('published_at', '>=', $from)->where('published_at', '<', $until);
        $count = (clone $reviews)->count();
        if ($count === 0) {
            return ['score' => null, 'detail' => 'Chưa có đánh giá được xuất bản trong tháng'];
        }
        $average = (float) $reviews->avg('rating');

        return ['score' => round($average * 20, 1), 'detail' => number_format($average, 1, ',', '')."/5 từ {$count} đánh giá"];
    }

    private function lockCard(Branch $branch, User $employee, string $period): KpiScorecard
    {
        KpiScorecard::query()->insertOrIgnore([
            'branch_id' => $branch->id, 'user_id' => $employee->id, 'period' => $period,
            'status' => KpiScorecardStatus::Draft->value, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return KpiScorecard::query()->where('branch_id', $branch->id)->where('user_id', $employee->id)
            ->where('period', $period)->lockForUpdate()->firstOrFail();
    }

    private function assertCanView(User $actor, Branch $branch, User $employee): void
    {
        $self = $actor->id === $employee->id && $actor->canAccessBranch($branch) && $actor->canAccessStaffPortal();
        if (! $self && ! $this->manages($actor, $branch)) {
            throw new AuthorizationException('Bạn không được xem KPI này.');
        }
    }

    private function assertManages(User $actor, Branch $branch): void
    {
        if (! $this->manages($actor, $branch)) {
            throw new AuthorizationException('Bạn không quản lý KPI của chi nhánh này.');
        }
    }
}
