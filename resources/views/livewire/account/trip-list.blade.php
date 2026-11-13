@php use App\Enums\Reservation\StayPhase; @endphp
<div>
    {{-- Search + filters --}}
    <div class="grid gap-3">
        <div class="relative">
            <x-heroicon-m-magnifying-glass class="pointer-events-none absolute top-1/2 left-3.5 h-5 w-5 -translate-y-1/2 text-forest-900/40" />
            <input type="search" wire:model.live.debounce.350ms="search" class="field-input py-3 pl-11 text-base" placeholder="{{ __('Tìm mã đặt chỗ, tên hoặc số điện thoại') }}" aria-label="{{ __('Tìm đặt chỗ') }}" maxlength="60">
        </div>
        <div class="-mx-5 flex gap-2 overflow-x-auto px-5 pb-1 [scrollbar-width:none] sm:mx-0 sm:px-0" role="tablist" aria-label="{{ __('Lọc theo trạng thái') }}">
            @foreach ($tabs as $key => $label)
                <button type="button" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" wire:click="$set('tab', '{{ $key }}')"
                        @class(['chip shrink-0 whitespace-nowrap', 'chip-active' => $tab === $key])>{{ $label }}</button>
            @endforeach
        </div>
        <div class="grid grid-cols-2 gap-2 sm:max-w-xl">
            <x-ui.select wire:model.live="branch" :value="$branch" :label="__('Chi nhánh')" icon="heroicon-o-map-pin" :placeholder="__('Tất cả chi nhánh')"
                         :options="[['value' => '', 'label' => __('Tất cả chi nhánh')], ...collect($branches)->map(fn ($n, $id) => ['value' => (string) $id, 'label' => $n])->values()->all()]" />
            <x-ui.select wire:model.live="from" :value="$from" :label="__('Thời gian')" icon="heroicon-o-calendar-days" :placeholder="__('Mọi thời gian')"
                         :options="[['value' => '', 'label' => __('Mọi thời gian')], ...collect($months)->map(fn ($l, $v) => ['value' => $v, 'label' => $l])->values()->all()]" />
        </div>
    </div>

    <div class="mt-5" wire:loading.class="opacity-60">
        @if ($reservations->isEmpty())
            <x-empty-state :title="$filtered ? __('Không tìm thấy đặt chỗ phù hợp') : __('Bạn chưa có chuyến đi nào')" icon="heroicon-o-map">
                @if ($filtered)
                    <button type="button" wire:click="clear" class="font-semibold text-forest-700 underline">{{ __('Xóa bộ lọc') }}</button>
                @else
                    <a href="{{ route('destinations.index') }}" class="font-semibold text-forest-700 underline">{{ __('Khám phá điểm đến') }}</a> {{ __('cho chuyến đi đầu tiên.') }}
                @endif
            </x-empty-state>
        @else
            <ul class="grid gap-3 lg:gap-0 lg:divide-y lg:divide-forest-900/8 lg:overflow-hidden lg:rounded-(--radius-card) lg:border lg:border-forest-900/10 lg:bg-white">
                <li class="hidden grid-cols-[1.4fr_1.6fr_1fr_1fr_auto] gap-4 bg-forest-50/60 px-5 py-2.5 text-xs font-semibold text-forest-900/60 lg:grid" aria-hidden="true">
                    <span>{{ __('Đặt chỗ') }}</span><span>{{ __('Thời gian & chỗ ở') }}</span><span class="text-right">{{ __('Tổng / đã trả') }}</span><span>{{ __('Trạng thái') }}</span><span></span>
                </li>
                @foreach ($reservations as $reservation)
                    @php
                        $folio = $folios[$reservation->id];
                        $phase = $reservation->stayPhase();
                        $quick = match (true) {
                            $phase === StayPhase::AwaitingPayment, ! $folio->isSettled() && in_array($phase, [StayPhase::Upcoming, StayPhase::Completed], true) => [__('Thanh toán'), route('reservations.show', $reservation).'#thanh-toan', 'heroicon-m-qr-code'],
                            in_array($phase, [StayPhase::Upcoming, StayPhase::AwaitingCheckIn], true) && ($reservation->onlineCheckInOpen() || $reservation->checkin_requested_at) => [__('Nhận phòng'), route('reservations.checkin', $reservation), 'heroicon-m-key'],
                            in_array($phase, [StayPhase::InHouse, StayPhase::AwaitingCheckOut], true) => [__('Trả phòng'), route('reservations.checkout', $reservation), 'heroicon-m-arrow-right-start-on-rectangle'],
                            default => null,
                        };
                    @endphp
                    <li wire:key="trip-{{ $reservation->id }}" @class(['card overflow-hidden lg:grid lg:grid-cols-[1.4fr_1.6fr_1fr_1fr_auto] lg:items-center lg:gap-4 lg:rounded-none lg:border-0 lg:px-5 lg:py-4 lg:shadow-none', 'ring-2 ring-ember-400 lg:ring-0' => $phase === StayPhase::InHouse])>
                        {{-- Code & branch --}}
                        <div class="flex items-start justify-between gap-3 p-4 pb-2 lg:block lg:p-0">
                            <div class="min-w-0">
                                <p class="font-mono text-sm font-bold tracking-wider">{{ $reservation->code }}</p>
                                <p class="truncate font-semibold">{{ $reservation->branch->name }}</p>
                            </div>
                            <x-status-pill :status="$phase" class="lg:hidden" />
                        </div>
                        {{-- Dates & unit --}}
                        <div class="px-4 lg:p-0">
                            <p class="text-sm"><span class="font-semibold">{{ vn_date($reservation->check_in, short: true) }}</span> → <span class="font-semibold">{{ vn_date($reservation->check_out, short: true) }}</span> <span class="text-forest-900/55">· {{ __(':n đêm', ['n' => $reservation->nights]) }}</span></p>
                            <p class="truncate text-xs text-forest-900/60">{{ $reservation->accommodationType->name }}@if ($reservation->units->isNotEmpty()) · {{ $reservation->units->pluck('name')->join(', ') }}@endif · {{ __(':n khách', ['n' => $reservation->guests]) }}</p>
                        </div>
                        {{-- Money --}}
                        <div class="mt-3 flex items-center justify-between gap-3 border-t border-forest-900/8 px-4 py-3 lg:mt-0 lg:block lg:border-0 lg:p-0 lg:text-right">
                            <p class="text-sm"><span class="font-bold tabular-nums">{{ $folio->total->format() }}</span></p>
                            <p class="text-xs tabular-nums {{ $folio->isSettled() ? 'text-forest-700' : 'text-ember-600' }}">{{ $folio->isSettled() ? __('Đã thanh toán đủ') : __('Còn :amount', ['amount' => $folio->balance->format()]) }}</p>
                        </div>
                        <div class="hidden lg:block"><x-status-pill :status="$phase" /></div>
                        {{-- Actions --}}
                        <div class="flex gap-2 border-t border-forest-900/8 p-3 lg:border-0 lg:p-0">
                            <a href="{{ route('reservations.show', $reservation) }}" class="btn btn-secondary btn-sm flex-1 lg:flex-none">{{ __('Chi tiết') }}</a>
                            @if ($quick)
                                <a href="{{ $quick[1] }}" class="btn btn-accent btn-sm flex-1 lg:flex-none"><x-dynamic-component :component="$quick[2]" class="h-4 w-4" /> {{ $quick[0] }}</a>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
            <div class="mt-5">{{ $reservations->links() }}</div>
        @endif
    </div>
</div>
