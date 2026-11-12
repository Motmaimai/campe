<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Data\PaymentInstruction;
use App\Data\WebhookEvent;
use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentStatus;
use App\Enums\User\Permission;
use App\Events\PaymentSucceeded;
use App\Exceptions\Domain\InvalidStateTransition;
use App\Exceptions\Domain\PaymentException;
use App\Exceptions\Domain\WebhookVerificationFailed;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Owns payment state. The ONLY ways a payment becomes `succeeded`:
 *  1. a verified provider webhook (handleWebhook), or
 *  2. an authorized admin recording an offline payment (recordOfflinePayment).
 */
final class PaymentService
{
    public function __construct(
        private readonly PaymentGatewayManager $gateways,
        private readonly AuditLogger $audit,
    ) {}

    public function createFor(Reservation|Order $payable, PaymentMethod $method, ?CarbonInterface $expiresAt = null): Payment
    {
        $gatewayKey = $this->gateways->gatewayFor($method)->key();

        $payment = new Payment;
        $payment->forceFill([
            'reference' => $this->newReference(),
            'payable_type' => $payable->getMorphClass(),
            'payable_id' => $payable->getKey(),
            'branch_id' => $payable->branch_id,
            'user_id' => $payable->user_id,
            'method' => $method,
            'gateway' => $gatewayKey,
            'status' => PaymentStatus::Pending,
            'amount' => $payable->total,
            'currency' => $payable->currency,
            'expires_at' => $expiresAt,
        ])->save();

        return $payment;
    }

    public function instructionFor(Payment $payment): PaymentInstruction
    {
        return $this->gateways->gateway($payment->gateway)->initiate($payment);
    }

    /**
     * Verify, de-duplicate and apply a provider webhook.
     *
     * @throws WebhookVerificationFailed
     */
    public function handleWebhook(string $gatewayKey, Request $request): PaymentEvent
    {
        $gateway = $this->gateways->gateway($gatewayKey);

        if (! $gateway->supportsWebhooks()) {
            throw new WebhookVerificationFailed('This gateway does not accept webhooks.');
        }

        $event = $gateway->parseWebhook($request);

        try {
            return DB::transaction(function () use ($gatewayKey, $event): PaymentEvent {
                $record = new PaymentEvent;
                $record->forceFill([
                    'gateway' => $gatewayKey,
                    'event_id' => $event->eventId,
                    'type' => $event->type,
                    'payload' => $event->payload,
                ])->save();

                if ($event->type === WebhookEvent::IGNORED) {
                    return $record;
                }

                $payment = Payment::query()
                    ->where('gateway', $gatewayKey)
                    ->where('reference', $event->paymentReference)
                    ->lockForUpdate()
                    ->first();

                if ($payment === null) {
                    Log::warning('Payment webhook for unknown reference', ['gateway' => $gatewayKey, 'event' => $event->eventId]);

                    return $record;
                }

                $this->applyEvent($payment, $event);

                $record->forceFill(['payment_id' => $payment->id, 'processed_at' => now()])->save();

                return $record;
            });
        } catch (UniqueConstraintViolationException) {
            // Duplicate delivery of an event we already stored: acknowledge without reprocessing.
            return PaymentEvent::query()->where('gateway', $gatewayKey)->where('event_id', $event->eventId)->firstOrFail();
        }
    }

    public function markSucceeded(Payment $payment, ?string $providerReference = null, ?User $recordedBy = null): Payment
    {
        return DB::transaction(function () use ($payment, $providerReference, $recordedBy): Payment {
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($payment->status === PaymentStatus::Succeeded) {
                return $payment; // idempotent
            }

            $this->assertTransition($payment, PaymentStatus::Succeeded);

            $payment->forceFill([
                'status' => PaymentStatus::Succeeded,
                'succeeded_at' => now(),
                'provider_reference' => $providerReference ?? $payment->provider_reference,
                'recorded_by' => $recordedBy?->id,
            ])->save();

            PaymentSucceeded::dispatch($payment);

            return $payment;
        });
    }

    public function markFailed(Payment $payment, string $reason): Payment
    {
        return DB::transaction(function () use ($payment, $reason): Payment {
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($payment->status === PaymentStatus::Failed) {
                return $payment;
            }

            $this->assertTransition($payment, PaymentStatus::Failed);

            $payment->forceFill([
                'status' => PaymentStatus::Failed,
                'failed_at' => now(),
                'failure_reason' => mb_substr($reason, 0, 255),
            ])->save();

            return $payment;
        });
    }

    /** Cancel/expire every still-pending payment of a payable (it was cancelled or its hold expired). */
    public function closePendingFor(Reservation|Order $payable, PaymentStatus $as = PaymentStatus::Cancelled): void
    {
        $payable->payments()->where('status', PaymentStatus::Pending)->get()
            ->each(fn (Payment $p) => $p->forceFill(['status' => $as])->save());
    }

    /** Staff confirm that cash/QR at the counter, a bank transfer or a VietQR transfer was received. */
    public function recordOfflinePayment(User $actor, Payment $payment): Payment
    {
        if (! $actor->hasPermission(Permission::PaymentsRecordOffline) || ! $actor->canAccessBranch($payment->branch_id)) {
            throw new AuthorizationException('You may not record payments for this branch.');
        }

        if (! $payment->method->canBeRecordedByStaff()) {
            throw new PaymentException('Online payments are confirmed by the payment provider, not manually.');
        }

        $payment = $this->markSucceeded($payment, null, $actor);

        $this->audit->log('payment.recorded_offline', $payment, [
            'amount' => $payment->amount,
            'method' => $payment->method->value,
        ], $actor);

        return $payment;
    }

    private function applyEvent(Payment $payment, WebhookEvent $event): void
    {
        match ($event->type) {
            WebhookEvent::SUCCEEDED => $this->applySuccess($payment, $event),
            WebhookEvent::FAILED => $payment->status === PaymentStatus::Pending
                ? $this->markFailed($payment, $event->failureReason ?? 'Declined by provider')
                : null,
            default => Log::info('Ignoring unsupported payment event type', ['type' => $event->type]),
        };
    }

    private function applySuccess(Payment $payment, WebhookEvent $event): void
    {
        if ($event->amount === null || ! Money::of($event->amount, $payment->currency)->equals($payment->amountMoney())) {
            $this->audit->log('payment.amount_mismatch', $payment, [
                'expected' => $payment->amount,
                'received' => $event->amount,
            ]);

            // Never fulfil on a mismatched amount; the event stays recorded for reconciliation.
            return;
        }

        if ($payment->status === PaymentStatus::Succeeded && $payment->provider_reference !== null && $event->providerReference !== $payment->provider_reference) {
            // A second, distinct transfer for an already-paid reference (customer paid twice).
            $this->audit->log('payment.duplicate_capture_requires_review', $payment, [
                'provider_reference' => $event->providerReference,
                'amount' => $event->amount,
            ]);

            return;
        }

        if (! $payment->status->canTransitionTo(PaymentStatus::Succeeded) && $payment->status !== PaymentStatus::Succeeded) {
            // Money captured for an attempt we already closed (e.g. expired). Needs a human.
            $this->audit->log('payment.late_capture_requires_review', $payment, ['status' => $payment->status->value]);

            return;
        }

        $this->markSucceeded($payment, $event->providerReference);
    }

    private function assertTransition(Payment $payment, PaymentStatus $to): void
    {
        if (! $payment->status->canTransitionTo($to)) {
            throw InvalidStateTransition::between('payment', $payment->status, $to);
        }
    }

    private function newReference(): string
    {
        do {
            $reference = 'CPAY'.strtoupper(Str::random(10));
        } while (Payment::query()->where('reference', $reference)->exists());

        return $reference;
    }
}
