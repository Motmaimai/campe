<?php

declare(strict_types=1);

namespace App\Livewire\Account;

use App\Enums\Order\OrderStatus;
use App\Models\Order;
use App\Services\Stay\FolioService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** The customer's drink orders with status tabs; open orders refresh themselves. */
final class OrderList extends Component
{
    use WithPagination;

    #[Url(except: 'all')]
    public string $tab = 'all';

    public function updatedTab(): void
    {
        $this->resetPage();
    }

    public function render(FolioService $folios): View
    {
        $q = Order::query()->where('user_id', auth()->id());

        match ($this->tab) {
            'open' => $q->whereIn('status', [OrderStatus::AwaitingPayment, ...OrderStatus::openCases()]),
            'done' => $q->where('status', OrderStatus::Completed),
            'cancelled' => $q->whereIn('status', [OrderStatus::Cancelled, OrderStatus::Rejected]),
            default => null,
        };

        $orders = $q->with(['branch', 'items', 'reservation.branch', 'payments.refunds'])->latest()->paginate(10);

        return view('livewire.account.order-list', [
            'orders' => $orders,
            'paymentStatus' => $orders->getCollection()->mapWithKeys(fn (Order $o) => [$o->id => $folios->orderStatus($o)]),
            'tabs' => ['all' => __('Tất cả'), 'open' => __('Đang xử lý'), 'done' => __('Hoàn thành'), 'cancelled' => __('Đã hủy')],
            'live' => $orders->getCollection()->contains(fn (Order $o) => ! $o->status->isTerminal()),
        ]);
    }
}
