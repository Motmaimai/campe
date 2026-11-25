<?php

declare(strict_types=1);

namespace App\Services\Staff;

use App\Enums\Handover\HandoverStatus;
use App\Enums\Handover\IncidentStatus;
use App\Enums\Order\OrderChannel;
use App\Enums\Order\OrderStatus;
use App\Enums\Payment\PaymentStatus;
use App\Enums\Reservation\ReservationStatus;
use App\Enums\User\Permission;
use App\Models\Branch;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\RoomHandover;
use App\Models\RoomInspectionIncident;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Read models for the Staff Operations Portal: one branch at a time, counts
 * and lists only (no money unless the viewer has reports.branch).
 */
final class StaffOperationsService
{
    public const BOARD_TABS = [
        'upcoming' => 'Sắp đến',
        'arrivals' => 'Chờ nhận phòng',
        'in_house' => 'Đang lưu trú',
        'departures' => 'Sắp trả phòng',
        'completed' => 'Đã hoàn tất',
        'cancelled' => 'Đã hủy',
    ];

    /** @return array<string, int> */
    public function dashboard(User $user, Branch $branch): array
    {
        $this->authorize($user, $branch, Permission::ReservationsView);
        $today = $branch->today()->toDateString();
        $res = fn () => Reservation::query()->where('branch_id', $branch->id);

        return [
            'arrivals_today' => $res()->where('status', ReservationStatus::Confirmed)->whereDate('check_in', $today)->count(),
            'awaiting_check_in' => $res()->where('status', ReservationStatus::Confirmed)->whereDate('check_in', '<=', $today)->count(),
            'check_in_requests' => $res()->where('status', ReservationStatus::Confirmed)->whereNotNull('checkin_requested_at')->count(),
            'departures_today' => $res()->where('status', ReservationStatus::CheckedIn)->whereDate('check_out', '<=', $today)->count(),
            'in_house' => $res()->where('status', ReservationStatus::CheckedIn)->count(),
            'units_occupied' => (int) Reservation::query()->where('reservations.branch_id', $branch->id)->where('reservations.status', ReservationStatus::CheckedIn)
                ->join('reservation_units', 'reservation_units.reservation_id', '=', 'reservations.id')->count(),
            'pos_open' => Order::query()->where('branch_id', $branch->id)->whereIn('status', [OrderStatus::AwaitingPayment, ...OrderStatus::openCases()])->count(),
            'handovers_pending' => RoomHandover::query()->where('branch_id', $branch->id)->whereIn('status', [HandoverStatus::Draft, HandoverStatus::AwaitingSignatures])->count(),
            'incidents_open' => RoomInspectionIncident::query()->where('branch_id', $branch->id)->whereIn('status', [IncidentStatus::Open, IncidentStatus::Acknowledged, IncidentStatus::Disputed])->count(),
        ];
    }

    /** Today's arrivals and departures for the task list (small, eager-loaded). */
    public function todayTasks(User $user, Branch $branch): array
    {
        $this->authorize($user, $branch, Permission::ReservationsView);

        return [
            'arrivals' => $this->board($user, $branch, 'arrivals')->limit(8)->get(),
            'departures' => $this->board($user, $branch, 'departures')->limit(8)->get(),
            'orders' => $user->hasPermission(Permission::OrdersView)
                ? Order::query()->where('branch_id', $branch->id)
                    ->whereIn('status', [OrderStatus::AwaitingPayment, ...OrderStatus::openCases()])
                    ->oldest('created_at')->orderBy('id')->limit(6)->get(['id', 'code', 'channel', 'status', 'created_at'])
                : collect(),
        ];
    }

    /** @return Builder<Reservation> */
    public function board(User $user, Branch $branch, string $tab, ?string $search = null): Builder
    {
        $this->authorize($user, $branch, Permission::ReservationsView);
        $today = $branch->today()->toDateString();

        return Reservation::query()
            ->where('branch_id', $branch->id)
            ->with(['units:accommodation_units.id,name', 'accommodationType:id,name'])
            ->withSum(['payments as paid_amount' => fn (Builder $q) => $q->whereIn('status', PaymentStatus::capturedCases())], 'amount')
            ->withCount(['handovers as signed_check_in_count' => fn (Builder $q) => $q->where('type', 'check_in')->where('status', HandoverStatus::Completed)])
            ->when($tab === 'upcoming', fn (Builder $q) => $q->where('status', ReservationStatus::Confirmed)->whereDate('check_in', '>', $today)->orderBy('check_in'))
            ->when($tab === 'arrivals', fn (Builder $q) => $q->where('status', ReservationStatus::Confirmed)->whereDate('check_in', '<=', $today)->orderBy('check_in'))
            ->when($tab === 'in_house', fn (Builder $q) => $q->where('status', ReservationStatus::CheckedIn)->whereDate('check_out', '>', $today)->orderBy('check_out'))
            ->when($tab === 'departures', fn (Builder $q) => $q->where('status', ReservationStatus::CheckedIn)->whereDate('check_out', '<=', $today)->orderBy('check_out'))
            ->when($tab === 'completed', fn (Builder $q) => $q->where('status', ReservationStatus::CheckedOut)->latest('checked_out_at'))
            ->when($tab === 'cancelled', fn (Builder $q) => $q->whereIn('status', [ReservationStatus::Cancelled, ReservationStatus::Expired, ReservationStatus::NoShow])->latest('updated_at'))
            ->when(filled($search), function (Builder $q) use ($search): void {
                $term = '%'.str_replace(['%', '_'], ['\%', '\_'], trim((string) $search)).'%';
                $q->where(fn (Builder $w) => $w->where('code', 'like', mb_strtoupper($term))
                    ->orWhere('guest_name', 'like', $term)->orWhere('guest_phone', 'like', $term));
            });
    }

    /** Counts shown on the working tabs. @return array<string, int> */
    public function tabCounts(User $user, Branch $branch): array
    {
        $this->authorize($user, $branch, Permission::ReservationsView);
        $today = $branch->today()->toDateString();
        $q = fn () => Reservation::query()->where('branch_id', $branch->id);

        return [
            'arrivals' => $q()->where('status', ReservationStatus::Confirmed)->whereDate('check_in', '<=', $today)->count(),
            'in_house' => $q()->where('status', ReservationStatus::CheckedIn)->whereDate('check_out', '>', $today)->count(),
            'departures' => $q()->where('status', ReservationStatus::CheckedIn)->whereDate('check_out', '<=', $today)->count(),
        ];
    }

    /** One-line "what to do next" for a list row (the detail page has the full checklist). */
    public static function nextAction(Reservation $r, CarbonInterface $today): ?string
    {
        return match (true) {
            $r->status === ReservationStatus::PendingPayment => 'Chờ khách thanh toán giữ chỗ',
            $r->status === ReservationStatus::Confirmed && $r->check_in->gt($today) => $r->units->isEmpty() ? 'Gán & chuẩn bị phòng' : 'Chuẩn bị phòng',
            $r->status === ReservationStatus::Confirmed => 'Kiểm kê & giao phòng',
            $r->status === ReservationStatus::CheckedIn && $r->check_out->gt($today) => 'Đang lưu trú',
            $r->status === ReservationStatus::CheckedIn => 'Kiểm tra, thu tiền & trả phòng',
            default => null,
        };
    }

    /** @return array<string, mixed> */
    public function report(User $user, Branch $branch, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $this->authorize($user, $branch, Permission::ReservationsView);
        [$start, $end] = [$from->startOfDay()->utc(), $to->endOfDay()->utc()];
        $orders = fn () => Order::query()->where('branch_id', $branch->id)->whereBetween('created_at', [$start, $end]);

        $report = [
            'pos_orders' => $orders()->where('channel', OrderChannel::Pos)->count(),
            'pos_completed' => $orders()->where('channel', OrderChannel::Pos)->where('status', OrderStatus::Completed)->count(),
            'online_orders' => $orders()->where('channel', OrderChannel::Online)->count(),
            'orders_cancelled' => $orders()->whereIn('status', [OrderStatus::Cancelled, OrderStatus::Rejected])->count(),
            'checked_in' => Reservation::query()->where('branch_id', $branch->id)->whereBetween('checked_in_at', [$start, $end])->count(),
            'checked_out' => Reservation::query()->where('branch_id', $branch->id)->whereBetween('checked_out_at', [$start, $end])->count(),
            'handovers_completed' => RoomHandover::query()->where('branch_id', $branch->id)->whereBetween('completed_at', [$start, $end])->count(),
            'handovers_pending' => RoomHandover::query()->where('branch_id', $branch->id)->whereIn('status', [HandoverStatus::Draft, HandoverStatus::AwaitingSignatures])->count(),
            'handovers_disputed' => RoomHandover::query()->where('branch_id', $branch->id)->where('status', HandoverStatus::Disputed)->whereBetween('completed_at', [$start, $end])->count(),
            'incidents_open' => RoomInspectionIncident::query()->where('branch_id', $branch->id)->whereIn('status', [IncidentStatus::Open, IncidentStatus::Acknowledged, IncidentStatus::Disputed])->count(),
            'remaining_arrivals' => Reservation::query()->where('branch_id', $branch->id)->where('status', ReservationStatus::Confirmed)->whereDate('check_in', '<=', $branch->today()->toDateString())->count(),
            'remaining_departures' => Reservation::query()->where('branch_id', $branch->id)->where('status', ReservationStatus::CheckedIn)->whereDate('check_out', '<=', $branch->today()->toDateString())->count(),
            'pos_sales' => null,
        ];

        // Money only with the existing branch-report permission (Branch Admin and above).
        if ($user->hasPermission(Permission::ReportsBranch)) {
            $report['pos_sales'] = Payment::query()->where('branch_id', $branch->id)->whereIn('status', PaymentStatus::capturedCases())
                ->whereBetween('succeeded_at', [$start, $end])
                ->whereHasMorph('payable', [Order::class], fn (Builder $q) => $q->where('channel', OrderChannel::Pos))
                ->pluck('amount')
                ->reduce(fn (Money $carry, $amount) => $carry->plus(Money::of((string) $amount)), Money::zero());
        }
        $report['timeline'] = $this->timeline($branch, $from, $to, $orders());

        return $report;
    }

    private function timeline(Branch $branch, CarbonImmutable $from, CarbonImmutable $to, Builder $orders): array
    {
        $days = [];
        for ($day = $from; $day->lte($to); $day = $day->addDay()) {
            $days[$day->toDateString()] = ['label' => $day->format('d/m'), 'pos' => 0, 'online' => 0, 'arrivals' => 0, 'departures' => 0];
        }
        foreach ($orders->select(['created_at', 'channel'])->cursor() as $order) {
            $date = $order->created_at->setTimezone($branch->timezone)->toDateString();
            $days[$date][$order->channel === OrderChannel::Pos ? 'pos' : 'online']++;
        }
        foreach (['checked_in_at' => 'arrivals', 'checked_out_at' => 'departures'] as $column => $key) {
            $reservations = Reservation::query()->where('branch_id', $branch->id)
                ->whereBetween($column, [$from->startOfDay()->utc(), $to->endOfDay()->utc()])->select($column);
            foreach ($reservations->cursor() as $reservation) {
                $date = $reservation->{$column}->setTimezone($branch->timezone)->toDateString();
                $days[$date][$key]++;
            }
        }

        return array_values($days);
    }

    public function receipts(User $user, Branch $branch, string $kind, string $search, ?CarbonImmutable $date, int $perPage): LengthAwarePaginator
    {
        $this->authorize($user, $branch, Permission::OrdersView);
        $isStay = $kind === 'stays';
        if ($isStay) {
            $this->authorize($user, $branch, Permission::ReservationsView);
        }

        $query = $isStay
            ? Reservation::query()
                ->select(['id', 'code', 'guest_name', 'check_in', 'check_out', 'status', 'created_at'])
                ->whereIn('status', [ReservationStatus::Confirmed, ReservationStatus::CheckedIn, ReservationStatus::CheckedOut])
            : Order::query()->select(['id', 'code', 'channel', 'payment_method', 'status', 'total', 'created_at'])
                ->whereNotIn('status', [OrderStatus::AwaitingPayment])->withCount('items');
        $term = mb_substr(trim($search), 0, 100);
        if ($term !== '') {
            $pattern = '%'.strtr(mb_strtoupper($term), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(function (Builder $scope) use ($pattern, $isStay): void {
                $scope->whereRaw("UPPER(code) LIKE ? ESCAPE '!'", [$pattern]);
                if ($isStay) {
                    $scope->orWhereRaw("UPPER(guest_name) LIKE ? ESCAPE '!'", [$pattern]);
                }
            });
        }

        return $query->where('branch_id', $branch->id)
            ->when($date, fn (Builder $scope) => $scope->where('created_at', '>=', $date->startOfDay()->utc())
                ->where('created_at', '<', $date->addDay()->startOfDay()->utc()))
            ->latest('created_at')->orderByDesc('id')->paginate($perPage);
    }

    private function authorize(User $user, Branch $branch, Permission $permission): void
    {
        if (! $user->hasPermission($permission) || ! $user->canAccessBranch($branch)) {
            throw new AuthorizationException('Bạn không có quyền xem dữ liệu chi nhánh này.');
        }
    }
}
