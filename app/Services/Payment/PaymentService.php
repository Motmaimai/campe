<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Data\PaymentInstruction;
use App\Data\WebhookEvent;
use App\Enums\Notification\ActivityEvent;
use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentPurpose;
use App\Enums\Payment\PaymentStatus;
use App\Enums\Payment\SepayEventResult;
use App\Enums\Reservation\ReservationStatus;
use App\Enums\User\Permission;
use App\Events\ActivityOccurred;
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
use App\Services\Stay\FolioService;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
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
        private readonly FolioService $folios,
    ) {}

    public function reportCustomerTransfer(User $customer, Payment $payment, UploadedFile $proof): void
    {
        if (! $customer->canAccessCustomerArea() || $payment->user_id !== $customer->id) {
            throw new AuthorizationException('Bạn không có quyền gửi biên lai cho giao dịch này.');
        }

        if (! $proof->isValid() || ! in_array($proof->getMimeType(), ['image/jpeg', 'image/png', 'image/webp'], true) || $proof->getSize() > 8 * 1024 * 1024) {
            throw new PaymentException('Ảnh giao dịch phải là JPG/PNG/WebP, tối đa 8 MB.');
        }

        $path = null;
        try {
            DB::transaction(function () use ($customer, $payment, $proof, &$path): void {
                $payment = Payment::query()->where('user_id', $customer->id)->lockForUpdate()->findOrFail($payment->id);
                if (! $payment->acceptsCustomerTransferProof()) {
                    throw new PaymentException('Giao dịch này đã được xử lý hoặc đã hết thời hạn gửi biên lai.');
                }

                if ($payment->customer_transfer_reported_at !== null) {
                    return;
                }

                $stored = $proof->store("payments/{$payment->reference}/customer", 'local');
                if ($stored === false) {
                    throw new PaymentException('Không thể lưu ảnh biên lai. Vui lòng thử lại.');
                }
                $path = $stored;
                $payment->forceFill(['customer_proof_path' => $path, 'customer_transfer_reported_at' => now()])->save();
                $this->audit->log('payment.customer_transfer_reported', $payment, [], $customer);
            });
        } catch (\Throwable $e) {
            if ($path !== null) {
                Storage::disk('local')->delete($path);
            }

            throw $e;
        }
    }

    public function createFor(
        Reservation|Order $payable,
        PaymentMethod $method,
        ?CarbonInterface $expiresAt = null,
        ?Money $amount = null,
        PaymentPurpose $purpose = PaymentPurpose::Initial,
    ): Payment {
        $gatewayKey = $purpose === PaymentPurpose::Desk || $method === PaymentMethod::Cash ? 'offline' : $this->gateways->gatewayFor($method)->key();

        $payment = new Payment;
        $payment->forceFill([
            'reference' => $this->newReference(),
            'payable_type' => $payable->getMorphClass(),
            'payable_id' => $payable->getKey(),
            'branch_id' => $payable->branch_id,
            'user_id' => $payable->user_id,
            'method' => $method,
            'purpose' => $purpose,
            'gateway' => $gatewayKey,
            'status' => PaymentStatus::Pending,
            'amount' => $amount?->toDecimal() ?? $payable->total,
            'currency' => $payable->currency,
            'expires_at' => $expiresAt,
        ])->save();

        return $payment;
    }

    /**
     * Pay what is still owed on a stay (room + drinks charged to it), or part
     * of it. The amount comes from the server-side folio; a customer may only
     * choose a smaller amount (partial payment), never a different total.
     */
    public function createBalancePayment(User $customer, Reservation $reservation, PaymentMethod $method, ?Money $amount = null): Payment
    {
        if ($reservation->user_id !== $customer->id) {
            throw new AuthorizationException('You may not pay for this reservation.');
        }

        if (! $method->requiresPrepayment() || ! $this->gateways->isAvailable($method)) {
            throw new PaymentException('Phương thức thanh toán này hiện không khả dụng.');
        }

        return DB::transaction(function () use ($reservation, $method, $amount): Payment {
            $reservation = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);

            if (! in_array($reservation->status, [ReservationStatus::Confirmed, ReservationStatus::CheckedIn, ReservationStatus::CheckedOut], true)) {
                throw new PaymentException('Đặt chỗ này hiện không cần thanh toán thêm.');
            }

            $balance = $this->folios->for($reservation)->balance;
            $amount ??= $balance;

            if ($balance->isZero()) {
                throw new PaymentException('Bạn đã thanh toán đủ.');
            }

            $minimum = Money::of('10000', $balance->currency);
            if ($amount->greaterThan($balance) || ($amount->minor < $minimum->minor && ! $amount->equals($balance)) || $amount->minor % 100 !== 0) {
                throw new PaymentException('Số tiền thanh toán phải từ '.$minimum->format().' đến '.$balance->format().'.');
            }

            return $this->openBalancePayment($reservation, $method, $amount);
        });
    }

    /**
     * The open payment for an amount still owed: reuses a pending attempt for
     * the same method and amount (so a QR already shown stays valid), otherwise
     * replaces it. Callers authorize and validate the amount.
     */
    public function openBalancePayment(Reservation|Order $payable, PaymentMethod $method, Money $amount): Payment
    {
        $pending = $payable->payments()->where('method', $method)->where('status', PaymentStatus::Pending)->get();

        foreach ($pending as $existing) {
            if ($existing->amountMoney()->equals($amount)) {
                return $existing;
            }

            if ($existing->purpose === PaymentPurpose::Balance) {
                $existing->forceFill(['status' => PaymentStatus::Cancelled])->save();
            }
        }

        return $this->createFor($payable, $method, null, $amount, PaymentPurpose::Balance);
    }

    /**
     * Desk: a VietQR code for what the stay still owes, shown to the guest on
     * the staff screen. Opening it never marks anything paid — SePay or a
     * manager (recordOfflinePayment, audited) confirms the transfer.
     */
    public function openDeskBalanceQr(User $staff, Reservation $reservation): Payment
    {
        if (! $staff->hasPermission(Permission::ReservationsCheckIn) || ! $staff->canAccessBranch($reservation->branch_id)) {
            throw new AuthorizationException('Bạn không có quyền thu tiền cho đặt chỗ này.');
        }

        if (! $this->gateways->isAvailable(PaymentMethod::VietQr)) {
            throw new PaymentException('VietQR chưa được bật trong cấu hình thanh toán.');
        }

        return DB::transaction(function () use ($reservation): Payment {
            $reservation = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);

            if (! in_array($reservation->status, [ReservationStatus::Confirmed, ReservationStatus::CheckedIn, ReservationStatus::CheckedOut], true)) {
                throw new PaymentException('Đặt chỗ này hiện không cần thu thêm.');
            }

            $balance = $this->folios->for($reservation)->balance;
            if ($balance->isZero() || $balance->isNegative()) {
                throw new PaymentException('Khách đã thanh toán đủ.');
            }

            return $this->openBalancePayment($reservation, PaymentMethod::VietQr, $balance);
        });
    }

    /**
     * Desk staff collect what a stay owes (payments.collect_desk):
     * - cash: optional amount tendered (change = tendered − amount);
     * - transfer: a screenshot of the transaction is required. If a VietQR
     *   code for the same amount is pending, that exact payment is confirmed
     *   (so a later SePay webhook finds it already paid — no double revenue).
     * Never more than the folio balance; audited with the proof's SHA-256.
     */
    public function collectAtDesk(
        User $staff,
        Reservation $reservation,
        Money $amount,
        PaymentMethod $method,
        ?UploadedFile $proof = null,
        ?Money $tendered = null,
        ?string $note = null,
    ): Payment {
        if (! $staff->hasPermission(Permission::PaymentsCollectDesk) || ! $staff->canAccessBranch($reservation->branch_id)) {
            throw new AuthorizationException('Bạn không có quyền thu tiền cho đặt chỗ này.');
        }

        if (! in_array($method, [PaymentMethod::Cash, PaymentMethod::BankTransfer], true)) {
            throw new PaymentException('Chỉ thu tiền mặt hoặc xác nhận chuyển khoản tại quầy.');
        }

        if ($method === PaymentMethod::BankTransfer && $proof === null) {
            throw new PaymentException('Vui lòng tải lên ảnh chụp giao dịch chuyển khoản.');
        }

        if ($proof !== null && (! in_array($proof->getMimeType(), ['image/jpeg', 'image/png', 'image/webp'], true) || $proof->getSize() > 8 * 1024 * 1024)) {
            throw new PaymentException('Ảnh giao dịch phải là JPG/PNG/WebP, tối đa 8 MB.');
        }

        if ($tendered !== null && $tendered->minor < $amount->minor) {
            throw new PaymentException('Số tiền khách đưa chưa đủ.');
        }

        return DB::transaction(function () use ($staff, $reservation, $amount, $method, $proof, $tendered, $note): Payment {
            $reservation = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);

            if (! in_array($reservation->status, [ReservationStatus::Confirmed, ReservationStatus::CheckedIn, ReservationStatus::CheckedOut], true)) {
                throw new PaymentException('Đặt chỗ này hiện không cần thu thêm.');
            }

            $balance = $this->folios->for($reservation)->balance;
            if ($amount->minor <= 0 || $amount->greaterThan($balance)) {
                throw new PaymentException('Số tiền thu phải lớn hơn 0 và không vượt quá số còn phải thu ('.$balance->format().').');
            }

            $pendingQr = $method === PaymentMethod::BankTransfer
                ? $reservation->payments()->where('method', PaymentMethod::VietQr)->where('status', PaymentStatus::Pending)->lockForUpdate()->get()
                    ->first(fn (Payment $p) => $p->amountMoney()->equals($amount))
                : null;

            $payment = $pendingQr ?? $this->createFor($reservation, $method, null, $amount, PaymentPurpose::Desk);

            $proofHash = null;
            if ($proof !== null) {
                $proofHash = hash_file('sha256', $proof->getRealPath());
                $payment->forceFill(['proof_path' => $proof->store("payments/{$payment->reference}", 'local')])->save();
            }

            if ($tendered !== null && $method === PaymentMethod::Cash) {
                $payment->forceFill(['tendered_amount' => $tendered->toDecimal()])->save();
            }

            $payment = $this->markSucceeded($payment, null, $staff);

            $this->audit->log('payment.collected_at_desk', $payment, [
                'amount' => $payment->amount,
                'method' => $payment->method->value,
                'confirmed_pending_qr' => $pendingQr !== null,
                'tendered' => $tendered?->toDecimal(),
                'proof_sha256' => $proofHash,
                'note' => $note ? mb_substr($note, 0, 255) : null,
            ], $staff);

            return $payment;
        });
    }

    /**
     * Desk staff confirm that a pending transfer (VietQR / bank transfer) of
     * a stay or an order arrived, with the transaction screenshot as
     * evidence (payments.collect_desk). Captures that exact payment once
     * (idempotent with a later webhook) and audits the proof's SHA-256.
     */
    public function hasCustomerTransferProof(Payment $payment): bool
    {
        return $payment->customer_transfer_reported_at !== null
            && $payment->customer_proof_path !== null
            && Storage::disk('local')->exists($payment->customer_proof_path);
    }

    public function confirmTransferWithProof(User $staff, Payment $payment, ?UploadedFile $proof, ?string $note = null): Payment
    {
        if (! $staff->hasPermission(Permission::PaymentsCollectDesk) || ! $staff->canAccessBranch($payment->branch_id)) {
            throw new AuthorizationException('Bạn không có quyền xác nhận chuyển khoản tại chi nhánh này.');
        }

        if (! in_array($payment->method, PaymentMethod::transferMethods(), true)) {
            throw new PaymentException('Giao dịch này không phải chuyển khoản.');
        }

        if ($proof !== null && (! in_array($proof->getMimeType(), ['image/jpeg', 'image/png', 'image/webp'], true) || $proof->getSize() > 8 * 1024 * 1024)) {
            throw new PaymentException('Ảnh giao dịch phải là JPG/PNG/WebP, tối đa 8 MB.');
        }

        return DB::transaction(function () use ($staff, $payment, $proof, $note): Payment {
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($payment->status !== PaymentStatus::Pending) {
                throw new PaymentException($payment->status === PaymentStatus::Succeeded ? 'Giao dịch này đã được xác nhận.' : 'Giao dịch này không còn chờ xác nhận.');
            }

            if ($proof === null && ! $this->hasCustomerTransferProof($payment)) {
                throw new PaymentException('Vui lòng tải lên ảnh chụp giao dịch chuyển khoản để xác nhận.');
            }

            $proofHash = hash_file('sha256', $proof?->getRealPath() ?? Storage::disk('local')->path($payment->customer_proof_path));
            if ($proof !== null) {
                $path = $proof->store("payments/{$payment->reference}", 'local');
                if ($path === false) {
                    throw new PaymentException('Không thể lưu ảnh giao dịch. Vui lòng thử lại.');
                }
                $payment->forceFill(['proof_path' => $path])->save();
            }
            $payment = $this->markSucceeded($payment, null, $staff);

            $this->audit->log('payment.transfer_confirmed_with_proof', $payment, [
                'amount' => $payment->amount,
                'method' => $payment->method->value,
                'proof_sha256' => $proofHash,
                'proof_source' => $proof === null ? 'customer' : 'staff',
                'note' => $note ? mb_substr($note, 0, 255) : null,
            ], $staff);

            return $payment;
        });
    }

    /** Amount still owed on an order (orders charged to a stay are owed through the stay). */
    public function orderBalance(Order $order): Money
    {
        return $this->orderAmounts($order)['balance'];
    }

    /** @return array{paid: Money, balance: Money} */
    public function orderAmounts(Order $order): array
    {
        $paid = $this->capturedFor($order);
        $balance = $order->totalMoney()->minus($paid);

        return [
            'paid' => $paid,
            'balance' => $balance->isNegative() ? Money::zero($order->currency) : $balance,
        ];
    }

    /**
     * Staff record money received at the desk (cash, card terminal, a transfer
     * they verified) against a stay folio or an order.
     */
    public function recordDeskPayment(User $actor, Reservation|Order $payable, Money $amount, PaymentMethod $method, ?string $note = null): Payment
    {
        if (! $actor->hasPermission(Permission::PaymentsRecordOffline) || ! $actor->canAccessBranch($payable->branch_id)) {
            throw new AuthorizationException('You may not record payments for this branch.');
        }

        if (! $method->canBeRecordedByStaff()) {
            throw new PaymentException('Phương thức này không thể ghi nhận thủ công.');
        }

        return DB::transaction(function () use ($actor, $payable, $amount, $method, $note): Payment {
            $payable = $payable::query()->lockForUpdate()->findOrFail($payable->getKey());
            $balance = $payable instanceof Reservation
                ? $this->folios->for($payable)->balance
                : $payable->totalMoney()->minus($this->capturedFor($payable));

            if ($amount->minor <= 0 || $amount->greaterThan($balance)) {
                throw new PaymentException('Số tiền ghi nhận phải lớn hơn 0 và không vượt quá số còn thiếu ('.$balance->format().').');
            }

            $payment = $this->createFor($payable, $method, null, $amount, PaymentPurpose::Desk);
            $payment = $this->markSucceeded($payment, null, $actor);

            $this->audit->log('payment.recorded_at_desk', $payment, [
                'amount' => $payment->amount,
                'method' => $method->value,
                'note' => $note ? mb_substr($note, 0, 255) : null,
            ], $actor);

            return $payment;
        });
    }

    private function capturedFor(Reservation|Order $payable): Money
    {
        $paid = Money::zero($payable->currency);
        foreach ($payable->payments()->whereIn('status', PaymentStatus::capturedCases())->with('refunds')->get() as $p) {
            $paid = $paid->plus($p->netCapturedMoney());
        }

        return $paid;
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
                $isSepay = $gatewayKey === 'vietqr' && str_starts_with($event->eventId, 'sepay:');
                $record = new PaymentEvent;
                $record->forceFill([
                    'gateway' => $gatewayKey,
                    'event_id' => $event->eventId,
                    'type' => $event->type,
                    'payload' => $event->payload,
                    'sepay_amount' => $isSepay ? SepayReconciliationService::incomingAmount($event->payload) : null,
                    'sepay_result' => $isSepay
                        ? ($event->type === WebhookEvent::IGNORED ? SepayEventResult::Ignored : SepayEventResult::Unmatched)
                        : null,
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

                $result = $this->applyEvent($payment, $event);

                $record->forceFill([
                    'payment_id' => $payment->id,
                    'processed_at' => now(),
                    'sepay_result' => $isSepay ? ($result ?? SepayEventResult::Review) : null,
                ])->save();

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
            $this->announceSuccess($payment);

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

            ActivityOccurred::dispatch(ActivityEvent::PaymentFailed, $payment);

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

    /** Tell the payer (and staff) — "partial" while a stay folio or order still has a balance. */
    private function announceSuccess(Payment $payment): void
    {
        $payable = $payment->payable;
        $remaining = match (true) {
            $payable instanceof Reservation => $this->folios->for($payable->fresh())->balance,
            $payable instanceof Order => $payable->totalMoney()->minus($this->capturedFor($payable)),
            default => null,
        };

        $partial = $remaining !== null && ! $remaining->isZero() && ! $remaining->isNegative();

        if ($payable instanceof Reservation && ! $partial) {
            // Settled: older open attempts must not be paid again.
            $payable->payments()->where('status', PaymentStatus::Pending)->whereKeyNot($payment->id)
                ->update(['status' => PaymentStatus::Cancelled->value]);
        }

        ActivityOccurred::dispatch($partial ? ActivityEvent::PaymentPartial : ActivityEvent::PaymentSucceeded, $payment, [
            'remaining' => $remaining?->toDecimal(),
        ]);
    }

    private function applyEvent(Payment $payment, WebhookEvent $event): ?SepayEventResult
    {
        if ($event->type === WebhookEvent::SUCCEEDED) {
            return $this->applySuccess($payment, $event);
        }

        match ($event->type) {
            WebhookEvent::FAILED => $payment->status === PaymentStatus::Pending
                ? $this->markFailed($payment, $event->failureReason ?? 'Declined by provider')
                : null,
            default => Log::info('Ignoring unsupported payment event type', ['type' => $event->type]),
        };

        return null;
    }

    private function applySuccess(Payment $payment, WebhookEvent $event): SepayEventResult
    {
        if ($event->amount === null || ! Money::of($event->amount, $payment->currency)->equals($payment->amountMoney())) {
            $this->audit->log('payment.amount_mismatch', $payment, [
                'expected' => $payment->amount,
                'received' => $event->amount,
            ]);

            // Never fulfil on a mismatched amount; the event stays recorded for reconciliation.
            return SepayEventResult::AmountMismatch;
        }

        if ($payment->status === PaymentStatus::Succeeded && $payment->provider_reference !== null && $event->providerReference !== $payment->provider_reference) {
            // A second, distinct transfer for an already-paid reference (customer paid twice).
            $this->audit->log('payment.duplicate_capture_requires_review', $payment, [
                'provider_reference' => $event->providerReference,
                'amount' => $event->amount,
            ]);

            return SepayEventResult::Duplicate;
        }

        if (! $payment->status->canTransitionTo(PaymentStatus::Succeeded) && $payment->status !== PaymentStatus::Succeeded) {
            // Money captured for an attempt we already closed (e.g. expired). Needs a human.
            $this->audit->log('payment.late_capture_requires_review', $payment, ['status' => $payment->status->value]);

            return SepayEventResult::Late;
        }

        $alreadyRecordedManually = $payment->status === PaymentStatus::Succeeded && $payment->provider_reference === null;
        $this->markSucceeded($payment, $event->providerReference);

        return $alreadyRecordedManually ? SepayEventResult::Review : SepayEventResult::Matched;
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
