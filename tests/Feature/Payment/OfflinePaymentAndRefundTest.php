<?php

declare(strict_types=1);

namespace Tests\Feature\Payment;

use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentStatus;
use App\Enums\Reservation\ReservationStatus;
use App\Exceptions\Domain\PaymentException;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Payment\PaymentService;
use App\Services\Payment\RefundService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\Concerns\SendsSandboxWebhooks;
use Tests\TestCase;

final class OfflinePaymentAndRefundTest extends TestCase
{
    use BuildsCampeFixtures;
    use RefreshDatabase;
    use SendsSandboxWebhooks;

    public function test_branch_admin_records_bank_transfer_which_confirms_the_reservation(): void
    {
        $branch = $this->branch();
        $reservation = $this->book($this->accommodationType($branch), $this->stay(10, 1), method: PaymentMethod::BankTransfer);
        $admin = User::factory()->branchAdmin($branch)->create();

        app(PaymentService::class)->recordOfflinePayment($admin, $reservation->payments()->sole());

        $this->assertSame(ReservationStatus::Confirmed, $reservation->fresh()->status);
        $this->assertSame($admin->id, $reservation->payments()->sole()->recorded_by);
        $this->assertTrue(AuditLog::query()->where('action', 'payment.recorded_offline')->where('user_id', $admin->id)->exists());
    }

    public function test_staff_cannot_record_payments(): void
    {
        $branch = $this->branch();
        $reservation = $this->book($this->accommodationType($branch), $this->stay(10, 1));

        $this->expectException(AuthorizationException::class);
        app(PaymentService::class)->recordOfflinePayment(User::factory()->staff($branch)->create(), $reservation->payments()->sole());
    }

    public function test_admin_of_another_branch_cannot_record_payments(): void
    {
        $reservation = $this->book($this->accommodationType(), $this->stay(10, 1));

        $this->expectException(AuthorizationException::class);
        app(PaymentService::class)->recordOfflinePayment(User::factory()->branchAdmin()->create(), $reservation->payments()->sole());
    }

    public function test_online_payments_cannot_be_marked_paid_manually(): void
    {
        $branch = $this->branch();
        $reservation = $this->book($this->accommodationType($branch), $this->stay(10, 1), method: PaymentMethod::Online);

        $this->expectException(PaymentException::class);
        app(PaymentService::class)->recordOfflinePayment(User::factory()->branchAdmin($branch)->create(), $reservation->payments()->sole());
    }

    public function test_partial_then_full_refund_and_over_refund_rejection(): void
    {
        $branch = $this->branch();
        $reservation = $this->book($this->accommodationType($branch, price: '1000000.00'), $this->stay(10, 1), method: PaymentMethod::Online);
        $payment = $reservation->payments()->sole();
        $this->sandboxWebhook($payment)->assertOk();
        $admin = User::factory()->branchAdmin($branch)->create();
        $refunds = app(RefundService::class);

        $refunds->refund($admin, $payment->fresh(), '400000', 'Late check-in goodwill');
        $this->assertSame(PaymentStatus::PartiallyRefunded, $payment->fresh()->status);
        $this->assertSame('600000.00', $reservation->fresh()->paidMoney()->toDecimal());

        try {
            $refunds->refund($admin, $payment->fresh(), '700000', 'Too much');
            $this->fail('Over-refund must be rejected.');
        } catch (PaymentException) {
        }

        $refunds->refund($admin, $payment->fresh(), '600000', 'Cancelled stay');
        $this->assertSame(PaymentStatus::Refunded, $payment->fresh()->status);
        $this->assertSame(2, AuditLog::query()->where('action', 'payment.refunded')->count());
    }

    public function test_cannot_refund_uncaptured_payment_or_from_other_branch(): void
    {
        $branch = $this->branch();
        $reservation = $this->book($this->accommodationType($branch), $this->stay(10, 1));
        $payment = $reservation->payments()->sole();

        try {
            app(RefundService::class)->refund(User::factory()->branchAdmin()->create(), $payment, '1000', 'x');
            $this->fail('Cross-branch refund must be rejected.');
        } catch (AuthorizationException) {
        }

        $this->expectException(PaymentException::class);
        app(RefundService::class)->refund(User::factory()->branchAdmin($branch)->create(), $payment, '1000', 'x');
    }
}
