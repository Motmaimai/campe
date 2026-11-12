<x-layouts.app title="Đơn hàng của tôi" :noindex="true">
    <x-page-header eyebrow="Tài khoản của bạn" title="Đơn hàng đồ uống" :back="route('account')" back-label="Chuyến đi của tôi" />
    <div class="container-campe">
        @forelse ($orders as $order)
            <a href="{{ route('orders.show', $order) }}" class="card mb-3 flex flex-wrap items-center justify-between gap-4 p-5 transition hover:shadow-(--shadow-lift)">
                <div>
                    <p class="font-semibold">{{ $order->code }} · {{ $order->branch->name }}</p>
                    <p class="text-sm text-forest-900/65">{{ $order->created_at->setTimezone(config('campe.display_timezone'))->format('d M Y H:i') }} · {{ $order->items_count }} {{ $order->items_count > 1 ? 'món' : 'món' }}</p>
                </div>
                <div class="flex items-center gap-4"><span class="text-sm font-semibold">{{ format_money($order->total) }}</span><x-status-pill :status="$order->status" /></div>
            </a>
        @empty
            <x-empty-state title="Chưa có đơn hàng nào" icon="heroicon-o-shopping-bag">Đặt món trước từ menu của bất kỳ điểm đến nào.</x-empty-state>
        @endforelse
        <div class="mt-6">{{ $orders->links() }}</div>
    </div>
</x-layouts.app>
