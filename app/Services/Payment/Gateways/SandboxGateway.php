<?php

declare(strict_types=1);

namespace App\Services\Payment\Gateways;

use App\Data\PaymentInstruction;
use App\Data\WebhookEvent;
use App\Exceptions\Domain\PaymentException;
use App\Exceptions\Domain\WebhookVerificationFailed;
use App\Models\Payment;
use App\Services\Payment\Contracts\PaymentGateway;
use Illuminate\Http\Request;

/**
 * DEVELOPMENT ADAPTER — simulates an online card/wallet provider.
 *
 * It behaves like a real provider: the customer is redirected to a hosted
 * page (/payments/sandbox/{reference}); the outcome is delivered as a signed
 * webhook (header "Campe-Signature: t=<unix>,v1=<hex hmac-sha256(secret, t.body)>")
 * that goes through the same verification and idempotency path as production
 * providers. It refuses to operate in production.
 */
final class SandboxGateway implements PaymentGateway
{
    public const SIGNATURE_HEADER = 'Campe-Signature';

    /** @param array{secret:?string, tolerance_seconds:int} $config */
    public function __construct(private readonly array $config) {}

    public function key(): string
    {
        return 'sandbox';
    }

    public function isConfigured(): bool
    {
        return ! app()->isProduction() && filled($this->config['secret'] ?? null);
    }

    public function initiate(Payment $payment): PaymentInstruction
    {
        $this->assertUsable();

        return new PaymentInstruction(
            summary: 'You will be redirected to the Campe sandbox payment page (development only — no real money moves).',
            redirectUrl: route('payments.sandbox.show', $payment->reference),
        );
    }

    public function supportsWebhooks(): bool
    {
        return true;
    }

    public function parseWebhook(Request $request): WebhookEvent
    {
        $this->assertUsable();

        $body = $request->getContent();
        $header = (string) $request->header(self::SIGNATURE_HEADER, '');

        if (! preg_match('/^t=(\d+),v1=([a-f0-9]{64})$/', $header, $m)) {
            throw new WebhookVerificationFailed('Missing or malformed signature.');
        }

        [$timestamp, $signature] = [(int) $m[1], $m[2]];

        if (abs(time() - $timestamp) > (int) $this->config['tolerance_seconds']) {
            throw new WebhookVerificationFailed('Signature timestamp outside tolerance.');
        }

        if (! hash_equals(self::computeSignature($body, $timestamp, (string) $this->config['secret']), $signature)) {
            throw new WebhookVerificationFailed('Invalid signature.');
        }

        $data = json_decode($body, true);

        if (! is_array($data) || ! isset($data['id'], $data['type'], $data['data']['reference'])) {
            throw new WebhookVerificationFailed('Malformed payload.');
        }

        return new WebhookEvent(
            eventId: (string) $data['id'],
            type: (string) $data['type'],
            paymentReference: (string) $data['data']['reference'],
            providerReference: isset($data['data']['provider_reference']) ? (string) $data['data']['provider_reference'] : null,
            amount: isset($data['data']['amount']) ? (string) $data['data']['amount'] : null,
            failureReason: isset($data['data']['failure_reason']) ? (string) $data['data']['failure_reason'] : null,
            payload: $data,
        );
    }

    public function refundsThroughProvider(): bool
    {
        return true;
    }

    public static function computeSignature(string $body, int $timestamp, string $secret): string
    {
        return hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }

    /** Header value for a payload — used by the sandbox hosted page and tests. */
    public function signatureHeader(string $body, ?int $timestamp = null): string
    {
        $this->assertUsable();
        $timestamp ??= time();

        return 't='.$timestamp.',v1='.self::computeSignature($body, $timestamp, (string) $this->config['secret']);
    }

    private function assertUsable(): void
    {
        if (app()->isProduction()) {
            throw new PaymentException('The sandbox payment gateway is disabled in production.');
        }

        if (blank($this->config['secret'] ?? null)) {
            throw new PaymentException('Sandbox gateway secret is not configured (CAMPE_SANDBOX_WEBHOOK_SECRET).');
        }
    }
}
