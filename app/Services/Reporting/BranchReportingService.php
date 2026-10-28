<?php

declare(strict_types=1);

namespace App\Services\Reporting;

use App\Enums\Accommodation\AccommodationUnitStatus;
use App\Enums\Order\OrderStatus;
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
            'arrivals' => Reservation::query()->where('branch_id', $branch->id)->where('check_in', $today)->where('status', ReservationStatus::Confirmed)->count(),
            'departures' => Reservation::query()->where('branch_id', $branch->id)->where('check_out', $today)->where('status', ReservationStatus::CheckedIn)->count(),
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
