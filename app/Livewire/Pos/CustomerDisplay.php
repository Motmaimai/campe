<?php

declare(strict_types=1);

namespace App\Livewire\Pos;

use App\Enums\Order\OrderStatus;
use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentStatus;
use App\Exceptions\Domain\DomainException;
use App\Models\Order;
use App\Services\Payment\PaymentService;
use App\Services\Pos\PosOrderService;
use App\Support\VietQr;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Customer-facing receipt for a POS order: turned towards the guest or shown
 * on a second screen. Staff-authenticated (pos.operate + branch); shows only
 * this order's lines and totals — no customer details, no staff menus.
 */
#[Layout('components.layouts.display', ['title' => 'Hóa đơn'])]
final class CustomerDisplay extends Component
{
    #[Locked]
    public int $orderId;

    public function mount(Order $order, PosOrderService $pos): void
    {
        $pos->authorize(auth()->user(), $order->branch_id);
        $this->orderId = $order->id;
    }

    public function render(PosOrderService $pos, PaymentService $payments): View
    {
        $order = Order::query()->with(['branch:id,name,timezone', 'items.modifiers', 'payments'])->findOrFail($this->orderId);
        $pos->authorize(auth()->user(), $order->branch_id); // re-checked on every poll

        $pending = $order->payments->first(fn ($p) => $p->status === PaymentStatus::Pending && $p->method === PaymentMethod::VietQr);
        $qr = null;
        if ($pending !== null && $order->status === OrderStatus::AwaitingPayment) {
            try {
                $instruction = $payments->instructionFor($pending);
                $qr = ['svg' => $instruction->qrPayload ? VietQr::svg($instruction->qrPayload) : null, 'details' => $instruction->details];
            } catch (DomainException) {
                $qr = null;
            }
        }

        $paid = $order->payments->contains(fn ($p) => in_array($p->status, PaymentStatus::capturedCases(), true));
        $cash = $order->payments->first(fn ($p) => $p->tendered_amount !== null);

        return view('livewire.pos.customer-display', [
            'order' => $order,
            'qr' => $qr,
            'paid' => $paid,
            'cash' => $cash,
            'waiting' => $order->status === OrderStatus::AwaitingPayment,
        ]);
    }
}
