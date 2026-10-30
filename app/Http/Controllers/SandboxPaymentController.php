<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\WebhookEvent;
use App\Enums\Payment\PaymentStatus;
use App\Models\Payment;
use App\Services\Payment\Gateways\SandboxGateway;
use App\Services\Payment\PaymentGatewayManager;
use App\Services\Payment\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * DEVELOPMENT ONLY — the "hosted payment page" of the sandbox gateway.
 * Approving/declining builds a provider-style signed webhook and feeds it to the
 * normal webhook pipeline, so verification and idempotency are exercised exactly
 * as in production. Unavailable when APP_ENV=production.
 */
final class SandboxPaymentController extends Controller
{
    public function show(Request $request, string $reference): View
    {
        return view('payments.sandbox', ['payment' => $this->payment($request, $reference)]);
    }

    public function complete(Request $request, string $reference, PaymentGatewayManager $gateways, PaymentService $payments): RedirectResponse
    {
        $payment = $this->payment($request, $reference);
        $outcome = $request->validate(['outcome' => ['required', 'in:approve,decline']])['outcome'];

        /** @var SandboxGateway $gateway */
        $gateway = $gateways->gateway('sandbox');

        $body = json_encode([
            'id' => 'evt_'.Str::lower(Str::random(16)),
            'type' => $outcome === 'approve' ? WebhookEvent::SUCCEEDED : WebhookEvent::FAILED,
            'data' => [
                'reference' => $payment->reference,
                'provider_reference' => 'sbx_'.Str::lower(Str::random(12)),
                'amount' => $payment->amount,
                'currency' => $payment->currency,
                'failure_reason' => $outcome === 'decline' ? 'Declined in sandbox' : null,
            ],
        ], JSON_THROW_ON_ERROR);

        $webhook = Request::create(route('payments.webhook', 'sandbox'), 'POST', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_CAMPE_SIGNATURE' => $gateway->signatureHeader($body),
        ], content: $body);

        $payments->handleWebhook('sandbox', $webhook);

        return redirect(PaymentController::payableUrlFor($payment->fresh()))
            ->with('status', $outcome === 'approve' ? 'Payment received — thank you!' : 'The payment was declined. You can try again.');
    }

    private function payment(Request $request, string $reference): Payment
    {
        abort_if(app()->isProduction(), 404);

        return Payment::query()
            ->where('reference', $reference)
            ->where('gateway', 'sandbox')
            ->where('user_id', $request->user()->id)
            ->where('status', PaymentStatus::Pending)
            ->firstOrFail();
    }
}
