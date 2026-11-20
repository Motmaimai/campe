@php
    use App\Support\Money;
    $labels = ['Bank' => 'Ngân hàng', 'Bank name' => 'Ngân hàng', 'Account name' => 'Chủ tài khoản', 'Account number' => 'Số tài khoản', 'Amount' => 'Số tiền', 'Transfer content' => 'Nội dung chuyển khoản'];
@endphp
<div @if ($waiting) wire:poll.5s @endif x-data class="mx-auto flex min-h-dvh max-w-5xl flex-col px-6 py-8 sm:px-10">
    <header class="flex items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="flex h-11 w-11 items-center justify-center rounded-lg bg-forest-800 text-white"><x-heroicon-s-fire class="h-6 w-6" /></span>
            <div>
                <p class="text-lg font-bold">Campe</p>
                <p class="text-sm text-forest-900/60">{{ $order->branch->name }}</p>
            </div>
        </div>
        <button type="button" @click="document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen()"
                class="rounded-md px-3 py-2 text-sm text-forest-900/60 ring-1 ring-forest-900/10 hover:bg-white">Toàn màn hình</button>
    </header>

    <div class="mt-8 grid flex-1 gap-10 lg:grid-cols-[1fr_22rem]">
        <section aria-labelledby="bill">
            <h1 id="bill" class="text-3xl font-bold">Hóa đơn <span class="text-forest-900/50">{{ $order->code }}</span></h1>
            <ul class="mt-6 divide-y divide-forest-900/8 border-y border-forest-900/8 text-lg">
                @foreach ($order->items as $item)
                    <li class="flex gap-4 py-4">
                        <span class="w-10 font-semibold tabular-nums">{{ $item->quantity }}×</span>
                        <div class="min-w-0 flex-1">
                            <p class="font-medium">{{ $item->product_name }}@if ($item->variant_name) <span class="text-forest-900/55">· {{ $item->variant_name }}</span>@endif</p>
                            @if ($item->modifiers->isNotEmpty())<p class="text-base text-forest-900/60">{{ $item->modifiers->pluck('option_name')->join(', ') }}</p>@endif
                            <p class="text-base text-forest-900/50 tabular-nums">{{ format_money($item->unit_price) }} / món</p>
                        </div>
                        <span class="font-semibold tabular-nums">{{ format_money($item->line_total) }}</span>
                    </li>
                @endforeach
            </ul>
            <dl class="mt-5 space-y-2 text-lg">
                <div class="flex justify-between"><dt class="text-forest-900/60">Tạm tính</dt><dd class="tabular-nums">{{ format_money($order->subtotal) }}</dd></div>
                @if ((float) $order->discount_total > 0)
                    <div class="flex justify-between"><dt class="text-forest-900/60">Giảm giá</dt><dd class="tabular-nums">−{{ format_money($order->discount_total) }}</dd></div>
                @endif
                <div class="flex items-baseline justify-between border-t border-forest-900/10 pt-3"><dt class="text-xl font-semibold">Tổng thanh toán</dt><dd class="text-4xl font-bold tabular-nums">{{ format_money($order->total) }}</dd></div>
            </dl>
        </section>

        <aside class="flex flex-col gap-4 lg:pt-14" aria-live="polite">
            <div class="rounded-lg bg-white p-5 ring-1 ring-forest-900/8">
                <p class="text-sm text-forest-900/60">Phương thức</p>
                <p class="text-lg font-semibold">{{ $order->payment_method->getLabel() }}</p>
                <p class="mt-3 text-sm text-forest-900/60">Trạng thái</p>
                @if ($order->isChargedToStay())
                    <p class="text-lg font-semibold text-forest-800">Ghi vào hóa đơn lưu trú</p>
                @elseif ($paid)
                    <p class="flex items-center gap-2 text-lg font-semibold text-forest-800"><x-heroicon-s-check-circle class="h-6 w-6" /> Đã thanh toán</p>
                @elseif ($order->status->value === 'cancelled')
                    <p class="text-lg font-semibold text-red-700">Đã hủy</p>
                @else
                    <p class="text-lg font-semibold text-ember-600">Chờ thanh toán</p>
                @endif
                @if ($cash)
                    <dl class="mt-3 space-y-1 text-sm">
                        <div class="flex justify-between"><dt class="text-forest-900/60">Khách đưa</dt><dd class="tabular-nums">{{ format_money($cash->tendered_amount) }}</dd></div>
                        <div class="flex justify-between text-base font-semibold"><dt>Tiền thối</dt><dd class="tabular-nums">{{ Money::of((string) $cash->tendered_amount)->minus(Money::of((string) $cash->amount))->format() }}</dd></div>
                    </dl>
                @endif
            </div>
            @if ($qr && $qr['svg'])
                <div class="rounded-lg bg-white p-5 text-center ring-1 ring-forest-900/8">
                    <p class="font-semibold">Quét mã VietQR để thanh toán</p>
                    <div class="mx-auto mt-3 w-60">{!! $qr['svg'] !!}</div>
                    <dl class="mt-3 space-y-1 text-left text-sm">
                        @foreach ($qr['details'] as $k => $v)
                            <div class="flex justify-between gap-3"><dt class="text-forest-900/60">{{ $labels[$k] ?? $k }}</dt><dd class="text-right font-medium break-all">{{ $v }}</dd></div>
                        @endforeach
                    </dl>
                </div>
            @endif
            <p class="mt-auto text-center text-sm text-forest-900/50">Cảm ơn quý khách đã ghé Campe.</p>
        </aside>
    </div>
</div>
