@php
    use App\Enums\Order\OrderStatus;
    use App\Support\Money;

    $labels = ['Bank' => 'Ngân hàng', 'Bank name' => 'Ngân hàng', 'Account name' => 'Chủ tài khoản', 'Account number' => 'Số tài khoản', 'Amount' => 'Số tiền', 'Transfer content' => 'Nội dung chuyển khoản'];
    [$statusLabel, $statusIcon, $statusTone] = match (true) {
        $order->isChargedToStay() => ['Ghi vào hóa đơn lưu trú', 'heroicon-o-home-modern', 'bg-forest-50 text-forest-800'],
        $paid => ['Đã thanh toán', 'heroicon-s-check-circle', 'bg-forest-50 text-forest-800'],
        in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Rejected], true) => [$order->status->getLabel(), 'heroicon-o-x-circle', 'bg-red-50 text-red-700'],
        default => ['Chờ thanh toán', 'heroicon-o-clock', 'bg-ivory-100 text-forest-900'],
    };
@endphp
<div @if ($waiting) wire:poll.5s @endif x-data class="mx-auto w-full max-w-5xl px-4 py-5 sm:px-6 sm:py-8">
    <header class="mb-5 flex items-center justify-between gap-3">
        <div class="flex min-w-0 items-center gap-3">
            <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-forest-800 text-white"><x-heroicon-s-fire class="size-6" /></span>
            <div class="min-w-0">
                <p class="font-bold">Campe</p>
                <p class="break-words text-sm text-forest-900/65">{{ $order->branch->name }}</p>
            </div>
        </div>
        <button type="button" x-cloak x-show="document.fullscreenEnabled"
                @click="(document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen()).catch(() => {})"
                class="btn btn-secondary btn-sm hidden shrink-0 sm:inline-flex">
            <x-heroicon-o-arrows-pointing-out class="size-4" /> Toàn màn hình
        </button>
    </header>

    <section aria-labelledby="bill" class="rounded-2xl bg-forest-800 p-4 text-white sm:p-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 id="bill" class="text-lg font-semibold">Hóa đơn đồ uống</h1>
                <p class="mt-1 text-sm text-ivory-100">{{ $order->code }} · {{ $order->created_at->setTimezone($order->branch->timezone)->format('H:i d/m/Y') }}</p>
            </div>
            <div class="sm:text-right">
                <p class="text-sm text-ivory-100">Tổng thanh toán</p>
                <p class="text-3xl font-bold tabular-nums sm:text-4xl">{{ format_money($order->total) }}</p>
            </div>
        </div>
    </section>

    <div class="mt-4 grid items-start gap-4 md:grid-cols-[minmax(0,1fr)_minmax(17rem,0.62fr)]">
        <aside class="grid min-w-0 gap-4 md:col-start-2 md:row-start-1" aria-live="polite">
            <section class="rounded-xl border border-forest-900/10 bg-white p-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-semibold">Thanh toán</h2>
                    <span @class(['inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold', $statusTone])>
                        <x-dynamic-component :component="$statusIcon" class="size-4 shrink-0" /> {{ $statusLabel }}
                    </span>
                </div>
                <p class="mt-2 text-sm text-forest-900/70">{{ $order->payment_method->getLabel() }}</p>
                @if ($cash)
                    <dl class="mt-3 space-y-2 border-t border-forest-900/10 pt-3 text-sm tabular-nums">
                        <div class="flex justify-between gap-2"><dt>Khách đưa</dt><dd>{{ format_money($cash->tendered_amount) }}</dd></div>
                        <div class="flex justify-between gap-2 font-semibold"><dt>Tiền thối</dt><dd>{{ Money::of((string) $cash->tendered_amount)->minus(Money::of((string) $cash->amount))->format() }}</dd></div>
                    </dl>
                @endif
            </section>
            @if ($qr && $qr['svg'])
                <section class="rounded-xl border border-forest-900/10 bg-white p-4">
                    <h2 class="text-center font-semibold">Quét mã VietQR để thanh toán</h2>
                    <div class="mx-auto mt-3 w-full max-w-60 [&_svg]:h-auto [&_svg]:w-full">{!! $qr['svg'] !!}</div>
                    <dl class="mt-3 space-y-2 text-sm">
                        @foreach ($qr['details'] as $k => $v)
                            <div class="flex justify-between gap-2"><dt class="shrink-0 text-forest-900/65">{{ $labels[$k] ?? $k }}</dt><dd class="min-w-0 break-words text-right font-medium">{{ $v }}</dd></div>
                        @endforeach
                    </dl>
                </section>
            @endif
        </aside>

        <section aria-labelledby="bill-items" class="min-w-0 rounded-xl border border-forest-900/10 bg-white md:col-start-1 md:row-start-1">
            <h2 id="bill-items" class="border-b border-forest-900/10 px-4 py-3 font-semibold">Chi tiết món</h2>
            <ul class="divide-y divide-forest-900/10 px-4">
                @foreach ($order->items as $item)
                    <li class="grid grid-cols-[auto_minmax(0,1fr)_auto] items-start gap-2 py-3 sm:gap-3">
                        <span class="rounded-md bg-forest-50 px-1.5 py-0.5 text-xs font-semibold tabular-nums">{{ $item->quantity }}×</span>
                        <div class="min-w-0">
                            <p class="break-words text-sm font-semibold sm:text-base">{{ $item->product_name }}</p>
                            <p class="break-words text-xs text-forest-900/65">
                                {{ collect([$item->variant_name, ...$item->modifiers->pluck('option_name')])->filter()->join(' · ') }}
                            </p>
                            @if ($item->quantity > 1)<p class="mt-0.5 text-xs text-forest-900/65">{{ format_money($item->unit_price) }} / món</p>@endif
                        </div>
                        <span class="whitespace-nowrap text-sm font-semibold tabular-nums">{{ format_money($item->line_total) }}</span>
                    </li>
                @endforeach
            </ul>
            <dl class="space-y-2 rounded-b-xl border-t border-forest-900/10 bg-forest-50/60 p-4 text-sm tabular-nums">
                <div class="flex justify-between gap-3"><dt>Tạm tính</dt><dd>{{ format_money($order->subtotal) }}</dd></div>
                @if ((float) $order->discount_total > 0)
                    <div class="flex justify-between gap-3"><dt>Giảm giá</dt><dd>−{{ format_money($order->discount_total) }}</dd></div>
                @endif
                @if ((float) $order->tax_total > 0)
                    <div class="flex justify-between gap-3"><dt>Thuế</dt><dd>{{ format_money($order->tax_total) }}</dd></div>
                @endif
            </dl>
        </section>
    </div>
    <p class="mt-5 text-center text-sm text-forest-900/65">Cảm ơn quý khách đã ghé Campe.</p>
</div>
