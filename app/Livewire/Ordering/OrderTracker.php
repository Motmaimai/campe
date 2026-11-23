<?php

declare(strict_types=1);

namespace App\Livewire\Ordering;

use App\Enums\Order\OrderStatus;
use App\Exceptions\Domain\DomainException;
use App\Models\Order;
use App\Services\Order\OrderService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Live order status for its owner (polls while the order is open). */
final class OrderTracker extends Component
{
    #[Locked]
    public int $orderId;

    public function mount(Order $order): void
    {
        $this->authorize('view', $order);
        $this->orderId = $order->id;
    }

    public function cancel(OrderService $orders): void
    {
        $order = $this->order();
        $this->authorize('cancel', $order);

        try {
            $orders->cancelByCustomer(auth()->user(), $order);
        } catch (DomainException $e) {
            $this->addError('order', $e->getMessage());
        }
    }

    private function order(): Order
    {
        // Re-scope to the signed-in owner on every request; a forged id finds nothing.
        abort_unless(auth()->check(), 404);

        return Order::query()->where('user_id', auth()->id())->with(['branch', 'items.modifiers', 'payments', 'reservation'])->findOrFail($this->orderId);
    }

    public function render(): View
    {
        $order = $this->order();

        return view('livewire.ordering.order-tracker', [
            'order' => $order,
            'steps' => [OrderStatus::Pending, OrderStatus::Confirmed, OrderStatus::Preparing, OrderStatus::Ready, OrderStatus::Completed],
            'live' => ! $order->status->isTerminal(),
        ]);
    }
}
