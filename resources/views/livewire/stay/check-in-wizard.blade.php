@php
    $labels = [1 => __('Đặt chỗ'), 2 => __('Thông tin khách'), 3 => __('Số khách'), 4 => __('Thanh toán'), 5 => __('Thanh toán còn thiếu'), 6 => __('Gửi yêu cầu')];
    $checkIn = substr((string) $reservation->branch->check_in_time, 0, 5);
@endphp
<div class="mx-auto max-w-2xl">
    @if ($reservation->status === \App\Enums\Reservation\ReservationStatus::CheckedIn)
        <div class="card p-6 text-center">
            <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-forest-700 text-ivory-50"><x-heroicon-o-key class="h-7 w-7" /></span>
            <h2 class="mt-4 text-xl font-bold">{{ __('Bạn đã nhận phòng') }}</h2>
            <p class="mt-1 text-sm text-forest-900/70">{{ __('Chúc bạn có kỳ nghỉ vui vẻ tại :branch!', ['branch' => $reservation->branch->name]) }}</p>
            <a href="{{ route('reservations.show', $reservation) }}" class="btn btn-primary mt-5">{{ __('Mở chuyến đi của tôi') }}</a>
        </div>
    @elseif ($reservation->status !== \App\Enums\Reservation\ReservationStatus::Confirmed)
        <x-empty-state :title="__('Chưa thể làm thủ tục nhận phòng')" icon="heroicon-o-clock">
            {{ __('Thủ tục nhận phòng trực tuyến dành cho đặt chỗ đã xác nhận.') }}
            <a href="{{ route('reservations.show', $reservation) }}" class="font-semibold text-forest-700 underline">{{ __('Quay lại chuyến đi') }}</a>
        </x-empty-state>
    @elseif ($requested && $step === 1)
        {{-- Waiting for the desk --}}
        <div class="card overflow-hidden">
            <div class="bg-forest-50 p-5 text-center sm:p-6">
                <span class="relative mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-ember-500 text-white">
                    <span class="absolute inset-0 animate-ping rounded-full bg-ember-400 opacity-40" aria-hidden="true"></span>
                    <x-heroicon-o-bell-alert class="relative h-7 w-7" />
                </span>
                <h2 class="mt-4 text-xl font-bold">{{ __('Đã gửi yêu cầu nhận phòng') }}</h2>
                <p class="mt-1 text-sm text-forest-900/70">{{ __('Lễ tân sẽ xác minh và giao chỗ cho bạn khi bạn đến (từ :time). Trang chuyến đi sẽ tự cập nhật.', ['time' => $checkIn]) }}</p>
            </div>
            <div class="p-5 sm:p-6">
                <x-stay.identity-qr :reservation="$reservation" />
                <dl class="mt-6 divide-y divide-forest-900/8 rounded-xl border border-forest-900/10 text-sm">
                    <div class="flex justify-between gap-3 px-4 py-2.5"><dt class="text-forest-900/60">{{ __('Khách đại diện') }}</dt><dd class="font-semibold">{{ $reservation->checkin_details['guest_name'] ?? $reservation->guest_name }}</dd></div>
                    <div class="flex justify-between gap-3 px-4 py-2.5"><dt class="text-forest-900/60">{{ __('Số khách') }}</dt><dd class="font-semibold">{{ $reservation->guests }}</dd></div>
                    @if ($reservation->checkin_details['arrival_time'] ?? null)
                        <div class="flex justify-between gap-3 px-4 py-2.5"><dt class="text-forest-900/60">{{ __('Giờ đến dự kiến') }}</dt><dd class="font-semibold">{{ $reservation->checkin_details['arrival_time'] }}</dd></div>
                    @endif
                    <div class="flex justify-between gap-3 px-4 py-2.5"><dt class="text-forest-900/60">{{ __('Còn phải thanh toán') }}</dt><dd class="font-semibold tabular-nums">{{ $folio->balance->format() }}</dd></div>
                </dl>
                <div class="mt-5 grid gap-2 sm:grid-cols-2">
                    <a href="{{ route('reservations.show', $reservation) }}" class="btn btn-primary w-full">{{ __('Về chuyến đi') }}</a>
                    <button type="button" wire:click="next" class="btn btn-secondary w-full">{{ __('Sửa thông tin') }}</button>
                </div>
            </div>
        </div>
    @elseif (! $open)
        <x-empty-state :title="__('Thủ tục trực tuyến chưa mở')" icon="heroicon-o-calendar-days">
            {{ __('Bạn có thể làm thủ tục nhận phòng trực tuyến từ ngày :date.', ['date' => $reservation->check_in->subDay()->format('d/m/Y')]) }}
        </x-empty-state>
    @else
        {{-- Progress --}}
        <div class="mb-4">
            <div class="flex items-center justify-between text-sm">
                <p class="font-semibold">{{ __('Bước :n/:total', ['n' => $step, 'total' => 6]) }} · {{ $labels[$step] }}</p>
                <a href="{{ route('reservations.show', $reservation) }}" class="text-forest-900/60 hover:underline">{{ __('Thoát') }}</a>
            </div>
            <div class="mt-2 grid grid-cols-6 gap-1" aria-hidden="true">
                @for ($i = 1; $i <= 6; $i++)
                    <span @class(['h-1.5 rounded-full', 'bg-ember-500' => $i <= $step, 'bg-forest-900/10' => $i > $step])></span>
                @endfor
            </div>
        </div>

        {{-- Not a <form>: step 5 embeds the payment component, which has its own form. --}}
        <div class="card p-5 sm:p-7">
            @switch($step)
                @case(1)
                    <h2 class="text-xl font-bold">{{ __('Kiểm tra thông tin đặt chỗ') }}</h2>
                    <div class="mt-4 rounded-xl border border-forest-900/10">
                        <div class="border-b border-forest-900/8 p-4">
                            <p class="text-xs text-forest-900/55">{{ __('Mã đặt chỗ') }}</p>
                            <p class="font-mono text-lg font-bold tracking-wider">{{ $reservation->code }}</p>
                        </div>
                        <dl class="grid grid-cols-2 gap-4 p-4 text-sm">
                            <div class="col-span-2"><dt class="text-forest-900/55">{{ __('Điểm đến') }}</dt><dd class="font-semibold">{{ $reservation->branch->name }}</dd></div>
                            <div class="col-span-2"><dt class="text-forest-900/55">{{ __('Chỗ ở') }}</dt><dd class="font-semibold">{{ $reservation->accommodationType->name }} × {{ $reservation->quantity }}@if ($reservation->units->isNotEmpty()) · {{ $reservation->units->pluck('name')->join(', ') }}@endif</dd></div>
                            <div><dt class="text-forest-900/55">{{ __('Nhận phòng') }}</dt><dd class="font-semibold">{{ vn_date($reservation->check_in, short: true) }} · {{ $checkIn }}</dd></div>
                            <div><dt class="text-forest-900/55">{{ __('Trả phòng') }}</dt><dd class="font-semibold">{{ vn_date($reservation->check_out, short: true) }} · {{ substr((string) $reservation->branch->check_out_time, 0, 5) }}</dd></div>
                        </dl>
                    </div>
                    @break

                @case(2)
                    <h2 class="text-xl font-bold">{{ __('Xác nhận thông tin khách đại diện') }}</h2>
                    <p class="mt-1 text-sm text-forest-900/60">{{ __('Lễ tân sẽ đối chiếu với giấy tờ tùy thân khi bạn đến.') }}</p>
                    <div class="mt-5 grid gap-4">
                        <div>
                            <label for="ci-name" class="field-label">{{ __('Họ và tên') }}</label>
                            <input id="ci-name" type="text" wire:model="guestName" autocomplete="name" class="field-input text-base" @error('guestName') aria-invalid="true" @enderror>
                            @error('guestName')<p class="field-error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="ci-phone" class="field-label">{{ __('Số điện thoại') }}</label>
                            <input id="ci-phone" type="tel" inputmode="tel" wire:model="guestPhone" autocomplete="tel" class="field-input text-base" @error('guestPhone') aria-invalid="true" @enderror>
                            @error('guestPhone')<p class="field-error">{{ $message }}</p>@enderror
                        </div>
                    </div>
                    @break

                @case(3)
                    <h2 class="text-xl font-bold">{{ __('Có bao nhiêu khách lưu trú?') }}</h2>
                    <div class="mt-6 flex items-center justify-center gap-6">
                        <button type="button" wire:click="decrementGuests" class="flex h-14 w-14 items-center justify-center rounded-full border-2 border-forest-900/15 text-forest-800 disabled:opacity-40" @disabled($guests <= 1) aria-label="{{ __('Bớt một khách') }}"><x-heroicon-m-minus class="h-6 w-6" /></button>
                        <span class="w-16 text-center text-5xl font-bold tabular-nums" aria-live="polite">{{ $guests }}</span>
                        <button type="button" wire:click="incrementGuests" class="flex h-14 w-14 items-center justify-center rounded-full border-2 border-forest-900/15 text-forest-800 disabled:opacity-40" @disabled($guests >= $capacity) aria-label="{{ __('Thêm một khách') }}"><x-heroicon-m-plus class="h-6 w-6" /></button>
                    </div>
                    <p class="mt-2 text-center text-sm text-forest-900/55">{{ __('Tối đa :n khách', ['n' => $capacity]) }}</p>
                    @error('guests')<p class="field-error text-center">{{ $message }}</p>@enderror
                    <div class="mt-6 grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="ci-arrival" class="field-label">{{ __('Giờ đến dự kiến') }} <span class="font-normal text-forest-900/50">({{ __('không bắt buộc') }})</span></label>
                            <input id="ci-arrival" type="time" wire:model="arrivalTime" class="field-input text-base">
                            @error('arrivalTime')<p class="field-error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="ci-note" class="field-label">{{ __('Ghi chú cho lễ tân') }}</label>
                            <input id="ci-note" type="text" wire:model="note" maxlength="300" class="field-input text-base" placeholder="{{ __('VD: đến bằng xe máy') }}">
                        </div>
                    </div>
                    @break

                @case(4)
                    <h2 class="text-xl font-bold">{{ __('Kiểm tra thanh toán') }}</h2>
                    <dl class="mt-4 divide-y divide-forest-900/8 rounded-xl border border-forest-900/10 text-sm">
                        <div class="flex justify-between gap-3 px-4 py-3"><dt class="text-forest-900/65">{{ __('Tổng tiền lưu trú') }}</dt><dd class="font-semibold tabular-nums">{{ $folio->total->format() }}</dd></div>
                        <div class="flex justify-between gap-3 px-4 py-3"><dt class="text-forest-900/65">{{ __('Đã thanh toán') }}</dt><dd class="font-semibold tabular-nums text-forest-700">{{ $folio->paid->format() }}</dd></div>
                        <div class="flex justify-between gap-3 px-4 py-3 text-base"><dt class="font-bold">{{ __('Còn phải thanh toán') }}</dt><dd @class(['font-bold tabular-nums', 'text-ember-600' => ! $folio->isSettled(), 'text-forest-700' => $folio->isSettled()])>{{ $folio->balance->format() }}</dd></div>
                    </dl>
                    <p class="mt-3 text-sm text-forest-900/65">{{ $folio->isSettled() ? __('Bạn đã thanh toán đủ — tuyệt vời!') : __('Bạn có thể thanh toán ngay ở bước sau hoặc thanh toán tại quầy.') }}</p>
                    @break

                @case(5)
                    <h2 class="text-xl font-bold">{{ __('Thanh toán số còn thiếu') }}</h2>
                    <p class="mt-1 mb-4 text-sm text-forest-900/60">{{ __('Không bắt buộc — bạn có thể bỏ qua và thanh toán tại quầy.') }}</p>
                    <livewire:stay.pay-balance :reservation="$reservation" :key="'ci-pay-'.$reservation->code" />
                    @break

                @case(6)
                    <h2 class="text-xl font-bold">{{ __('Gửi yêu cầu nhận phòng') }}</h2>
                    <dl class="mt-4 divide-y divide-forest-900/8 rounded-xl border border-forest-900/10 text-sm">
                        <div class="flex justify-between gap-3 px-4 py-2.5"><dt class="text-forest-900/60">{{ __('Khách đại diện') }}</dt><dd class="text-right font-semibold">{{ $guestName }} · {{ $guestPhone }}</dd></div>
                        <div class="flex justify-between gap-3 px-4 py-2.5"><dt class="text-forest-900/60">{{ __('Số khách') }}</dt><dd class="font-semibold">{{ $guests }}</dd></div>
                        <div class="flex justify-between gap-3 px-4 py-2.5"><dt class="text-forest-900/60">{{ __('Còn phải thanh toán') }}</dt><dd class="font-semibold tabular-nums">{{ $folio->balance->format() }}</dd></div>
                    </dl>
                    <label class="mt-4 flex cursor-pointer items-start gap-3 rounded-xl bg-ivory-100 p-4 text-sm">
                        <input type="checkbox" wire:model="confirmed" class="mt-0.5 h-5 w-5 rounded border-forest-900/30 text-forest-700">
                        <span>{{ __('Tôi xác nhận thông tin trên là chính xác và sẽ xuất trình giấy tờ tùy thân khi nhận phòng.') }}</span>
                    </label>
                    @error('confirmed')<p class="field-error">{{ __('Vui lòng xác nhận thông tin.') }}</p>@enderror
                    @error('submit')<p class="mt-3 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</p>@enderror
                    @break
            @endswitch

            {{-- Actions stay reachable above the keyboard and the bottom bar --}}
            <div class="sticky bottom-[calc(var(--bottom-nav-h)+0.5rem)] mt-6 flex gap-3 bg-white pt-2">
                @if ($step > 1)
                    <button type="button" wire:click="back" class="btn btn-secondary btn-lg">{{ __('Quay lại') }}</button>
                @endif
                <button type="button" wire:click="{{ $step === 6 ? 'submit' : 'next' }}" class="btn btn-accent btn-lg flex-1" wire:loading.attr="disabled">
                    @if ($step === 6) <x-heroicon-m-paper-airplane class="h-5 w-5" /> {{ __('Gửi yêu cầu nhận phòng') }}
                    @elseif ($step === 5 && ! $folio->isSettled()) {{ __('Bỏ qua, thanh toán tại quầy') }}
                    @else {{ __('Tiếp tục') }} <x-heroicon-m-arrow-right class="h-5 w-5" />
                    @endif
                </button>
            </div>
        </div>
    @endif
</div>
