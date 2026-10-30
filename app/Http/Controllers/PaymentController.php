<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\Payment\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Reservation;
use App\Services\Payment\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Sends the payer to the next step for one of their pending payments. */
final class PaymentController extends Controller
{
    public function pay(Request $request, string $payment, PaymentService $payments): RedirectResponse
    {
        $payment = Payment::query()->where('reference', $payment)->where('user_id', $request->user()->id)->firstOrFail();

        if ($payment->status !== PaymentStatus::Pending) {
            return redirect($this->payableUrl($payment))->with('status', 'This payment is '.strtolower($payment->status->getLabel()).'.');
        }

        $instruction = $payments->instructionFor($payment);

        return $instruction->requiresRedirect()
            ? redirect()->away($instruction->redirectUrl)
            : redirect($this->payableUrl($payment));
    }

    public static function payableUrlFor(Payment $payment): string
    {
        return match (true) {
            $payment->payable instanceof Reservation => route('reservations.show', $payment->payable),
            $payment->payable instanceof Order => route('orders.show', $payment->payable),
            default => route('account'),
        };
    }

    private function payableUrl(Payment $payment): string
    {
        return self::payableUrlFor($payment);
    }
}
