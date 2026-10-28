<?php

declare(strict_types=1);

namespace App\Services\Payment\Gateways;

use App\Data\PaymentInstruction;
use App\Data\WebhookEvent;
use App\Exceptions\Domain\WebhookVerificationFailed;
use App\Models\Payment;
use App\Services\Payment\Contracts\PaymentGateway;
use Illuminate\Http\Request;

/**
 * Manual bank transfer. The customer transfers with the payment reference as
 * the transfer content; a Branch/Super Admin reconciles the bank statement and
 * records the payment. (A bank-statement webhook provider can replace this later.)
 */
final class BankTransferGateway implements PaymentGateway
{
    /** @param array{bank_name:?string, account_name:?string, account_number:?string} $config */
    public function __construct(private readonly array $config) {}

    public function key(): string
    {
        return 'bank_transfer';
    }

    public function isConfigured(): bool
    {
        return filled($this->config['bank_name'] ?? null)
            && filled($this->config['account_name'] ?? null)
            && filled($this->config['account_number'] ?? null);
    }

    public function initiate(Payment $payment): PaymentInstruction
    {
        return new PaymentInstruction(
            summary: 'Transfer the exact amount with the reference below as the transfer content. We confirm once the transfer is reconciled.',
            details: [
                'Bank' => (string) $this->config['bank_name'],
                'Account name' => (string) $this->config['account_name'],
                'Account number' => (string) $this->config['account_number'],
                'Amount' => format_money($payment->amount, $payment->currency),
                'Transfer content' => $payment->reference,
            ],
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
