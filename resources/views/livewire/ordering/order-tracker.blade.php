@php
    use App\Enums\Order\OrderStatus as OS;
    use App\Enums\Payment\PaymentStatus;
    $stepIndex = array_search($order->status, $steps, true);
    $pendingPayment = $order->payments->firstWhere('status', PaymentStatus::Pending);
    $tz = $order->branch->timezone;
    [$headline, $message, $icon, $tone] = match ($order->status) {
        OS::AwaitingPayment => [__('Chờ thanh toán'), __('Hoàn tất thanh toán trước :time để đơn được gửi tới quầy.', ['time' => $order->payment_due_by?->setTimezone($tz)->format('H:i')]), 'heroicon-o-qr-code', 'ember'],
        OS::Pending => [__('Đã gửi đơn tới quầy'), __('Quầy sẽ xác nhận đơn của bạn trong giây lát.'), 'heroicon-o-paper-airplane', 'ember'],
        OS::Confirmed => [__('Quầy đã nhận đơn'), __('Đơn của bạn đang chờ tới lượt pha chế.'), 'heroicon-o-check-circle', 'forest'],
        OS::Preparing => [__('Đang pha chế'), __('Barista đang chuẩn bị đồ uống cho bạn.'), 'heroicon-o-fire', 'forest'],
        OS::Ready => [__('Món đã sẵn sàng!'), match ($order->type) {
            \App\Enums\Order\OrderType::Pickup => __('Mời bạn tới quầy nhận món.'),
            default => __('Nhân viên đang mang món tới cho bạn.'),
        }, 'heroicon-o-bell-alert', 'forest'],
        OS::Completed => [__('Hoàn tất'), __('Cảm ơn bạn! Chúc bạn ngon miệng.'), 'heroicon-o-heart', 'forest'],
        OS::Cancelled => [__('Đơn đã hủy'), $order->cancellation_reason ?: __('Đơn này đã được hủy.'), 'heroicon-o-x-circle', 'red'],
        OS::Rejected => [__('Quầy không thể nhận đơn'), $order->cancellation_reason ?: __('Rất tiếc, quầy không thể thực hiện đơn này.'), 'heroicon-o-x-circle', 'red'],
    };
    $toneClasses = [
        'ember' => ['box' => 'border-ember-400/40 bg-ember-500/5', 'icon' => 'bg-ember-500 text-white'],
        'forest' => ['box' => 'border-forest-700/20 bg-forest-50', 'icon' => 'bg-forest-700 text-ivory-50'],
        'red' => ['box' => 'border-red-200 bg-red-50', 'icon' => 'bg-red-600 text-white'],
    ][$tone];
    $stepIcons = ['heroicon-m-paper-airplane', 'heroicon-m-check', 'heroicon-m-fire', 'heroicon-m-bell-alert', 'heroicon-m-heart'];
@endphp
<div class="grid gap-8 lg:grid-cols-12" @if ($live) wire:poll.10s @endif>
    <div class="grid min-w-0 content-start gap-6 lg:col-span-7">
        {{-- Status --}}
        <section @class(['rounded-(--radius-card) border p-5 sm:p-6', $toneClasses['box']]) aria-live="polite">
            <div class="flex items-start gap-4">
                <span @class(['flex h-11 w-11 shrink-0 items-center justify-center rounded-full', $toneClasses['icon']])><x-dynamic-component :component="$icon" class="h-6 w-6" /></span>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <h2 class="text-xl font-bold">{{ $headline }}</h2>
                        @if ($live)
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-white px-2.5 py-0.5 text-xs font-semibold text-forest-800 ring-1 ring-forest-900/10"><span class="h-2 w-2 animate-pulse rounded-full bg-forest-600"></span> {{ __('Cập nhật trực tiếp') }}</span>
                        @endif
                    </div>
                    <p class="mt-1 text-sm text-forest-900/75">{{ __($message) }}</p>
                </div>
            </div>

            @if ($stepIndex !== false)
                <ol class="mt-6 grid grid-cols-5 gap-1" aria-label="{{ __('Tiến trình đơn') }}">
                    @foreach ($steps as $i => $step)
                        <li class="relative flex flex-col items-center text-center" @if ($i === $stepIndex) aria-current="step" @endif>
                            @if ($i > 0)<span @class(['absolute top-4 right-1/2 h-0.5 w-full -translate-y-1/2', 'bg-forest-700' => $i <= $stepIndex, 'bg-forest-900/10' => $i > $stepIndex]) aria-hidden="true"></span>@endif
                            <span @class([
                                'relative flex h-8 w-8 items-center justify-center rounded-full',
                                'bg-forest-700 text-ivory-50' => $i < $stepIndex,
                                'bg-ember-500 text-white ring-4 ring-ember-500/20' => $i === $stepIndex,
                                'bg-white text-forest-900/35 ring-1 ring-forest-900/15' => $i > $stepIndex,
                            ])><x-dynamic-component :component="$stepIcons[$i]" class="h-4 w-4" /></span>
                            <span @class(['mt-2 text-[0.68rem] leading-tight sm:text-xs', 'font-semibold text-forest-950' => $i === $stepIndex, 'text-forest-900/55' => $i !== $stepIndex])>{{ __($step->getLabel()) }}</span>
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>

        {{-- Payment --}}
        @if ($order->status === OS::AwaitingPayment)
            @if ($pendingPayment)
                <livewire:payment.payment-panel :payment="$pendingPayment" :key="'pay-'.$pendingPayment->reference" />
            @else
                <div class="card p-6">
                    <p class="text-sm text-forest-900/75">{{ __('Lần thanh toán trước chưa thành công. Bạn có thể thử lại trước :time.', ['time' => $order->payment_due_by?->setTimezone($tz)->format('H:i')]) }}</p>
                    <form method="POST" action="{{ route('orders.pay', $order) }}" class="mt-4">@csrf<button class="btn btn-accent"><x-heroicon-m-arrow-path class="h-4 w-4" /> {{ __('Thử thanh toán lại') }}</button></form>
                </div>
            @endif
        @endif

        @error('order')<p class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ __($message) }}</p>@enderror

        @if ($order->status->customerCanCancel())
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-forest-900/10 bg-white px-5 py-4 text-sm">
                <span class="text-forest-900/70">{{ __('Đổi ý? Bạn có thể hủy khi quầy chưa nhận đơn.') }}</span>
                <button type="button" wire:click="cancel" wire:confirm="{{ __('Hủy đơn này?') }}" class="btn btn-ghost btn-sm text-red-700 hover:bg-red-50">{{ __('Hủy đơn') }}</button>
            </div>
        @endif
    </div>

    {{-- Receipt --}}
    <aside class="min-w-0 lg:col-span-5">
        <div class="card overflow-hidden lg:sticky lg:top-[calc(var(--site-header-h)+1rem)]">
            <div class="border-b border-dashed border-forest-900/15 bg-forest-50/60 px-5 py-4 sm:px-6">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="font-bold">{{ __('Hóa đơn') }}</h2>
                    <x-status-pill :status="$order->status" />
                </div>
                <p class="mt-1 text-xs text-forest-900/60">
                    <span x-data="copyable(@js($order->code))" class="inline-flex items-center gap-1">
                        {{ __('Mã đơn') }} <span class="font-mono font-bold text-forest-900">{{ $order->code }}</span>
                        <button type="button" @click="copy" class="rounded p-0.5 hover:bg-white" :aria-label="copied ? @js(__('Đã sao chép')) : @js(__('Sao chép mã đơn'))"><x-heroicon-m-check x-show="copied" x-cloak class="h-3.5 w-3.5" /><x-heroicon-m-document-duplicate x-show="!copied" class="h-3.5 w-3.5" /></button>
                    </span>
                    · {{ $order->created_at->setTimezone($tz)->format('H:i d/m/Y') }}
                </p>
            </div>

            <dl class="grid grid-cols-2 gap-3 border-b border-forest-900/8 px-5 py-4 text-sm sm:px-6">
                <div><dt class="text-xs text-forest-900/55">{{ __('Hình thức') }}</dt><dd class="font-semibold">{{ __($order->type->getLabel()) }}</dd></div>
                <div><dt class="text-xs text-forest-900/55">{{ $order->delivery_location ? __('Vị trí') : __('Điểm đến') }}</dt><dd class="font-semibold">{{ $order->delivery_location ?: $order->branch->name }}</dd></div>
                <div class="col-span-2"><dt class="text-xs text-forest-900/55">{{ __('Người đặt') }}</dt><dd class="font-semibold">{{ $order->customer_name }} @if ($order->customer_phone)<span class="font-normal text-forest-900/60">· {{ $order->customer_phone }}</span>@endif</dd></div>
                @if ($order->notes)
                    <div class="col-span-2"><dt class="text-xs text-forest-900/55">{{ __('Ghi chú') }}</dt><dd class="text-forest-900/80">{{ $order->notes }}</dd></div>
                @endif
            </dl>

            <ul class="divide-y divide-forest-900/8 px-5 sm:px-6">
                @foreach ($order->items as $item)
                    <li class="flex gap-3 py-3.5 text-sm">
                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-forest-900/5 text-xs font-bold">{{ $item->quantity }}×</span>
                        <span class="min-w-0 flex-1">
                            <span class="block font-semibold">{{ $item->product_name }}</span>
                            <span class="block text-xs text-forest-900/60">{{ $item->variant_name }}@if ($item->modifiers->isNotEmpty()) · {{ $item->modifiers->pluck('option_name')->join(', ') }}@endif</span>
                            @if ($item->note)<span class="mt-0.5 block text-xs text-earth-600 italic">“{{ $item->note }}”</span>@endif
                        </span>
                        <span class="shrink-0 font-medium tabular-nums">{{ format_money($item->line_total) }}</span>
                    </li>
                @endforeach
            </ul>

            <dl class="grid gap-1.5 border-t border-forest-900/10 px-5 py-4 text-sm sm:px-6">
                @if ((float) $order->discount_total > 0)
                    <div class="flex justify-between"><dt class="text-forest-900/65">{{ __('Tạm tính') }}</dt><dd class="tabular-nums">{{ format_money($order->subtotal) }}</dd></div>
                    <div class="flex justify-between text-forest-700"><dt>{{ __('Giảm giá') }}</dt><dd class="tabular-nums">−{{ format_money($order->discount_total) }}</dd></div>
                @endif
                <div class="flex items-baseline justify-between"><dt class="font-bold">{{ __('Tổng cộng') }}</dt><dd class="text-2xl font-bold tabular-nums">{{ format_money($order->total) }}</dd></div>
                @if ((float) $order->tax_total > 0)
                    <div class="flex justify-between text-xs text-forest-900/50"><dt>{{ __('Đã gồm VAT') }}</dt><dd class="tabular-nums">{{ format_money($order->tax_total) }}</dd></div>
                @endif
            </dl>
            <div class="flex items-center justify-between gap-3 border-t border-forest-900/8 bg-ivory-100/60 px-5 py-3 text-sm sm:px-6">
                <span class="text-forest-900/65">{{ __('Thanh toán') }}</span>
                <span class="flex items-center gap-2">
                    <span class="font-semibold">{{ $order->payment_method === \App\Enums\Payment\PaymentMethod::PayAtBranch ? __('Tại quầy') : __($order->payment_method->getLabel()) }}</span>
                    @if ($latest = $order->payments->sortByDesc('id')->first())<x-status-pill :status="$latest->status" />@endif
                </span>
            </div>
            @if ($order->reservation)
                <a href="{{ route('reservations.show', $order->reservation) }}" class="flex items-center justify-between gap-3 border-t border-forest-900/8 px-5 py-3 text-sm hover:bg-forest-50/50 sm:px-6">
                    <span class="text-forest-900/65">{{ $order->isChargedToStay() ? __('Ghi vào hóa đơn lưu trú') : __('Thuộc lượt lưu trú') }}</span>
                    <span class="font-mono font-semibold">{{ $order->reservation->code }} →</span>
                </a>
            @endif
            <div class="border-t border-forest-900/8 px-5 py-4 sm:px-6">
                <x-stay.invoice-actions kind="order" :code="$order->code" compact />
            </div>
        </div>
    </aside>
</div>
