<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Reservation;
use App\Services\Invoice\InvoicePdf;
use App\Services\Invoice\InvoiceService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Current invoice of a stay or an order as PDF, for its customer or for staff
 * of that branch. ?download=1 saves the file; otherwise it opens in the browser.
 */
final class InvoiceController extends Controller
{
    public function __invoke(Request $request, string $kind, string $code, InvoiceService $invoices, InvoicePdf $pdf): Response
    {
        $payable = match ($kind) {
            'stay' => Reservation::query()->where('code', $code)->firstOrFail(),
            'order' => Order::query()->where('code', $code)->firstOrFail(),
            default => abort(404),
        };

        // Someone without access gets the same 404 as a wrong code (no enumeration).
        abort_unless($invoices->canView($request->user(), $payable), 404);

        $invoice = $invoices->current($payable, $request->user());
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return response($pdf->render($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition.'; filename="'.InvoicePdf::filename($invoice).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
