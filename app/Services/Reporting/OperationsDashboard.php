<?php

declare(strict_types=1);

namespace App\Services\Reporting;

use App\Data\DateRange;
use App\Enums\Accommodation\AccommodationStatus;
use App\Enums\Accommodation\AccommodationUnitStatus;
use App\Enums\Handover\HandoverStatus;
use App\Enums\Handover\IncidentStatus;
use App\Enums\Inventory\StockControlMode;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\OrderType;
use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentStatus;
use App\Enums\Payment\RefundStatus;
use App\Enums\Payment\SepayEventResult;
use App\Enums\Reservation\ReservationStatus;
use App\Enums\User\Permission;
use App\Models\Branch;
use App\Models\User;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class OperationsDashboard
{
    public function read(User $user, DateRange $range, ?int $branchId): array
    {
        abort_unless($user->role->canAccessAdmin(), 403);
        abort_if($branchId !== null && ! $user->canAccessBranch($branchId), 403);

        $branches = Branch::query()->forUserScope($user)->when($branchId, fn ($q) => $q->whereKey($branchId))
            ->orderBy('name')->get();
        $ids = $branches->modelKeys();
        [$from, $to] = $range->utcBounds();
        $orders = $this->scope('orders', $ids);
        $openStates = (clone $orders)->whereIn('status', OrderStatus::openCases())
            ->selectRaw('status, COUNT(*) AS count')->groupBy('status')->pluck('count', 'status');
        $stays = $this->scope('reservations', $ids);
        $orderPeriod = (clone $orders)->where('created_at', '>=', $from)->where('created_at', '<', $to);
        $stayPeriod = (clone $stays)->where('created_at', '>=', $from)->where('created_at', '<', $to);

        $orderCounts = $this->stateCounts(clone $orderPeriod);
        $stayCounts = $this->stateCounts(clone $stayPeriod);
        $completed = (clone $orders)->where('status', OrderStatus::Completed)->where('completed_at', '>=', $from)->where('completed_at', '<', $to);
        $cashPayments = $this->scope('payments', $ids)->whereIn('status', PaymentStatus::capturedCases())
            ->where('succeeded_at', '>=', $from)->where('succeeded_at', '<', $to);
        $refunds = DB::table('refunds')->join('payments', 'payments.id', '=', 'refunds.payment_id')
            ->whereIn('payments.branch_id', $ids)->where('refunds.status', RefundStatus::Succeeded)
            ->where('processed_at', '>=', $from)->where('processed_at', '<', $to);

        $cashByBranch = (clone $cashPayments)->selectRaw('branch_id, SUM(amount) AS amount')->groupBy('branch_id')->pluck('amount', 'branch_id');
        $refundByBranch = (clone $refunds)->selectRaw('payments.branch_id, SUM(refunds.amount) AS amount')->groupBy('payments.branch_id')->pluck('amount', 'branch_id');
        $cashByDay = $this->moneyByDay($cashPayments, 'succeeded_at', 'amount');
        $refundByDay = $this->moneyByDay($refunds, 'refunds.processed_at', 'refunds.amount');

        $rooms = DB::table('accommodation_units as u')->join('accommodation_types as a', 'a.id', '=', 'u.accommodation_type_id')
            ->whereIn('a.branch_id', $ids);
        $bookable = (clone $rooms)->where('a.status', AccommodationStatus::Active)->where('u.status', AccommodationUnitStatus::Active)
            ->selectRaw('a.branch_id, COUNT(*) AS count')->groupBy('a.branch_id')->pluck('count', 'branch_id');
        $maintenance = (clone $rooms)->where('u.status', AccommodationUnitStatus::Maintenance)
            ->selectRaw('a.branch_id, COUNT(*) AS count')->groupBy('a.branch_id')->pluck('count', 'branch_id');
        $onSite = (clone $stays)->where('status', ReservationStatus::CheckedIn)
            ->selectRaw('branch_id, COUNT(*) AS stays, SUM(guests) AS guests')->groupBy('branch_id')->get()->keyBy('branch_id');
        $assigned = DB::table('reservation_units as ru')->join('reservations as r', 'r.id', '=', 'ru.reservation_id')
            ->join('accommodation_units as u', 'u.id', '=', 'ru.accommodation_unit_id')
            ->join('accommodation_types as a', 'a.id', '=', 'u.accommodation_type_id')->whereColumn('a.branch_id', 'r.branch_id')
            ->whereIn('r.branch_id', $ids)->where('r.status', ReservationStatus::CheckedIn)->orderBy('u.name')->limit(10)
            ->get(['u.name', 'r.code', 'r.branch_id']);

        $nights = DB::table('reservation_nights as n')->join('reservations as r', 'r.id', '=', 'n.reservation_id')
            ->whereIn('r.branch_id', $ids)->whereIn('r.status', [ReservationStatus::Confirmed, ReservationStatus::CheckedIn, ReservationStatus::CheckedOut]);
        $todayNights = (clone $nights)->whereIn('r.status', [ReservationStatus::Confirmed, ReservationStatus::CheckedIn])
            ->where(function (Builder $q) use ($branches): void {
                $q->whereRaw('1 = 0');
                foreach ($branches as $branch) {
                    $q->orWhere(fn (Builder $day) => $day->where('r.branch_id', $branch->id)->where('n.date', $branch->today()->toDateString()));
                }
            })->selectRaw('r.branch_id, SUM(n.quantity) AS nights')->groupBy('r.branch_id')->pluck('nights', 'branch_id');

        $periodNights = (clone $nights)->whereBetween('n.date', [$range->from->toDateString(), $range->to->toDateString()]);
        $roomRanking = (clone $periodNights)->join('accommodation_types as a', 'a.id', '=', 'n.accommodation_type_id')
            ->selectRaw('a.name, r.branch_id, SUM(n.quantity) AS nights, COUNT(DISTINCT r.id) AS bookings, SUM(n.quantity * n.unit_price) AS value')
            ->groupBy('a.id', 'a.name', 'r.branch_id')->orderByDesc('nights')->limit(10)->get();

        $products = DB::table('order_items as i')->joinSub($completed->select('id', 'branch_id'), 'o', 'o.id', '=', 'i.order_id')
            ->selectRaw('i.product_name, o.branch_id, SUM(i.quantity) AS units, SUM(i.line_total) AS value')
            ->groupBy('i.product_id', 'i.product_name', 'o.branch_id')->orderByDesc('units')->limit(10)->get();

        $stock = DB::table('food_balances as b')->join('food_ingredients as i', 'i.id', '=', 'b.ingredient_id')
            ->whereIn('b.branch_id', $ids)->where('i.tracked', true);
        $stockRows = (clone $stock)->orderByRaw('b.on_hand - b.reserved ASC')->limit(20)
            ->get(['b.branch_id', 'i.name', 'i.unit', 'b.on_hand', 'b.reserved', 'b.value']);
        $depleted = (clone $stock)->whereColumn('b.on_hand', '<=', 'b.reserved')
            ->selectRaw('b.branch_id, COUNT(*) AS count')->groupBy('b.branch_id')->pluck('count', 'branch_id');
        $missingRecipes = DB::table('branch_menu_items as m')->join('products as p', 'p.id', '=', 'm.product_id')
            ->join('menu_categories as c', 'c.id', '=', 'p.menu_category_id')
            ->join('product_variants as v', 'v.product_id', '=', 'p.id')
            ->join('food_inventory_settings as s', 's.branch_id', '=', 'm.branch_id')
            ->whereIn('m.branch_id', $ids)->where('s.mode', StockControlMode::Enforce->value)
            ->where('m.is_available', true)->where('p.is_active', true)->where('v.is_active', true)->where('c.is_active', true)
            ->whereNotExists(fn (Builder $recipe) => $recipe->selectRaw('1')->from('food_recipe_versions as f')
                ->whereColumn('f.branch_id', 'm.branch_id')->whereColumn('f.variant_id', 'v.id')
                ->where('f.enabled', true)->whereNull('f.archived_at'))
            ->selectRaw('m.branch_id, COUNT(*) AS count')->groupBy('m.branch_id')->pluck('count', 'branch_id');

        $incidents = $this->scope('room_inspection_incidents', $ids)->whereIn('room_inspection_incidents.status', [IncidentStatus::Open, IncidentStatus::Acknowledged, IncidentStatus::Disputed]);
        $assetRows = (clone $incidents)->join('reservations as r', 'r.id', '=', 'room_inspection_incidents.reservation_id')
            ->whereColumn('r.branch_id', 'room_inspection_incidents.branch_id')->orderByDesc('room_inspection_incidents.id')->limit(10)
            ->get(['room_inspection_incidents.branch_id', 'item_name', 'kind', 'room_inspection_incidents.status', 'r.code']);
        $pending = $this->scope('payments', $ids)->where('status', PaymentStatus::Pending)->whereIn('method', PaymentMethod::transferMethods());
        $sepay = DB::table('payment_events as e')->join('payments as p', 'p.id', '=', 'e.payment_id')
            ->whereIn('p.branch_id', $ids)->whereIn('e.sepay_result', [SepayEventResult::AmountMismatch, SepayEventResult::Late, SepayEventResult::Review])
            ->where('e.created_at', '>=', $from)->where('e.created_at', '<', $to)->count();
        $arriving = (clone $stays)->where('status', ReservationStatus::Confirmed);
        $departing = (clone $stays)->where('status', ReservationStatus::CheckedIn);
        $this->today($arriving, $branches, 'check_in');
        $this->today($departing, $branches, 'check_out');
        $overdue = (clone $stays)->where('status', ReservationStatus::Confirmed);
        $this->today($overdue, $branches, 'check_in', '<');
        $sources = (clone $orderPeriod)->selectRaw(
            "CASE WHEN channel = 'pos' THEN 'POS' WHEN qr_service_location_id IS NOT NULL AND type = ? THEN 'QR phòng' WHEN qr_service_location_id IS NOT NULL THEN 'QR bàn' ELSE 'Web' END AS source, COUNT(*) AS count",
            [OrderType::SiteDelivery->value],
        )->groupBy('source')->pluck('count', 'source');

        $alerts = collect([
            $this->alert('Hết nguyên liệu khả dụng', 'Kho', 'danger', 'stock', $depleted),
            $this->alert('Sự cố kiểm kê chưa xử lý', 'Tài sản', 'danger', 'assets', $this->counts(clone $incidents)),
            $this->alert('Size mở bán thiếu công thức', 'Kho', 'warning', 'stock', $missingRecipes),
            $this->alert('Giữ chỗ sắp hết hạn', 'Lưu trú', 'warning', 'reservation', $this->counts((clone $stays)->where('status', ReservationStatus::PendingPayment)->where('hold_expires_at', '>', now())->where('hold_expires_at', '<=', now()->addMinutes(30)))),
            $this->alert('Đặt chỗ xác nhận cần gán phòng', 'Lưu trú', 'warning', 'reservation', $this->counts((clone $stays)->where('status', ReservationStatus::Confirmed)->whereNotExists(fn (Builder $q) => $q->selectRaw('1')->from('reservation_units')->whereColumn('reservation_id', 'reservations.id')))),
            $this->alert('Đơn chờ xác nhận', 'Đồ uống', 'warning', 'orders', $this->counts((clone $orders)->where('status', OrderStatus::Pending))),
            $this->alert('Quá ngày nhận phòng', 'Lưu trú', 'warning', 'reservation', $this->counts($overdue)),
            $this->alert('Đơn đang pha quá 20 phút', 'Đồ uống', 'warning', 'orders', $this->counts((clone $orders)->where('status', OrderStatus::Preparing)->where('preparing_at', '<', now()->subMinutes(20)))),
            $this->alert('Chuyển khoản chờ xử lý', 'Thanh toán', 'warning', 'payments', $this->counts(clone $pending)),
            $this->alert('Biên bản đang chờ ký', 'Tài sản', 'info', 'assets', $this->counts($this->scope('room_handovers', $ids)->where('status', HandoverStatus::AwaitingSignatures))),
            $this->alert('Phòng đang bảo trì', 'Lưu trú', 'info', 'rooms', $maintenance),
        ]);

        $rows = $branches->map(function (Branch $branch) use ($alerts, $bookable, $todayNights, $onSite, $cashByBranch, $refundByBranch, $orderCounts, $depleted, $maintenance): array {
            $id = $branch->id;

            return [
                'branch' => $branch,
                'stays' => (int) ($onSite[$id]->stays ?? 0),
                'guests' => (int) ($onSite[$id]->guests ?? 0),
                'units' => (int) ($bookable[$id] ?? 0),
                'occupied' => (int) ($todayNights[$id] ?? 0),
                'maintenance' => (int) ($maintenance[$id] ?? 0),
                'depleted' => (int) ($depleted[$id] ?? 0),
                'orders' => $orderCounts->get($id, collect())->sum('count'),
                'cash' => $this->money($cashByBranch[$id] ?? 0)->minus($this->money($refundByBranch[$id] ?? 0)),
                'critical' => $alerts->where('severity', 'danger')->sum(fn (array $alert) => $alert['counts'][$id] ?? 0),
                'alerts' => $alerts->sum(fn (array $alert) => $alert['counts'][$id] ?? 0),
            ];
        })->sortByDesc(fn (array $row) => [$row['critical'], $row['alerts']]);

        $cash = $cashByBranch->reduce(fn (Money $sum, $amount) => $sum->plus($this->money($amount)), Money::zero());
        $returned = $refundByBranch->reduce(fn (Money $sum, $amount) => $sum->plus($this->money($amount)), Money::zero());

        return [
            'branches' => $rows,
            'alerts' => $alerts->flatMap(fn (array $alert) => $alert['counts']->map(fn ($count, $id) => $alert + ['branch' => $branches->find($id), 'count' => (int) $count])->values()),
            'ordersOpen' => $openStates->sum(),
            'openStates' => $openStates,
            'orderStates' => $orderCounts->collapse()->groupBy('status')->map(fn ($group) => $group->sum('count')),
            'bookingStates' => $stayCounts->collapse()->groupBy('status')->map(fn ($group) => $group->sum('count')),
            'guests' => $rows->sum('guests'), 'occupied' => $rows->sum('occupied'), 'units' => $rows->sum('units'),
            'roomNights' => (int) (clone $periodNights)->sum('n.quantity'),
            'arriving' => $arriving->count(), 'departing' => $departing->count(), 'sources' => $sources, 'assigned' => $assigned,
            'roomBookedValue' => $this->money((clone $periodNights)->sum(DB::raw('n.quantity * n.unit_price'))),
            'completedValue' => $this->money((clone $completed)->sum('total')),
            'completedCount' => (clone $completed)->count(),
            'trend' => $this->trend($range, clone $orderPeriod, clone $stayPeriod),
            'cashTrend' => collect($range->days())->map(fn (string $day) => [
                'day' => $day, 'net' => $this->money($cashByDay[$day] ?? 0)->minus($this->money($refundByDay[$day] ?? 0)),
            ]),
            'sepayExceptions' => $sepay,
            'roomRanking' => $roomRanking, 'products' => $products, 'stock' => $stockRows,
            'stockValue' => $this->money((clone $stock)->sum('b.value')),
            'assetRows' => $assetRows, 'pendingPayments' => (clone $pending)->count(),
            'captured' => $cash, 'refunds' => $returned, 'net' => $cash->minus($returned),
            'audit' => $user->hasPermission(Permission::AuditView) ? DB::table('audit_logs')->whereIn('branch_id', $ids)->latest('id')->limit(8)->get(['action', 'branch_id', 'created_at']) : collect(),
        ];
    }

    private function scope(string $table, array $branches): Builder
    {
        return DB::table($table)->whereIn($table.'.branch_id', $branches);
    }

    private function today(Builder $query, Collection $branches, string $column, string $operator = '='): void
    {
        $query->where(function (Builder $dates) use ($branches, $column, $operator): void {
            $dates->whereRaw('1 = 0');
            foreach ($branches as $branch) {
                $dates->orWhere(fn (Builder $row) => $row->where('branch_id', $branch->id)
                    ->where($column, $operator, $branch->today()->toDateString()));
            }
        });
    }

    private function trend(DateRange $range, Builder $orders, Builder $stays): Collection
    {
        $day = ReportQuery::localDate('created_at');
        $orderDays = $orders->selectRaw($day.' AS day, COUNT(*) AS count')->groupBy('day')->pluck('count', 'day');
        $stayDays = $stays->selectRaw($day.' AS day, COUNT(*) AS count')->groupBy('day')->pluck('count', 'day');

        return collect($range->days())->map(fn (string $date) => [
            'day' => $date, 'orders' => (int) ($orderDays[$date] ?? 0), 'bookings' => (int) ($stayDays[$date] ?? 0),
        ]);
    }

    private function moneyByDay(Builder $query, string $column, string $amount): Collection
    {
        return $query->selectRaw(ReportQuery::localDate($column)." AS day, SUM({$amount}) AS total")
            ->groupBy('day')->pluck('total', 'day');
    }

    private function counts(Builder $query): Collection
    {
        return $query->selectRaw('branch_id, COUNT(*) AS count')->groupBy('branch_id')->pluck('count', 'branch_id');
    }

    private function stateCounts(Builder $query): Collection
    {
        return $query->selectRaw('branch_id, status, COUNT(*) AS count')->groupBy('branch_id', 'status')->get()->groupBy('branch_id');
    }

    private function alert(string $title, string $category, string $severity, string $target, Collection $counts): array
    {
        return compact('title', 'category', 'severity', 'target', 'counts');
    }

    private function money(int|float|string $value): Money
    {
        return Money::of((string) BigDecimal::of((string) $value)->toScale(2, RoundingMode::HalfUp));
    }
}
