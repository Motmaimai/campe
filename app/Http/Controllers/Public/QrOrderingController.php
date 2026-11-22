<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Exceptions\Domain\InvalidOrder;
use App\Models\QrServiceLocation;
use App\Services\Order\QrOrderingService;
use App\Support\VietQr;
use Illuminate\Http\Request;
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
            $qr->requireStay($request->user(), $location);
        } catch (InvalidOrder $e) {
            abort(403, $e->getMessage());
        }

        return view('public.checkout.order', ['branch' => $location->branch, 'qrLocation' => $location]);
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
