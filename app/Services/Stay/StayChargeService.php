<?php

declare(strict_types=1);

namespace App\Services\Stay;

use App\Enums\Reservation\ReservationStatus;
use App\Enums\Reservation\StayChargeKind;
use App\Enums\User\Permission;
use App\Exceptions\Domain\InvalidStateTransition;
use App\Exceptions\Domain\PaymentException;
use App\Models\Reservation;
use App\Models\StayCharge;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/** Extra services, surcharges and discounts on a stay. Branch Admins (reservations.manage) only. */
final class StayChargeService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly FolioService $folios,
    ) {}

    public function add(User $actor, Reservation $reservation, StayChargeKind $kind, string $description, int $quantity, Money $unitPrice): StayCharge
    {
        $this->authorize($actor, $reservation);

        $description = trim($description);
        if ($description === '' || mb_strlen($description) > 160) {
            throw new PaymentException('Vui lòng nhập nội dung (tối đa 160 ký tự).');
        }

        if ($quantity < 1 || $quantity > 99 || $unitPrice->minor <= 0 || $unitPrice->minor % 100 !== 0) {
            throw new PaymentException('Số lượng từ 1 đến 99 và đơn giá phải lớn hơn 0.');
        }

        return DB::transaction(function () use ($actor, $reservation, $kind, $description, $quantity, $unitPrice): StayCharge {
            $reservation = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);

            if (! in_array($reservation->status, [ReservationStatus::Confirmed, ReservationStatus::CheckedIn], true)) {
                throw new InvalidStateTransition('Chỉ thêm phụ phí/giảm giá cho đặt chỗ đã xác nhận hoặc đang lưu trú.');
            }

            $amount = $unitPrice->times($quantity);

            if ($kind === StayChargeKind::Discount && $amount->greaterThan($this->folios->for($reservation)->total)) {
                throw new PaymentException('Giảm giá không được vượt quá tổng tiền lưu trú.');
            }

            $charge = new StayCharge;
            $charge->forceFill([
                'reservation_id' => $reservation->id,
                'branch_id' => $reservation->branch_id,
                'kind' => $kind,
                'description' => $description,
                'quantity' => $quantity,
                'unit_price' => $unitPrice->toDecimal(),
                'amount' => $amount->toDecimal(),
                'created_by' => $actor->id,
            ])->save();

            $this->audit->log("stay_charge.{$kind->value}_added", $reservation, [
                'charge_id' => $charge->id, 'description' => $description, 'amount' => $charge->amount,
            ], $actor);

            return $charge;
        });
    }

    public function void(User $actor, StayCharge $charge, string $reason): StayCharge
    {
        $this->authorize($actor, $charge->reservation);

        if (blank($reason)) {
            throw new PaymentException('Vui lòng nhập lý do hủy.');
        }

        return DB::transaction(function () use ($actor, $charge, $reason): StayCharge {
            $charge = StayCharge::query()->lockForUpdate()->findOrFail($charge->id);

            if ($charge->voided_at !== null) {
                return $charge;
            }

            $charge->forceFill(['voided_at' => now(), 'voided_by' => $actor->id, 'void_reason' => mb_substr($reason, 0, 255)])->save();
            $this->audit->log('stay_charge.voided', $charge->reservation, ['charge_id' => $charge->id, 'reason' => $reason], $actor);

            return $charge;
        });
    }

    private function authorize(User $actor, Reservation $reservation): void
    {
        if (! $actor->hasPermission(Permission::ReservationsManage) || ! $actor->canAccessBranch($reservation->branch_id)) {
            throw new AuthorizationException('Bạn không có quyền điều chỉnh chi phí của đặt chỗ này.');
        }
    }
}
