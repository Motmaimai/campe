<?php

declare(strict_types=1);

namespace App\Services\Payment\Contracts;

use App\Data\PaymentInstruction;
use App\Data\WebhookEvent;
use App\Exceptions\Domain\WebhookVerificationFailed;
use App\Models\Payment;
use Illuminate\Http\Request;

/**
 * Contract every payment provider adapter implements. Reservation and order
 * logic never talk to a provider directly — only through PaymentService.
 */
interface PaymentGateway
{
    /** Gateway key as configured in config/campe.php (e.g. "sandbox"). */
    public function key(): string;

    /** Whether required credentials/config are present for this environment. */
    public function isConfigured(): bool;

    /** Prepare the customer-facing next step (redirect or instructions). */
    public function initiate(Payment $payment): PaymentInstruction;

    public function supportsWebhooks(): bool;

    /**
     * Verify the provider's signature and normalize the event.
     *
     * @throws WebhookVerificationFailed
     */
    public function parseWebhook(Request $request): WebhookEvent;

    /** Whether refunds are executed through the provider (vs. recorded after a manual refund). */
    public function refundsThroughProvider(): bool;
}
