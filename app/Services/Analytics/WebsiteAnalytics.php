<?php

declare(strict_types=1);

namespace App\Services\Analytics;

use App\Data\DateRange;
use App\Enums\Payment\PaymentStatus;
use App\Enums\Payment\RefundStatus;
use App\Enums\User\Permission;
use App\Models\Branch;
use App\Models\User;
use App\Services\Reporting\ReportQuery;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class WebsiteAnalytics
{
    public function read(User $user, DateRange $range, ?int $branch): array
    {
        abort_unless($user->hasPermission(Permission::AnalyticsView), 403);
        abort_if($branch !== null && ! $user->canAccessBranch($branch), 403);
        $branches = Branch::query()->forUserScope($user)->when($branch, fn ($query) => $query->whereKey($branch))->pluck('name', 'id');
        [$from, $to] = $range->utcBounds();
        $events = DB::table('analytics_events as e')->where('e.recorded_at', '>=', $from)->where('e.recorded_at', '<', $to)
            ->when(! $user->isSuperAdmin() || $branch !== null, fn (Builder $query) => $query->whereIn('e.branch_id', $branches->keys()));
        $views = (clone $events)->where('e.event', 'page_view');
        $sessionIds = (clone $views)->select('e.session_id')->distinct();
        $sessions = DB::table('analytics_sessions as s')->whereIn('s.id', $sessionIds);
        $bookings = DB::table('analytics_bookings as ab')->join('reservations as r', 'r.id', '=', 'ab.reservation_id')
            ->whereIn('r.branch_id', $branches->keys());
        $created = (clone $bookings)->where('r.created_at', '>=', $from)->where('r.created_at', '<', $to);
        $confirmed = (clone $bookings)->where('r.confirmed_at', '>=', $from)->where('r.confirmed_at', '<', $to);
        $paid = (clone $bookings)->join('payments as p', 'p.payable_id', '=', 'r.id')->where('p.payable_type', 'reservation')
            ->whereIn('p.status', PaymentStatus::capturedCases())->where('p.succeeded_at', '>=', $from)->where('p.succeeded_at', '<', $to);
        $refunds = (clone $bookings)->join('payments as p', 'p.payable_id', '=', 'r.id')->where('p.payable_type', 'reservation')
            ->join('refunds as f', 'f.payment_id', '=', 'p.id')->where('f.status', RefundStatus::Succeeded)
            ->where('f.processed_at', '>=', $from)->where('f.processed_at', '<', $to);

        $branchSessions = (clone $views)->whereNotNull('e.branch_id')->selectRaw('e.branch_id, COUNT(DISTINCT e.session_id) AS total')
            ->groupBy('e.branch_id')->pluck('total', 'branch_id');
        $branchConversions = (clone $confirmed)->whereExists(fn (Builder $query) => $query->selectRaw('1')->fromSub(clone $views, 'visits')
            ->whereColumn('visits.branch_id', 'r.branch_id')->whereColumn('visits.session_id', 'ab.session_id'))
            ->selectRaw('r.branch_id, COUNT(DISTINCT ab.session_id) AS total')->groupBy('r.branch_id')->pluck('total', 'branch_id');
        $activity = (clone $events)->whereIn('e.session_id', clone $sessionIds)
            ->selectRaw('e.event, COUNT(DISTINCT e.session_id) AS total')->groupBy('e.event')->pluck('total', 'event');
        $cohortConfirmed = (clone $confirmed)->whereIn('ab.session_id', clone $sessionIds)->distinct()->count('ab.session_id');
        $day = ReportQuery::localDate('e.recorded_at');
        $daily = (clone $views)->selectRaw($day.' AS day, COUNT(*) AS views, COUNT(DISTINCT e.session_id) AS sessions')
            ->groupBy('day')->get()->keyBy('day');
        $recent = DB::table('analytics_events as e')
            ->when(! $user->isSuperAdmin() || $branch !== null, fn (Builder $query) => $query->whereIn('e.branch_id', $branches->keys()))
            ->where('e.recorded_at', '>=', now()->subMinutes(30));

        return [
            'views' => (clone $views)->count(), 'sessions' => (clone $sessions)->count(),
            'starts' => (int) ($activity['booking_started'] ?? 0), 'submitted' => (int) ($activity['booking_submitted'] ?? 0),
            'engaged' => (int) ($activity['user_engagement'] ?? 0),
            'activeNow' => (clone $recent)->where('e.recorded_at', '>=', now()->subMinutes(5))->distinct()->count('e.session_id'),
            'viewsNow' => $recent->where('e.event', 'page_view')->count(),
            'trend' => collect($range->days())->map(fn (string $date) => [
                'date' => $date, 'views' => (int) ($daily[$date]->views ?? 0), 'sessions' => (int) ($daily[$date]->sessions ?? 0),
            ]),
            'created' => $created->count(), 'confirmed' => (clone $confirmed)->count(), 'convertedSessions' => $cohortConfirmed,
            'paid' => (clone $paid)->distinct()->count('r.id'),
            'cancelled' => (clone $bookings)->where('r.cancelled_at', '>=', $from)->where('r.cancelled_at', '<', $to)->count(),
            'stayed' => (clone $bookings)->where('r.checked_out_at', '>=', $from)->where('r.checked_out_at', '<', $to)->count(),
            'revenue' => $this->money($paid->sum('p.amount'))->minus($this->money($refunds->sum('f.amount'))),
            'sources' => (clone $sessions)->selectRaw('s.source, COUNT(*) AS total')->groupBy('s.source')->orderByDesc('total')->get(),
            'devices' => (clone $sessions)->selectRaw('s.device, COUNT(*) AS total')->groupBy('s.device')->orderByDesc('total')->get(),
            'campaigns' => (clone $sessions)->whereNotNull('s.campaign')->selectRaw('s.campaign, COUNT(*) AS total')->groupBy('s.campaign')->orderByDesc('total')->limit(10)->get(),
            'landings' => $user->isSuperAdmin() && $branch === null ? (clone $sessions)->selectRaw('s.landing, COUNT(*) AS total')->groupBy('s.landing')->orderByDesc('total')->limit(10)->get() : collect(),
            'pages' => (clone $views)->selectRaw('e.path, COUNT(*) AS total')->groupBy('e.path')->orderByDesc('total')->limit(10)->get(),
            'accommodations' => (clone $views)->join('accommodation_types as a', 'a.id', '=', 'e.accommodation_type_id')->whereColumn('a.branch_id', 'e.branch_id')
                ->selectRaw('a.name, e.branch_id, COUNT(*) AS total')->groupBy('a.id', 'a.name', 'e.branch_id')->orderByDesc('total')->limit(10)->get(),
            'branches' => $branches->map(fn (string $name, int $id) => [
                'name' => $name,
                'sessions' => (int) ($branchSessions[$id] ?? 0),
                'converted' => (int) ($branchConversions[$id] ?? 0),
            ]),
        ];
    }

    private function money(string|int|float $amount): Money
    {
        return Money::of((string) BigDecimal::of((string) $amount)->toScale(2, RoundingMode::HalfUp));
    }
}
