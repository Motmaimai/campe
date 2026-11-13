<?php

declare(strict_types=1);

namespace App\Services\Payment\Gateways;

use App\Data\PaymentInstruction;
use App\Data\WebhookEvent;
use App\Exceptions\Domain\PaymentException;
use App\Exceptions\Domain\WebhookVerificationFailed;
use App\Models\Payment;
use App\Services\Payment\Contracts\PaymentGateway;
use App\Services\Payment\PaymentSettingsService;
use App\Support\VietQr;
use Illuminate\Http\Request;

/**
 * VietQR bank transfer. The customer scans a NAPAS VietQR code (account,
 * exact amount and the payment reference as transfer content are pre-filled
 * in their banking app).
 *
 * Confirmation:
 *  - automatic when a SePay bank-statement webhook is configured: SePay POSTs
 *    every credited transaction with "Authorization: Apikey <token>"; we match
 *    the payment reference in the transfer content and check the amount;
 *  - otherwise staff reconcile the statement and record the payment.
 */
final class VietQrGateway implements PaymentGateway
{
    public const REFERENCE_PATTERN = '/CPAY[A-Z0-9]{10}/i';

    /** @param array{bank_bin:?string, account_number:?string, account_name:?string, sepay_webhook_token:?string} $config */
    public function __construct(
        private readonly array $config,
        private readonly PaymentSettingsService $settings,
    ) {}

    /** Receiving account for a branch: its own account when it has one, else the default. @return array<string, mixed> */
    public function accountFor(?int $branchId): array
    {
        return array_replace($this->config, $this->settings->branchOverrides($this->key(), $branchId));
    }

    /** Transfer content: optional admin prefix + the payment reference (≤ 25 chars, ASCII). */
    public static function transferContent(string $reference, ?string $prefix): string
    {
        $prefix = strtoupper(trim((string) $prefix));

        return $prefix === '' ? $reference : $prefix.' '.$reference;
    }

    public function key(): string
    {
        return 'vietqr';
    }

    public function isConfigured(): bool
    {
        return preg_match('/^\d{6}$/', (string) ($this->config['bank_bin'] ?? '')) === 1
            && preg_match('/^[A-Za-z0-9]{1,19}$/', (string) ($this->config['account_number'] ?? '')) === 1
            && filled($this->config['account_name'] ?? null);
    }

    public function initiate(Payment $payment): PaymentInstruction
    {
        if (! $this->isConfigured()) {
            throw new PaymentException('VietQR payments are not configured.');
        }

        $money = $payment->amountMoney();

        if ($money->currency !== 'VND' || $money->minor % 100 !== 0 || $money->minor <= 0) {
            throw new PaymentException('VietQR only supports whole Vietnamese đồng amounts.');
        }

        $account = $this->accountFor($payment->branch_id);
        $bin = (string) $account['bank_bin'];
        $accountNumber = (string) $account['account_number'];
        $content = self::transferContent($payment->reference, $account['transfer_prefix'] ?? null);

        return new PaymentInstruction(
            summary: $this->supportsWebhooks()
                ? 'Scan the QR code with your banking app. Keep the transfer content unchanged; your payment is confirmed automatically within a minute.'
                : 'Scan the QR code with your banking app. Keep the transfer content unchanged; we confirm once the transfer is reconciled.',
            details: [
                'Bank' => VietQr::bankName($bin) ?? $bin,
                'Account name' => mb_strtoupper((string) $account['account_name']),
                'Account number' => $accountNumber,
                'Amount' => $money->format(),
                'Transfer content' => $content,
            ],
            qrPayload: VietQr::payload($bin, $accountNumber, intdiv($money->minor, 100), $content),
            confirmsAutomatically: $this->supportsWebhooks(),
        );
    }

    /** True when a SePay webhook token is configured (automatic confirmation). */
    public function supportsWebhooks(): bool
    {
        return filled($this->config['sepay_webhook_token'] ?? null);
    }

    public function parseWebhook(Request $request): WebhookEvent
    {
        $token = (string) ($this->config['sepay_webhook_token'] ?? '');
        $header = (string) $request->header('Authorization', '');

        if ($token === '' || ! preg_match('/^Apikey\s+(\S+)$/i', $header, $m) || ! hash_equals($token, $m[1])) {
            throw new WebhookVerificationFailed('Invalid SePay API key.');
        }

        $data = json_decode($request->getContent(), true);

        if (! is_array($data) || ! isset($data['id'], $data['transferType'], $data['transferAmount']) || ! is_numeric($data['id'])) {
            throw new WebhookVerificationFailed('Malformed payload.');
        }

        $eventId = 'sepay:'.$data['id'];
        $content = trim(((string) ($data['content'] ?? '')).' '.((string) ($data['code'] ?? '')).' '.((string) ($data['description'] ?? '')));

        if ($data['transferType'] !== 'in' || ! preg_match(self::REFERENCE_PATTERN, $content, $match)) {
            return new WebhookEvent($eventId, WebhookEvent::IGNORED, '', null, null, null, $data);
        }

        if (! is_numeric($data['transferAmount']) || (int) $data['transferAmount'] != $data['transferAmount']) {
            throw new WebhookVerificationFailed('Malformed amount.');
        }

        return new WebhookEvent(
            eventId: $eventId,
            type: WebhookEvent::SUCCEEDED,
            paymentReference: strtoupper($match[0]),
            providerReference: isset($data['referenceCode']) && $data['referenceCode'] !== '' ? 'sepay:'.$data['referenceCode'] : $eventId,
            amount: (string) (int) $data['transferAmount'],
            failureReason: null,
            payload: $data,
        );
    }

    public function refundsThroughProvider(): bool
    {
        return false;
    }
}
