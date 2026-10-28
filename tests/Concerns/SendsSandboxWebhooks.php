<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Models\Payment;
use App\Services\Payment\Gateways\SandboxGateway;
use App\Services\Payment\PaymentGatewayManager;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

trait SendsSandboxWebhooks
{
    /** @param array<string, mixed> $overrides */
    protected function sandboxWebhook(Payment $payment, string $type = 'payment.succeeded', array $overrides = [], ?string $eventId = null, ?string $signature = null): TestResponse
    {
        $body = json_encode([
            'id' => $eventId ?? 'evt_'.Str::random(12),
            'type' => $type,
            'data' => array_merge([
                'reference' => $payment->reference,
                'provider_reference' => 'sbx_'.Str::random(10),
                'amount' => $payment->amount,
                'currency' => $payment->currency,
            ], $overrides),
        ], JSON_THROW_ON_ERROR);

        /** @var SandboxGateway $gateway */
        $gateway = app(PaymentGatewayManager::class)->gateway('sandbox');

        return $this->call('POST', route('payments.webhook', 'sandbox'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_'.strtoupper(str_replace('-', '_', SandboxGateway::SIGNATURE_HEADER)) => $signature ?? $gateway->signatureHeader($body),
        ], $body);
    }
}
