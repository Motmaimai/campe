<?php

declare(strict_types=1);

namespace App\Services\Reporting;

use App\Enums\Accommodation\AccommodationUnitStatus;
use App\Enums\Order\OrderStatus;
use App\Enums\Payment\PaymentStatus;
use App\Enums\Reservation\ReservationStatus;
use App\Models\Branch;
use App\Models\Order;
use App\Models\Reservation;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** Operational "today" view for one branch, using the branch's own business date. */
final class BranchReportingService
{
    /** @return array<string, mixed> */
    public function today(Branch $branch): array
    {
        $today = $branch->today()->toDateString();
        [$start, $end] = $branch->todayUtcRange();

        $ordersToday = Order::query()->where('branch_id', $branch->id)->whereBetween('created_at', [$start, $end]);

        $sellable = (int) DB::table('accommodation_units as u')
            ->join('accommodation_types as t', 't.id', '=', 'u.accommodation_type_id')
            ->where('t.branch_id', $branch->id)
            ->where('u.status', AccommodationUnitStatus::Active->value)
            ->count();

        $occupied = (int) DB::table('reservation_nights as rn')
            ->join('reservations as r', 'r.id', '=', 'rn.reservation_id')
            ->where('r.branch_id', $branch->id)
            ->where('rn.date', $today)
            ->whereIn('r.status', [ReservationStatus::Confirmed->value, ReservationStatus::CheckedIn->value])
            ->sum('rn.quantity');

        return [
            'orders_today' => (clone $ordersToday)->whereIn('status', OrderStatus::salesCases())->count(),
            'sales_today' => Money::of(DashboardService::decimal((clone $ordersToday)->whereIn('status', OrderStatus::salesCases())->sum('total'))),
            'awaiting_confirmation' => Order::query()->where('branch_id', $branch->id)->where('status', OrderStatus::Pending)->count(),
            'preparing' => Order::query()->where('branch_id', $branch->id)->whereIn('status', [OrderStatus::Confirmed, OrderStatus::Preparing])->count(),
            'ready' => Order::query()->where('branch_id', $branch->id)->where('status', OrderStatus::Ready)->count(),
            'reservations_today' => Reservation::query()->where('branch_id', $branch->id)->whereBetween('created_at', [$start, $end])->count(),
            'awaiting_payment' => Reservation::query()->where('branch_id', $branch->id)->where('status', ReservationStatus::PendingPayment)->count(),
            'completed_today' => (clone $ordersToday)->where('status', OrderStatus::Completed)->count(),
            'revenue_today' => Money::of(DashboardService::decimal(
                DB::table('payments')->where('branch_id', $branch->id)->whereIn('status', array_map(fn ($s) => $s->value, PaymentStatus::capturedCases()))
                    ->whereBetween('succeeded_at', [$start, $end])->sum('amount')
            ))->minus(Money::of(DashboardService::decimal(
                DB::table('refunds')->join('payments', 'payments.id', '=', 'refunds.payment_id')->where('payments.branch_id', $branch->id)
                    ->whereBetween('refunds.processed_at', [$start, $end])->sum('refunds.amount')
            ))),
            'arrivals' => Reservation::query()->where('branch_id', $branch->id)->where('check_in', '<=', $today)->where('check_out', '>', $today)->where('status', ReservationStatus::Confirmed)->count(),
            'departures' => Reservation::query()->where('branch_id', $branch->id)->where('status', ReservationStatus::CheckedIn)
                ->where(fn ($q) => $q->where('check_out', '<=', $today)->orWhereNotNull('checkout_requested_at'))->count(),
            'in_house' => Reservation::query()->where('branch_id', $branch->id)->where('status', ReservationStatus::CheckedIn)->count(),
            'occupied_units' => $occupied,
            'sellable_units' => $sellable,
            'occupancy_percent' => $sellable > 0 ? (int) round($occupied / $sellable * 100) : null,
        ];
    }

    /** @return Collection<int, Reservation> */
    public function upcomingArrivals(Branch $branch, int $limit = 8): Collection
    {
        return Reservation::query()
            ->where('branch_id', $branch->id)
            ->whereIn('status', [ReservationStatus::Confirmed, ReservationStatus::PendingPayment])
            ->where('check_in', '>=', $branch->today()->toDateString())
            ->with('accommodationType:id,name')
            ->orderBy('check_in')
            ->limit($limit)
            ->get();
    }
}
