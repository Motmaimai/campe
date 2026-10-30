<?php

declare(strict_types=1);

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Order\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class OrderController extends Controller
{
    public function index(Request $request): View
    {
        return view('account.orders.index', [
            'orders' => $request->user()->orders()->with('branch:id,name,slug')->withCount('items')->latest()->paginate(10),
        ]);
    }

    public function show(Request $request, string $order): View
    {
        return view('account.orders.show', ['order' => $this->owned($request, $order)]);
    }

    public function pay(Request $request, string $order, OrderService $orders): RedirectResponse
    {
        $payment = $orders->retryPayment($request->user(), $this->owned($request, $order));

        return redirect()->route('payments.pay', $payment);
    }

    private function owned(Request $request, string $code): Order
    {
        return Order::query()->where('user_id', $request->user()->id)->where('code', $code)->firstOrFail();
    }
}
