<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Pos\PosOrderService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Thermal print layouts for the browser's print dialog: the customer
 * receipt and the barista (kitchen) ticket, 58 mm or 80 mm paper.
 */
final class PosPrintController extends Controller
{
    public function __invoke(Request $request, Order $order, PosOrderService $pos): View
    {
        // Same rule as the POS itself: pos.operate on the order's own branch.
        $pos->authorize($request->user(), $order->branch_id);

        $order->load(['branch', 'items.modifiers', 'payments', 'createdBy:id,name', 'reservation:id,code']);

        return view('pos.print', [
            'order' => $order,
            'kind' => $request->query('kind') === 'kitchen' ? 'kitchen' : 'receipt',
            'paper' => $request->query('paper') === '58' ? 58 : 80,
        ]);
    }
}
