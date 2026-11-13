@php $awaiting = $order->status === \App\Enums\Order\OrderStatus::AwaitingPayment; @endphp
<x-layouts.app :title="__('Đơn :code', ['code' => $order->code])" :noindex="true" header-variant="forest">
    <x-checkout.header :title="__('Đơn :code', ['code' => $order->code])"
                       :crumbs="[__('Đơn đồ uống') => route('orders.index')]"
                       :steps="in_array($order->status, [\App\Enums\Order\OrderStatus::Cancelled, \App\Enums\Order\OrderStatus::Rejected], true) ? [] : [__('Chọn món'), __('Thông tin & thanh toán'), __('Theo dõi đơn')]"
                       :current="$awaiting ? 2 : 3" />
    <div class="container-campe mt-4">
        <livewire:ordering.order-tracker :order="$order" />
    </div>
</x-layouts.app>
