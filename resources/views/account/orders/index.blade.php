<x-layouts.app title="My orders" :noindex="true">
    <x-page-header eyebrow="Your account" title="Drink orders" :back="route('account')" back-label="My trips" />
    <div class="container-campe">
        @forelse ($orders as $order)
            <a href="{{ route('orders.show', $order) }}" class="card mb-3 flex flex-wrap items-center justify-between gap-4 p-5 transition hover:shadow-(--shadow-lift)">
                <div>
                    <p class="font-semibold">{{ $order->code }} · {{ $order->branch->name }}</p>
                    <p class="text-sm text-forest-900/65">{{ $order->created_at->setTimezone(config('campe.display_timezone'))->format('d M Y H:i') }} · {{ $order->items_count }} {{ \Illuminate\Support\Str::plural('item', $order->items_count) }}</p>
                </div>
                <div class="flex items-center gap-4"><span class="text-sm font-semibold">{{ format_money($order->total) }}</span><x-status-pill :status="$order->status" /></div>
            </a>
        @empty
            <x-empty-state title="No orders yet" icon="heroicon-o-shopping-bag">Order ahead from any destination's menu.</x-empty-state>
        @endforelse
        <div class="mt-6">{{ $orders->links() }}</div>
    </div>
</x-layouts.app>
