<?php

declare(strict_types=1);

namespace App\Services\Payment\Gateways;

use App\Data\PaymentInstruction;
use App\Data\WebhookEvent;
use App\Exceptions\Domain\WebhookVerificationFailed;
use App\Models\Payment;
use App\Services\Payment\Contracts\PaymentGateway;
use Illuminate\Http\Request;

/** Payment collected in person at the branch; staff record it in the admin. */
final class OfflineGateway implements PaymentGateway
{
    public function key(): string
    {
        return 'offline';
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function initiate(Payment $payment): PaymentInstruction
    {
        return new PaymentInstruction(
            summary: 'Pay '.format_money($payment->amount, $payment->currency).' at the branch (cash, card or QR at the counter).',
            details: ['Payment reference' => $payment->reference],
        );
    }

    public function supportsWebhooks(): bool
    {
        return false;
    }

    public function parseWebhook(Request $request): WebhookEvent
    {
        throw new WebhookVerificationFailed('This gateway does not accept webhooks.');
    }

    public function refundsThroughProvider(): bool
    {
        return false;
    }
}
