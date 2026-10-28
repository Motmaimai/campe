<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\Order\OrderStatus;
use App\Enums\Payment\PaymentStatus;
use App\Enums\Reservation\ReservationStatus;
use App\Enums\User\Permission;
use App\Enums\User\UserRole;
use PHPUnit\Framework\TestCase;

final class StateTransitionTest extends TestCase
{
    public function test_terminal_reservation_states_have_no_exits(): void
    {
        foreach ([ReservationStatus::CheckedOut, ReservationStatus::Cancelled, ReservationStatus::Expired, ReservationStatus::NoShow] as $status) {
            $this->assertTrue($status->isTerminal(), $status->value);
        }

        $this->assertFalse(ReservationStatus::Expired->canTransitionTo(ReservationStatus::Confirmed));
        $this->assertFalse(ReservationStatus::PendingPayment->canTransitionTo(ReservationStatus::CheckedIn));
    }

    public function test_order_cannot_complete_after_cancellation(): void
    {
        $this->assertFalse(OrderStatus::Cancelled->canTransitionTo(OrderStatus::Completed));
        $this->assertFalse(OrderStatus::Pending->canTransitionTo(OrderStatus::Ready));
        $this->assertTrue(OrderStatus::Ready->canTransitionTo(OrderStatus::Completed));
    }

    public function test_payment_cannot_succeed_from_failed_or_expired(): void
    {
        $this->assertFalse(PaymentStatus::Failed->canTransitionTo(PaymentStatus::Succeeded));
        $this->assertFalse(PaymentStatus::Expired->canTransitionTo(PaymentStatus::Succeeded));
        $this->assertTrue(PaymentStatus::Pending->canTransitionTo(PaymentStatus::Succeeded));
    }

    public function test_permission_matrix(): void
    {
        $this->assertTrue(UserRole::SuperAdmin->hasPermission(Permission::ReportsGlobal));
        $this->assertFalse(UserRole::BranchAdmin->hasPermission(Permission::ReportsGlobal));
        $this->assertFalse(UserRole::BranchAdmin->hasPermission(Permission::BranchesManage));
        $this->assertTrue(UserRole::BranchAdmin->hasPermission(Permission::StaffManage));
        $this->assertFalse(UserRole::BranchStaff->hasPermission(Permission::StaffManage));
        $this->assertFalse(UserRole::BranchStaff->hasPermission(Permission::PaymentsRecordOffline));
        $this->assertTrue(UserRole::BranchStaff->hasPermission(Permission::OrdersProcess));
        $this->assertSame([], UserRole::Customer->permissions());
        $this->assertSame([UserRole::BranchStaff], UserRole::BranchAdmin->assignableRoles());
        $this->assertSame([], UserRole::BranchStaff->assignableRoles());
    }
}
