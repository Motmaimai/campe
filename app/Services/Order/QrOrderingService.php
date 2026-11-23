<?php

declare(strict_types=1);

namespace App\Services\Order;

use App\Enums\Accommodation\AccommodationStatus;
use App\Enums\Accommodation\AccommodationUnitStatus;
use App\Enums\Reservation\ReservationStatus;
use App\Enums\User\Permission;
use App\Exceptions\Domain\InvalidAssignment;
use App\Exceptions\Domain\InvalidOrder;
use App\Models\AccommodationUnit;
use App\Models\QrServiceLocation;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\BranchScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class QrOrderingService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function findActive(string $token, bool $locking = false): ?QrServiceLocation
    {
        $location = config('campe.orders.qr_enabled') && preg_match('/\A[0-9a-f]{64}\z/', $token) ? QrServiceLocation::query()
            ->with(['branch', 'unit.accommodationType'])
            ->where('token', $token)->where('is_active', true)
            ->when($locking, fn ($query) => $query->lockForUpdate())->first() : null;

        return $location;
    }

    public function resolve(string $token, bool $locking = false): QrServiceLocation
    {
        $location = $this->findActive($token, $locking);
        if ($location === null || ! $location->branch->status->isPubliclyVisible()) {
            throw new InvalidOrder('Mã QR không còn nhận đơn. Vui lòng hỏi nhân viên.');
        }

        if ($reason = $this->unavailableReason($location)) {
            throw new InvalidOrder($reason);
        }

        return $location;
    }

    public function unavailableReason(QrServiceLocation $location): ?string
    {
        if (! $location->branch->isOrderable()) {
            return 'Chi nhánh hiện chưa nhận đơn trực tuyến.';
        }

        if ($location->accommodation_unit_id !== null && ! $location->branch->offers_site_delivery) {
            return 'Chi nhánh hiện chưa bật giao đồ uống tới phòng.';
        }

        if ($location->accommodation_unit_id !== null && (
            $location->unit?->status !== AccommodationUnitStatus::Active
            || $location->unit->accommodationType?->status !== AccommodationStatus::Active
            || $location->unit->accommodationType->branch_id !== $location->branch_id
        )) {
            return 'Phòng này hiện chưa nhận đơn qua QR.';
        }

        return null;
    }

    /** @return array{code: string, name: string} */
    public function suggestLocation(User $actor, int|string|null $branchId, int|string|null $unitId): array
    {
        $branch = BranchScope::resolve($actor, $branchId);
        $location = new QrServiceLocation;
        $location->branch_id = $branch->id;
        $this->authorize($actor, $location);

        $unit = $unitId === null ? null : AccommodationUnit::query()
            ->whereHas('accommodationType', fn ($query) => $query->where('branch_id', $branch->id))
            ->findOrFail($unitId);

        do {
            $suffix = strtoupper(bin2hex(random_bytes(3)));
            $code = ($unit ? 'PHONG-' : 'BAN-').$suffix;
        } while (QrServiceLocation::query()->where('branch_id', $branch->id)->where('code', $code)->exists());

        return ['code' => $code, 'name' => $unit ? mb_substr($unit->name, 0, 75) : 'Bàn '.$suffix];
    }

    public function requireStay(User $customer, QrServiceLocation $location, bool $locking = false): ?Reservation
    {
        if (! $customer->canAccessCustomerArea()) {
            throw new AuthorizationException('Cần đăng nhập bằng tài khoản khách hàng.');
        }

        if ($location->accommodation_unit_id === null) {
            return null;
        }

        $stay = Reservation::query()
            ->where('branch_id', $location->branch_id)->where('user_id', $customer->id)
            ->where('status', ReservationStatus::CheckedIn)
            ->whereHas('units', fn ($query) => $query->whereKey($location->accommodation_unit_id))
            ->when($locking, fn ($query) => $query->lockForUpdate())->first();

        return $stay ?? throw new InvalidOrder('Bạn cần đang lưu trú và được xếp đúng phòng để đặt món bằng mã này.');
    }

    public function requireGuestRoom(QrServiceLocation $location, bool $locking = false): void
    {
        if ($location->accommodation_unit_id === null) {
            return;
        }

        $stay = Reservation::query()->where('branch_id', $location->branch_id)
            ->where('status', ReservationStatus::CheckedIn)
            ->whereHas('units', fn ($query) => $query->whereKey($location->accommodation_unit_id))
            ->when($locking, fn ($query) => $query->lockForUpdate())->first(['id']);
        if ($stay === null) {
            throw new InvalidOrder('Phòng này chưa có lượt lưu trú đang nhận phòng.');
        }
    }

    public function authorize(User $actor, QrServiceLocation $location): void
    {
        if (! $actor->hasPermission(Permission::QrLocationsManage) || ! $actor->canAccessBranch($location->branch_id)) {
            throw new AuthorizationException('Bạn không có quyền quản lý mã QR tại chi nhánh này.');
        }
    }

    public function save(User $actor, ?QrServiceLocation $location, array $data): QrServiceLocation
    {
        $location ??= new QrServiceLocation;
        $branch = $location->exists
            ? BranchScope::resolve($actor, $location->branch_id)
            : BranchScope::resolve($actor, $data['branch_id'] ?? null);
        $location->branch_id = $branch->id;
        $this->authorize($actor, $location);

        return DB::transaction(function () use ($actor, $location, $branch, $data): QrServiceLocation {
            if ($location->exists) {
                $location = QrServiceLocation::query()->lockForUpdate()->findOrFail($location->id);
            }

            $unitId = $location->exists ? $location->accommodation_unit_id : ($data['accommodation_unit_id'] ?? null);
            $validator = Validator::make($data, [
                'code' => ['required', 'alpha_dash:ascii', 'max:24', Rule::unique('qr_service_locations')->where('branch_id', $branch->id)->ignore($location->id)],
                'name' => ['required', 'string', 'max:75'],
                'area' => ['nullable', 'string', 'max:42'],
                'is_active' => ['required', 'boolean'],
                'accommodation_unit_id' => ['nullable', 'integer', 'min:1'],
            ], [], ['name' => 'tên vị trí', 'code' => 'mã vị trí', 'area' => 'khu vực']);
            if ($validator->fails()) {
                throw new InvalidAssignment($validator->errors()->first());
            }

            if ($unitId !== null && (
                ! AccommodationUnit::query()->whereKey($unitId)->whereHas('accommodationType', fn ($query) => $query->where('branch_id', $branch->id))->exists()
                || QrServiceLocation::query()->where('accommodation_unit_id', $unitId)->when($location->exists, fn ($query) => $query->whereKeyNot($location->id))->exists()
            )) {
                throw new InvalidAssignment('Phòng phải thuộc chi nhánh này và chưa được gắn mã QR khác.');
            }

            $location->forceFill($validator->safe()->except('accommodation_unit_id') + [
                'accommodation_unit_id' => $unitId,
                'token' => $location->token ?? bin2hex(random_bytes(32)),
            ])->save();

            $this->audit->log('qr_location.saved', null, ['location_id' => $location->id, 'active' => $location->is_active], $actor, $branch->id);

            return $location;
        });
    }

    public function rotate(User $actor, QrServiceLocation $location): void
    {
        $this->authorize($actor, $location);

        DB::transaction(function () use ($actor, $location): void {
            $location = QrServiceLocation::query()->lockForUpdate()->findOrFail($location->id);
            $location->forceFill(['token' => bin2hex(random_bytes(32))])->save();
            $this->audit->log('qr_location.rotated', null, ['location_id' => $location->id], $actor, $location->branch_id);
        });
    }
}
