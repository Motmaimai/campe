<?php

declare(strict_types=1);

namespace App\Services\Reporting;

use App\Data\DateRange;
use App\Enums\Branch\BranchStatus;
use App\Enums\Order\OrderStatus;
use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentStatus;
use App\Enums\Payment\RefundStatus;
use App\Enums\Reservation\ReservationStatus;
use App\Enums\Review\ReviewStatus;
use App\Models\Branch;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Reservation;
use App\Models\Review;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Metric definitions (all from live data, scoped to the viewer's branches):
 *
 *  - Reservations: reservations created in the window that reached a committed
 *    state (confirmed, checked_in, checked_out, no_show).
 *  - Orders: orders created in the window in a sales state (pending … completed).
 *  - Gross sales: Σ totals of those reservations + orders (booked value, before
 *    payment; excludes cancelled/expired/rejected).
 *  - Recognized revenue: Σ payments captured (succeeded_at in window) minus
 *    Σ refunds processed in the window. Cash basis — what was actually collected.
 */
final class DashboardService
{
    /** @return list<ReservationStatus> */
    public static function committedReservationStatuses(): array
    {
        return [ReservationStatus::Confirmed, ReservationStatus::CheckedIn, ReservationStatus::CheckedOut, ReservationStatus::NoShow];
    }

    /** @return array<string, mixed> */
    public function summary(User $viewer, DateRange $range): array
    {
        [$start, $end] = $range->utcBounds();

        $reservations = Reservation::query()->forUserScope($viewer)
            ->whereIn('status', self::committedReservationStatuses())
            ->whereBetween('created_at', [$start, $end]);

        $orders = Order::query()->forUserScope($viewer)
            ->whereIn('status', OrderStatus::salesCases())
            ->whereBetween('created_at', [$start, $end]);

        $gross = Money::of(self::decimal((clone $reservations)->sum('total')))
            ->plus(Money::of(self::decimal((clone $orders)->sum('total'))));

        return [
            'active_branches' => Branch::query()->forUserScope($viewer)->where('status', BranchStatus::Active)->count(),
            'reservations' => (clone $reservations)->count(),
            'orders' => (clone $orders)->count(),
            'gross_sales' => $gross,
            'recognized_revenue' => $this->recognizedRevenue($viewer, $range),
        ];
    }

    public function recognizedRevenue(User $viewer, DateRange $range, ?int $branchId = null): Money
    {
        [$start, $end] = $range->utcBounds();

        $captured = Payment::query()->forUserScope($viewer)
            ->when($branchId, fn (Builder $q, int $id) => $q->where('branch_id', $id))
            ->whereIn('status', PaymentStatus::capturedCases())
            ->whereBetween('succeeded_at', [$start, $end])
            ->sum('amount');

        $refunded = Refund::query()
            ->where('status', RefundStatus::Succeeded)
            ->whereBetween('processed_at', [$start, $end])
            ->whereHas('payment', fn (Builder $q) => $q->forUserScope($viewer)
                ->when($branchId, fn (Builder $q, int $id) => $q->where('branch_id', $id)))
            ->sum('amount');

        return Money::of(self::decimal($captured))->minus(Money::of(self::decimal($refunded)));
    }

    /** @return array<string, int> */
    public function pendingActions(User $viewer): array
    {
        return [
            'orders_awaiting_confirmation' => Order::query()->forUserScope($viewer)->where('status', OrderStatus::Pending)->count(),
            'reservations_awaiting_payment' => Reservation::query()->forUserScope($viewer)->occupying()->where('status', ReservationStatus::PendingPayment)->count(),
            'bank_transfers_to_reconcile' => Payment::query()->forUserScope($viewer)->where('status', PaymentStatus::Pending)->whereIn('method', PaymentMethod::transferMethods())->count(),
            'reviews_to_moderate' => Review::query()->forUserScope($viewer)->where('status', ReviewStatus::Pending)->count(),
        ];
    }

    /**
     * Daily counts of committed reservations and sales orders.
     *
     * @return array{labels: list<string>, reservations: list<int>, orders: list<int>}
     */
    public function dailyTrend(User $viewer, DateRange $range): array
    {
        [$start, $end] = $range->utcBounds();

        $count = fn (Builder $query, string $table) => $query
            ->whereBetween("{$table}.created_at", [$start, $end])
            ->selectRaw(ReportQuery::localDate("{$table}.created_at").' as day, COUNT(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day');

        $reservations = $count(Reservation::query()->forUserScope($viewer)->whereIn('status', self::committedReservationStatuses()), 'reservations');
        $orders = $count(Order::query()->forUserScope($viewer)->whereIn('status', OrderStatus::salesCases()), 'orders');

        $days = $range->days();

        return [
            'labels' => array_map(fn (string $d): string => substr($d, 5), $days),
            'reservations' => array_map(fn (string $d): int => (int) ($reservations[$d] ?? 0), $days),
            'orders' => array_map(fn (string $d): int => (int) ($orders[$d] ?? 0), $days),
        ];
    }

    /**
     * Per-branch comparison for the window.
     *
     * @return Collection<int, array{branch: Branch, reservations: int, room_sales: Money, orders: int, order_sales: Money, revenue: Money}>
     */
    public function branchComparison(User $viewer, DateRange $range): Collection
    {
        [$start, $end] = $range->utcBounds();

        $reservationStats = Reservation::query()->forUserScope($viewer)
            ->whereIn('status', self::committedReservationStatuses())
            ->whereBetween('created_at', [$start, $end])
            ->groupBy('branch_id')
            ->select('branch_id', DB::raw('COUNT(*) as cnt'), DB::raw('SUM(total) as amount'))
            ->get()->keyBy('branch_id');

        $orderStats = Order::query()->forUserScope($viewer)
            ->whereIn('status', OrderStatus::salesCases())
            ->whereBetween('created_at', [$start, $end])
            ->groupBy('branch_id')
            ->select('branch_id', DB::raw('COUNT(*) as cnt'), DB::raw('SUM(total) as amount'))
            ->get()->keyBy('branch_id');

        return Branch::query()->forUserScope($viewer)->orderBy('name')->get()
            ->map(fn (Branch $branch): array => [
                'branch' => $branch,
                'reservations' => (int) ($reservationStats[$branch->id]->cnt ?? 0),
                'room_sales' => Money::of(self::decimal($reservationStats[$branch->id]->amount ?? 0)),
                'orders' => (int) ($orderStats[$branch->id]->cnt ?? 0),
                'order_sales' => Money::of(self::decimal($orderStats[$branch->id]->amount ?? 0)),
                'revenue' => $this->recognizedRevenue($viewer, $range, $branch->id),
            ]);
    }

    /** SUM() returns int/float/string depending on driver; normalize to a 2-dp decimal string. */
    public static function decimal(int|float|string|null $value): string
    {
        return number_format((float) ($value ?? 0), 2, '.', '');
    }
}
