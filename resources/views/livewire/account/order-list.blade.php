<div @if ($live) wire:poll.15s @endif>
    <div class="-mx-5 flex gap-2 overflow-x-auto px-5 pb-1 [scrollbar-width:none] sm:mx-0 sm:px-0" role="tablist" aria-label="{{ __('Lọc đơn hàng') }}">
        @foreach ($tabs as $key => $label)
            <button type="button" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" wire:click="$set('tab', '{{ $key }}')" @class(['chip shrink-0 whitespace-nowrap', 'chip-active' => $tab === $key])>{{ $label }}</button>
        @endforeach
    </div>

    <div class="mt-4" wire:loading.class="opacity-60">
        @forelse ($orders as $order)
            @php $pay = $paymentStatus[$order->id]; @endphp
            <article wire:key="order-{{ $order->id }}" class="card mb-3 overflow-hidden">
                <a href="{{ route('orders.show', $order) }}" class="block p-4 sm:p-5">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-sm font-bold tracking-wider">{{ $order->code }}</span>
                                <span class="rounded-full bg-forest-900/5 px-2 py-0.5 text-[0.7rem] font-semibold text-forest-800">{{ $order->type->getLabel() }}</span>
                            </p>
                            <p class="mt-0.5 truncate text-sm font-semibold">{{ $order->branch->name }}</p>
                            <p class="text-xs text-forest-900/55">{{ $order->created_at->setTimezone($order->branch->timezone)->format('H:i d/m/Y') }}@if ($order->reservation) · {{ __('Lưu trú :code', ['code' => $order->reservation->code]) }}@endif</p>
                        </div>
                        <x-status-pill :status="$order->status" />
                    </div>
                    <p class="mt-3 line-clamp-2 text-sm text-forest-900/75">{{ $order->items->map(fn ($i) => $i->quantity.'× '.$i->product_name)->join(', ') }}</p>
                </a>
                <div class="flex items-center justify-between gap-3 border-t border-forest-900/8 px-4 py-3 sm:px-5">
                    <div>
                        <p class="font-bold tabular-nums">{{ format_money($order->total) }}</p>
                        <p class="text-xs text-forest-900/60">{{ $order->isChargedToStay() ? __('Ghi vào hóa đơn lưu trú') : $pay->getLabel() }}</p>
                    </div>
                    <div class="flex gap-2">
                        <a href="{{ route('invoices.show', ['order', $order->code]) }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm" aria-label="{{ __('Hóa đơn đơn :code', ['code' => $order->code]) }}"><x-heroicon-m-document-text class="h-4 w-4" /><span class="hidden sm:inline">{{ __('Hóa đơn') }}</span></a>
                        <a href="{{ route('orders.show', $order) }}" class="btn btn-primary btn-sm">{{ $order->status === \App\Enums\Order\OrderStatus::AwaitingPayment ? __('Thanh toán') : __('Theo dõi') }}</a>
                    </div>
                </div>
            </article>
        @empty
            <x-empty-state :title="__('Chưa có đơn hàng nào')" icon="heroicon-o-shopping-bag">{{ __('Gọi món trước từ thực đơn của bất kỳ điểm đến nào.') }} <a href="{{ route('destinations.index') }}" class="font-semibold text-forest-700 underline">{{ __('Xem điểm đến') }}</a></x-empty-state>
        @endforelse
        <div class="mt-5">{{ $orders->links() }}</div>
    </div>
</div>
