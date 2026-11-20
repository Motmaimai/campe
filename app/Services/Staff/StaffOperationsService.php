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
use Illuminate\Support\Collection;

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

        return $report;
    }

    /**
     * Recent receipts for reprinting / showing to the guest: orders (POS and
     * online) and stays of the branch, optionally filtered by code.
     *
     * @return array{orders: Collection<int, Order>, reservations: Collection<int, Reservation>}
     */
    public function receipts(User $user, Branch $branch, ?string $search = null): array
    {
        $this->authorize($user, $branch, Permission::OrdersView);
        $code = $search !== null ? mb_strtoupper(trim($search)) : null;

        return [
            'orders' => Order::query()->where('branch_id', $branch->id)
                ->whereNotIn('status', [OrderStatus::AwaitingPayment])
                ->when($code, fn (Builder $q) => $q->where('code', 'like', '%'.$code.'%'))
                ->with('createdBy:id,name')->withCount('items')->latest('id')->limit(25)->get(),
            'reservations' => $user->hasPermission(Permission::ReservationsView)
                ? Reservation::query()->where('branch_id', $branch->id)
                    ->whereIn('status', [ReservationStatus::Confirmed, ReservationStatus::CheckedIn, ReservationStatus::CheckedOut])
                    ->when($code, fn (Builder $q) => $q->where('code', 'like', '%'.$code.'%'))
                    ->latest('id')->limit(15)->get(['id', 'code', 'guest_name', 'check_in', 'check_out', 'status', 'total', 'currency'])
                : collect(),
        ];
    }

    private function authorize(User $user, Branch $branch, Permission $permission): void
    {
        if (! $user->hasPermission($permission) || ! $user->canAccessBranch($branch)) {
            throw new AuthorizationException('Bạn không có quyền xem dữ liệu chi nhánh này.');
        }
    }
}
