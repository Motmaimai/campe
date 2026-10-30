<x-layouts.app :title="'Order '.$order->code" :noindex="true">
    <div class="container-campe max-w-3xl pt-32">
        <a href="{{ route('orders.index') }}" class="inline-flex items-center gap-1 text-sm font-medium text-forest-700 hover:underline"><x-heroicon-m-arrow-left class="h-4 w-4" /> All orders</a>
        <div class="mt-6"><livewire:ordering.order-tracker :order="$order" /></div>
    </div>
</x-layouts.app>
