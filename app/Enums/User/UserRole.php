<?php

declare(strict_types=1);

namespace App\Enums\User;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum UserRole: string implements HasColor, HasLabel
{
    case SuperAdmin = 'super_admin';
    case BranchAdmin = 'branch_admin';
    case BranchStaff = 'branch_staff';
    case Customer = 'customer';

    /**
     * The single source of truth for what each role may do.
     *
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::SuperAdmin => Permission::cases(),
            self::BranchAdmin => [
                Permission::BranchesUpdate,
                Permission::ScenesManage,
                Permission::StaffManage,
                Permission::StaffPerformanceManage,
                Permission::MenuManage,
                Permission::AccommodationManage,
                Permission::ReservationsView,
                Permission::ReservationsManage,
                Permission::BookingPoliciesManage,
                Permission::ReservationsCheckIn,
                Permission::OrdersView,
                Permission::OrdersProcess,
                Permission::QrLocationsManage,
                Permission::PaymentsView,
                Permission::SepayTransactionsView,
                Permission::PaymentsRecordOffline,
                Permission::PosOperate,
                Permission::PaymentsCollectDesk,
                Permission::PosDiscount,
                Permission::PromotionsManage,
                Permission::InventoryManage,
                Permission::FoodInventoryManage,
                Permission::HandoverResolve,
                Permission::RefundsCreate,
                Permission::ReviewsModerate,
                Permission::ReportsBranch,
                Permission::AnalyticsView,
            ],
            self::BranchStaff => [
                Permission::SepayTransactionsView,
                Permission::ReservationsView,
                Permission::ReservationsCheckIn,
                Permission::OrdersView,
                Permission::OrdersProcess,
                Permission::PosOperate,
                Permission::PaymentsCollectDesk,
            ],
            self::Customer => [],
        };
    }

    public function hasPermission(Permission $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /** Roles whose data access is limited to their assigned branches. */
    public function isBranchScoped(): bool
    {
        return in_array($this, [self::BranchAdmin, self::BranchStaff], true);
    }

    /** Filament /admin: management roles only. Branch staff work in /staff. */
    public function canAccessAdmin(): bool
    {
        return in_array($this, [self::SuperAdmin, self::BranchAdmin], true);
    }

    /** Staff Operations Portal (/staff): everyone who works at a branch. */
    public function canAccessStaff(): bool
    {
        return in_array($this, [self::SuperAdmin, self::BranchAdmin, self::BranchStaff], true);
    }

    /**
     * Roles this role may assign to other users.
     *
     * @return list<self>
     */
    public function assignableRoles(): array
    {
        return match ($this) {
            self::SuperAdmin => self::cases(),
            self::BranchAdmin => [self::BranchStaff],
            default => [],
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Quản trị hệ thống',
            self::BranchAdmin => 'Quản lý chi nhánh',
            self::BranchStaff => 'Nhân viên chi nhánh',
            self::Customer => 'Khách hàng',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::SuperAdmin => 'danger',
            self::BranchAdmin => 'warning',
            self::BranchStaff => 'info',
            self::Customer => 'gray',
        };
    }
}
