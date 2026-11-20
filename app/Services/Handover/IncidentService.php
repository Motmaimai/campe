<?php

declare(strict_types=1);

namespace App\Services\Handover;

use App\Enums\Handover\IncidentKind;
use App\Enums\Handover\IncidentStatus;
use App\Enums\Reservation\ReservationStatus;
use App\Enums\Reservation\StayChargeKind;
use App\Enums\User\Permission;
use App\Exceptions\Domain\InvalidAssignment;
use App\Exceptions\Domain\InvalidStateTransition;
use App\Models\Reservation;
use App\Models\RoomInspectionIncident;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Stay\StayChargeService;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Inspection incidents. Nothing is charged automatically: a manager with
 * handover.resolve either closes the incident without charge or approves a
 * charge, which is added to the folio through StayChargeService (its own
 * permission and status rules apply).
 */
final class IncidentService
{
    public function __construct(
        private readonly StayChargeService $charges,
        private readonly AuditLogger $audit,
    ) {}

    public function resolveWithoutCharge(User $manager, RoomInspectionIncident $incident, string $note): RoomInspectionIncident
    {
        return $this->resolve($manager, $incident, $note, function (RoomInspectionIncident $incident) use ($manager, $note): void {
            $incident->forceFill(['status' => IncidentStatus::ResolvedNoCharge])->save();
            $this->audit->log('incident.resolved_no_charge', $incident, ['note' => mb_substr($note, 0, 255)], $manager);
        });
    }

    public function charge(User $manager, RoomInspectionIncident $incident, Money $amount, string $note): RoomInspectionIncident
    {
        if ($amount->minor <= 0) {
            throw new InvalidAssignment('Số tiền phải lớn hơn 0.');
        }

        return $this->resolve($manager, $incident, $note, function (RoomInspectionIncident $incident) use ($manager, $amount, $note): void {
            $reservation = Reservation::query()->findOrFail($incident->reservation_id);
            $charge = $this->charges->add($manager, $reservation, StayChargeKind::Charge, mb_substr('Bồi thường: '.$incident->item_name, 0, 160), 1, $amount);

            $incident->forceFill(['status' => IncidentStatus::Charged, 'charge_amount' => $amount->toDecimal(), 'stay_charge_id' => $charge->id])->save();
            $this->audit->log('incident.charged', $incident, ['amount' => $amount->toDecimal(), 'stay_charge_id' => $charge->id, 'note' => mb_substr($note, 0, 255)], $manager);
        });
    }

    /** Found after the guest left: recorded for follow-up, never billed by itself. */
    public function reportAfterCheckout(User $staff, Reservation $reservation, string $itemName, string $note): RoomInspectionIncident
    {
        if (! $staff->hasPermission(Permission::ReservationsCheckIn) || ! $staff->canAccessBranch($reservation->branch_id)) {
            throw new AuthorizationException('Bạn không có quyền ghi nhận sự cố tại chi nhánh này.');
        }

        if ($reservation->status !== ReservationStatus::CheckedOut) {
            throw new InvalidStateTransition('Chỉ ghi nhận sự cố sau trả phòng cho đặt chỗ đã trả phòng.');
        }

        if (trim($itemName) === '' || trim($note) === '') {
            throw new InvalidAssignment('Nhập tên tài sản và mô tả sự cố.');
        }

        $incident = new RoomInspectionIncident;
        $incident->forceFill([
            'branch_id' => $reservation->branch_id,
            'reservation_id' => $reservation->id,
            'kind' => IncidentKind::Other,
            'status' => IncidentStatus::Open,
            'item_name' => mb_substr(trim($itemName), 0, 120),
            'staff_note' => mb_substr(trim($note), 0, 2000),
            'after_checkout' => true,
            'reported_by' => $staff->id,
        ])->save();

        $this->audit->log('incident.reported_after_checkout', $incident, ['reservation' => $reservation->code], $staff);

        return $incident;
    }

    private function resolve(User $manager, RoomInspectionIncident $incident, string $note, \Closure $apply): RoomInspectionIncident
    {
        if (! $manager->hasPermission(Permission::HandoverResolve) || ! $manager->canAccessBranch($incident->branch_id)) {
            throw new AuthorizationException('Cần quyền Quản lý chi nhánh để xử lý bất thường.');
        }

        if (trim($note) === '') {
            throw new InvalidAssignment('Vui lòng ghi chú cách xử lý.');
        }

        return DB::transaction(function () use ($manager, $incident, $note, $apply): RoomInspectionIncident {
            $incident = RoomInspectionIncident::query()->lockForUpdate()->findOrFail($incident->id);

            if (! $incident->status->isOpen()) {
                throw new InvalidStateTransition('Bất thường này đã được xử lý.');
            }

            $apply($incident);
            $incident->forceFill(['resolved_by' => $manager->id, 'resolved_at' => now(), 'resolution_note' => mb_substr(trim($note), 0, 255)])->save();

            return $incident;
        });
    }
}
