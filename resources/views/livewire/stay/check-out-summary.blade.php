@php
    $nightsTotal = $folio->roomTotal;
@endphp
<div class="mx-auto grid max-w-3xl gap-5" @if ($waiting) wire:poll.15s @endif>
    @if ($done)
        <div class="card p-6 text-center">
            <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-forest-700 text-ivory-50"><x-heroicon-o-check-badge class="h-7 w-7" /></span>
            <h2 class="mt-4 text-xl font-bold">{{ __('Đã hoàn tất trả phòng') }}</h2>
            <p class="mt-1 text-sm text-forest-900/70">{{ __('Cảm ơn bạn đã lưu trú tại :branch. Hóa đơn đã được gửi về email của bạn.', ['branch' => $reservation->branch->name]) }}</p>
            <x-stay.invoice-actions kind="stay" :code="$reservation->code" class="mt-5 justify-center" />
        </div>
    @elseif ($reservation->status !== \App\Enums\Reservation\ReservationStatus::CheckedIn)
        <x-empty-state :title="__('Chưa thể trả phòng')" icon="heroicon-o-clock">
            {{ __('Thủ tục trả phòng trực tuyến dành cho khách đang lưu trú.') }}
            <a href="{{ route('reservations.show', $reservation) }}" class="font-semibold text-forest-700 underline">{{ __('Quay lại chuyến đi') }}</a>
        </x-empty-state>
    @else
        @if ($waiting)
            <div class="flex gap-3 rounded-(--radius-card) border border-ember-400/40 bg-ember-500/5 p-5" role="status">
                <span class="relative flex h-3 w-3 shrink-0 translate-y-1.5"><span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-ember-400 opacity-75"></span><span class="relative inline-flex h-3 w-3 rounded-full bg-ember-500"></span></span>
                <div>
                    <p class="font-bold">{{ __('Đã gửi yêu cầu trả phòng') }}</p>
                    <p class="text-sm text-forest-900/70">{{ $folio->isSettled() ? __('Lễ tân đang kiểm tra phòng và sẽ xác nhận trong ít phút.') : __('Vui lòng thanh toán số còn thiếu bên dưới để lễ tân xác nhận trả phòng.') }}</p>
                </div>
            </div>
        @endif

        {{-- Bill --}}
        <section class="card overflow-hidden" aria-labelledby="bill-title">
            <div class="border-b border-dashed border-forest-900/15 bg-forest-50/60 px-5 py-4">
                <h2 id="bill-title" class="font-bold">{{ __('Tổng hợp chi phí lưu trú') }}</h2>
                <p class="text-xs text-forest-900/60">{{ $reservation->code }} · {{ $reservation->accommodationType->name }} · {{ __(':n đêm', ['n' => $reservation->nights]) }}</p>
            </div>
            <dl class="divide-y divide-forest-900/8 px-5 text-sm">
                <div class="flex justify-between gap-3 py-3"><dt>{{ __('Tiền phòng') }} <span class="text-forest-900/50">({{ __(':n đêm × :q', ['n' => $reservation->nights, 'q' => $reservation->quantity]) }})</span></dt><dd class="font-semibold tabular-nums">{{ $nightsTotal->format() }}</dd></div>
                <div class="py-3">
                    <div class="flex justify-between gap-3"><dt>{{ __('Đồ uống & món ăn ghi vào lưu trú') }}</dt><dd class="font-semibold tabular-nums">{{ $folio->ordersTotal->format() }}</dd></div>
                    @foreach ($folio->chargedOrders as $order)
                        <div class="mt-1 flex justify-between gap-3 text-xs text-forest-900/60"><span>{{ __('Đơn :code', ['code' => $order->code]) }} · {{ $order->items->sum('quantity') }} {{ __('món') }}</span><span class="tabular-nums">{{ format_money($order->total) }}</span></div>
                    @endforeach
                </div>
                @foreach ($folio->charges as $charge)
                    <div class="flex justify-between gap-3 py-3"><dt>{{ $charge->description }}@if ($charge->quantity > 1) <span class="text-forest-900/50">× {{ $charge->quantity }}</span>@endif</dt><dd @class(['font-semibold tabular-nums', 'text-forest-700' => $charge->kind === \App\Enums\Reservation\StayChargeKind::Discount])>{{ $charge->kind === \App\Enums\Reservation\StayChargeKind::Discount ? '−' : '' }}{{ $charge->amountMoney()->format() }}</dd></div>
                @endforeach
                @if ($folio->separateOrders->isNotEmpty())
                    <div class="flex justify-between gap-3 py-3 text-forest-900/60"><dt>{{ __('Đơn đã thanh toán riêng') }}</dt><dd class="tabular-nums">{{ $folio->separateOrders->count() }} {{ __('đơn') }}</dd></div>
                @endif
                <div class="flex items-baseline justify-between gap-3 py-3"><dt class="text-base font-bold">{{ __('Tổng cộng') }}</dt><dd class="text-xl font-bold tabular-nums">{{ $folio->total->format() }}</dd></div>
                <div class="flex justify-between gap-3 py-3"><dt class="text-forest-900/65">{{ __('Đã thanh toán') }}</dt><dd class="font-semibold tabular-nums text-forest-700">{{ $folio->paid->format() }}</dd></div>
                <div class="flex items-baseline justify-between gap-3 py-3"><dt class="font-bold">{{ __('Còn phải thanh toán') }}</dt><dd @class(['text-xl font-bold tabular-nums', 'text-ember-600' => ! $folio->isSettled(), 'text-forest-700' => $folio->isSettled()])>{{ $folio->balance->format() }}</dd></div>
            </dl>
            <div class="border-t border-forest-900/8 px-5 py-4">
                <x-stay.invoice-actions kind="stay" :code="$reservation->code" compact />
            </div>
        </section>

        @unless ($folio->isSettled())
            <section class="card p-5" aria-labelledby="pay-title">
                <h2 id="pay-title" class="mb-3 font-bold">{{ __('Thanh toán số còn thiếu') }}</h2>
                <livewire:stay.pay-balance :reservation="$reservation" :key="'co-pay-'.$reservation->code" />
            </section>
        @endunless

        @error('request')<p class="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</p>@enderror

        @unless ($waiting)
            {{-- Pinned to the bottom only once nothing is owed, so it never covers the payment form. --}}
            <div @class(['z-10', 'sticky bottom-(--bottom-nav-h) -mx-5 border-t border-forest-900/10 bg-ivory-50/95 px-5 py-3 backdrop-blur sm:mx-0 sm:rounded-2xl sm:border' => $folio->isSettled()])>
                <button type="button" wire:click="requestCheckOut" wire:confirm="{{ __('Gửi yêu cầu trả phòng tới lễ tân?') }}" class="btn btn-primary btn-lg w-full shadow-(--shadow-lift)">
                    <x-heroicon-m-arrow-right-start-on-rectangle class="h-5 w-5" /> {{ __('Gửi yêu cầu trả phòng') }}
                </button>
                <p class="mt-2 text-center text-xs text-forest-900/55">{{ __('Giờ trả phòng: trước :time. Lễ tân xác nhận sau khi kiểm tra phòng.', ['time' => substr((string) $reservation->branch->check_out_time, 0, 5)]) }}</p>
            </div>
        @endunless
    @endif
</div>
