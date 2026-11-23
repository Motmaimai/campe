<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Enums\Payment\PaymentStatus;
use App\Exceptions\Domain\DomainException;
use App\Exceptions\Domain\InvalidOrder;
use App\Models\Order;
use App\Models\QrServiceLocation;
use App\Services\Order\QrOrderingService;
use App\Services\Payment\PaymentService;
use App\Support\VietQr;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

final class QrOrderingController
{
    public function menu(string $token, QrOrderingService $qr): View
    {
        $location = $qr->findActive($token);
        abort_unless($location?->branch->status->isPubliclyVisible(), 404);

        if ($reason = $qr->unavailableReason($location)) {
            return view('public.branches.qr-unavailable', ['branch' => $location->branch, 'reason' => $reason]);
        }

        return view('public.branches.menu', ['branch' => $location->branch->load('province'), 'qrLocation' => $location]);
    }

    public function checkout(Request $request, string $token, QrOrderingService $qr): View
    {
        $location = $this->location($token, $qr);
        try {
            if ($request->user()) {
                $qr->requireStay($request->user(), $location);
            } else {
                $qr->requireGuestRoom($location);
            }
        } catch (InvalidOrder $e) {
            abort(403, $e->getMessage());
        }

        return view('public.checkout.order', ['branch' => $location->branch, 'qrLocation' => $location]);
    }

    public function track(string $code, PaymentService $payments): Response
    {
        $order = Order::query()->where('code', $code)->whereNull('user_id')
            ->whereNotNull('guest_checkout_hash')->with(['branch', 'items.modifiers', 'payments'])->firstOrFail();
        $payment = $order->payments->first();
        $instruction = null;
        if ($payment?->status === PaymentStatus::Pending && ! $payment->expires_at?->isPast()
            && $order->payment_method->requiresPrepayment()) {
            try {
                $instruction = $payments->instructionFor($payment);
            } catch (DomainException) {
                // The guest can still follow the order when gateway instructions are unavailable.
            }
        }

        return response()->view('public.checkout.guest-order', [
            'order' => $order, 'payment' => $payment, 'instruction' => $instruction,
            'qrSvg' => $instruction?->qrPayload ? VietQr::svg($instruction->qrPayload) : null,
        ], 200, ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer']);
    }

    public function print(Request $request, int $location, QrOrderingService $qr): View
    {
        $record = QrServiceLocation::query()->forUserScope($request->user())->with(['branch', 'unit'])->findOrFail($location);
        $qr->authorize($request->user(), $record);

        return view('staff.qr-location-print', [
            'location' => $record,
            'url' => $url = route('qr.menu', $record->token),
            'svg' => VietQr::svg($url),
        ]);
    }

    private function location(string $token, QrOrderingService $qr): QrServiceLocation
    {
        try {
            return $qr->resolve($token);
        } catch (InvalidOrder $e) {
            abort(404, $e->getMessage());
        }
    }
}
