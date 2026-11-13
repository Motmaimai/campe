<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Enums\Notification\ActivityEvent;
use App\Enums\Payment\PaymentStatus;
use App\Enums\Payment\RefundStatus;
use App\Enums\User\Permission;
use App\Events\ActivityOccurred;
use App\Exceptions\Domain\PaymentException;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Records refunds against captured payments. For offline/bank-transfer
 * payments the money is returned outside the system and this records it;
 * for provider gateways the provider call would be made here.
 */
final class RefundService
{
    public function __construct(
        private readonly PaymentGatewayManager $gateways,
        private readonly AuditLogger $audit,
    ) {}

    public function refund(User $actor, Payment $payment, string $amount, string $reason): Refund
    {
        if (! $actor->hasPermission(Permission::RefundsCreate) || ! $actor->canAccessBranch($payment->branch_id)) {
            throw new AuthorizationException('You may not refund payments for this branch.');
        }

        return DB::transaction(function () use ($actor, $payment, $amount, $reason): Refund {
            $payment = Payment::query()->with('refunds')->lockForUpdate()->findOrFail($payment->id);
            $requested = Money::of($amount, $payment->currency);

            if (! in_array($payment->status, [PaymentStatus::Succeeded, PaymentStatus::PartiallyRefunded], true)) {
                throw new PaymentException('Only captured payments can be refunded.');
            }

            if ($requested->isZero() || $requested->isNegative()) {
                throw new PaymentException('Refund amount must be positive.');
            }

            $remaining = $payment->netCapturedMoney();

            if ($requested->greaterThan($remaining)) {
                throw new PaymentException('Refund exceeds the refundable amount of '.$remaining->format().'.');
            }

            // Provider adapters with refund APIs would be called here before recording success.
            $this->gateways->gateway($payment->gateway);

            $refund = new Refund;
            $refund->forceFill([
                'payment_id' => $payment->id,
                'amount' => $requested->toDecimal(),
                'status' => RefundStatus::Succeeded,
                'reason' => mb_substr($reason, 0, 255),
                'created_by' => $actor->id,
                'processed_at' => now(),
            ])->save();

            $payment->forceFill([
                'status' => $requested->equals($remaining) ? PaymentStatus::Refunded : PaymentStatus::PartiallyRefunded,
            ])->save();

            $this->audit->log('payment.refunded', $payment, [
                'refund_id' => $refund->id,
                'amount' => $refund->amount,
                'reason' => $refund->reason,
            ], $actor);

            ActivityOccurred::dispatch(ActivityEvent::PaymentRefunded, $payment, ['amount' => $refund->amount, 'dedupe' => 'refund-'.$refund->id]);

            return $refund;
        });
    }
}
