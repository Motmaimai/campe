<?php

declare(strict_types=1);

namespace App\Http\Controllers\Staff;

use App\Enums\User\Permission;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Transfer screenshot / receipt photo of a desk payment: private disk, branch staff only. */
final class PaymentProofController extends Controller
{
    public function __invoke(Request $request, string $reference): StreamedResponse
    {
        $payment = Payment::query()->where('reference', $reference)->firstOrFail();
        $user = $request->user();
        $permission = $payment->payable instanceof Order ? Permission::OrdersView : Permission::ReservationsView;

        abort_unless($user->hasPermission($permission) && $user->canAccessBranch($payment->branch_id), 404);
        $path = $request->query('source') === 'customer' ? $payment->customer_proof_path : $payment->proof_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
