<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\Domain\PaymentException;
use App\Exceptions\Domain\WebhookVerificationFailed;
use App\Services\Payment\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** Receives provider callbacks. CSRF-exempt; authenticity comes from the gateway signature. */
final class PaymentWebhookController extends Controller
{
    public function __invoke(Request $request, string $gateway, PaymentService $payments): JsonResponse
    {
        try {
            $event = $payments->handleWebhook($gateway, $request);
        } catch (WebhookVerificationFailed|PaymentException $e) {
            Log::notice('Rejected payment webhook', ['gateway' => $gateway, 'reason' => $e->getMessage()]);

            return response()->json(['error' => 'invalid_request'], 400);
        }

        return response()->json(['received' => true, 'event' => $event->event_id]);
    }
}
