{{--
    Check-in / check-out picker (Vietnamese, dd/mm). Plain forms: in-name / out-name.
    Livewire: wire-in / wire-out (property names, entangled live).
--}}
@props([
    'inName' => null,
    'outName' => null,
    'wireIn' => null,
    'wireOut' => null,
    'checkIn' => '',
    'checkOut' => '',
    'min' => null,
    'variant' => 'field',
    'label' => null,
    'placeholder' => null,
    'align' => 'left',
])
@php
    $search = $variant === 'search';
    $label ??= __('Ngày nhận – trả phòng');
    $placeholder ??= __('Chọn ngày');
    $min ??= now(config('campe.display_timezone'))->toDateString();
    $in = $wireIn ? "\$wire.entangle('{$wireIn}').live" : \Illuminate\Support\Js::from((string) $checkIn);
    $out = $wireOut ? "\$wire.entangle('{$wireOut}').live" : \Illuminate\Support\Js::from((string) $checkOut);
@endphp
<div x-data="dateRange({ checkIn: {{ $in }}, checkOut: {{ $out }}, min: @js($min), maxNights: {{ (int) config('campe.reservations.max_nights') }} })"
     @click.outside="close()" @keydown.escape.prevent.stop="close(true)"
     {{ $attributes->class(['relative']) }}>
    @if ($inName)<input type="hidden" name="{{ $inName }}" :value="checkIn">@endif
    @if ($outName)<input type="hidden" name="{{ $outName }}" :value="checkOut">@endif

    @unless ($search)
        <span class="field-label">{{ $label }}</span>
    @endunless

    <button type="button" x-ref="trigger" @click="toggle()" :aria-expanded="open.toString()" aria-haspopup="dialog" aria-label="{{ $label }}"
        @class([
            'flex w-full items-center gap-3 text-left transition',
            'rounded-xl px-4 py-2.5 hover:bg-forest-50' => $search,
            'field-input pr-3' => ! $search,
        ]) :class="open && '{{ $search ? 'bg-forest-50' : 'border-forest-600 ring-4 ring-forest-600/15' }}'">
        <x-heroicon-o-calendar-days class="h-5 w-5 shrink-0 text-ember-500" aria-hidden="true" />
        <span class="min-w-0 flex-1">
            @if ($search)
                <span class="block text-[0.7rem] font-semibold tracking-wide text-forest-900/55 uppercase">{{ __('Nhận phòng – Trả phòng') }}</span>
            @endif
            <span class="block truncate" :class="checkIn ? 'font-semibold text-forest-950' : 'text-forest-900/45'" x-text="summary || @js($placeholder)">{{ $placeholder }}</span>
        </span>
        <span x-show="nights > 0" x-cloak class="shrink-0 rounded-full bg-forest-50 px-2 py-0.5 text-xs font-semibold text-forest-700" x-text="nights + ' {{ __('đêm') }}'"></span>
    </button>

    <div x-show="open" x-cloak x-transition.opacity role="dialog" aria-label="{{ $label }}"
         @class(['absolute z-[75] mt-2 w-[min(42rem,calc(100vw-2rem))] rounded-2xl border border-forest-900/10 bg-white p-4 shadow-(--shadow-lift) sm:p-5', 'left-0' => $align === 'left', 'left-0 lg:right-0 lg:left-auto' => $align === 'right']) >
        <div class="flex items-center justify-between">
            <p class="text-sm font-semibold" x-text="picking === 'in' ? @js(__('Chọn ngày nhận phòng')) : @js(__('Chọn ngày trả phòng'))"></p>
            <div class="flex gap-1">
                <button type="button" @click="shift(-1)" :disabled="!canGoBack()" class="flex h-9 w-9 items-center justify-center rounded-full hover:bg-forest-50 disabled:opacity-30" aria-label="{{ __('Tháng trước') }}"><x-heroicon-m-chevron-left class="h-5 w-5" /></button>
                <button type="button" @click="shift(1)" class="flex h-9 w-9 items-center justify-center rounded-full hover:bg-forest-50" aria-label="{{ __('Tháng sau') }}"><x-heroicon-m-chevron-right class="h-5 w-5" /></button>
            </div>
        </div>

        <div class="mt-3 grid gap-6" :class="months.length > 1 ? 'md:grid-cols-2' : ''">
            <template x-for="offset in months" :key="offset">
                <div>
                    <p class="mb-2 text-center text-sm font-bold" x-text="monthTitle(offset)"></p>
                    <div class="grid grid-cols-7 text-center text-[0.7rem] font-semibold text-forest-900/50" aria-hidden="true">
                        <template x-for="w in weekdays" :key="w"><span class="py-1" x-text="w"></span></template>
                    </div>
                    <div class="grid grid-cols-7" role="grid">
                        <template x-for="cell in cells(offset)" :key="cell.key">
                            <div class="relative h-10" :class="!cell.blank && inRange(cell.key) && 'bg-forest-50'">
                                <template x-if="!cell.blank">
                                    <button type="button" :data-date="cell.key" @click="pick(cell.key)" @mouseenter="hover = cell.key" @keydown="onKey($event, cell.key)"
                                        :disabled="isDisabled(cell.key)" :aria-label="dayLabel(cell.key)"
                                        :aria-pressed="(isStart(cell.key) || isEnd(cell.key)).toString()"
                                        class="h-10 w-full rounded-full text-sm tabular-nums transition focus-visible:outline-2 focus-visible:outline-ember-500 disabled:cursor-not-allowed disabled:text-forest-900/25 disabled:line-through"
                                        :class="(isStart(cell.key) || isEnd(cell.key)) ? 'bg-forest-800 font-bold text-ivory-50' : 'hover:bg-forest-100'"
                                        x-text="cell.day"></button>
                                </template>
                            </div>
                        </template>
                    </div>
                </div>
            </template>
        </div>

        <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-forest-900/10 pt-3 text-sm">
            <p class="text-forest-900/65">
                <span x-show="nights > 0" x-text="nights + ' {{ __('đêm') }} · ' + summary"></span>
                <span x-show="nights === 0">{{ __('Ngày trả phòng không tính là một đêm. Tối đa :n đêm.', ['n' => (int) config('campe.reservations.max_nights')]) }}</span>
            </p>
            <div class="flex gap-2">
                <button type="button" @click="clear()" class="btn btn-ghost btn-sm">{{ __('Xóa ngày') }}</button>
                <button type="button" @click="close(true)" class="btn btn-primary btn-sm">{{ __('Xong') }}</button>
            </div>
        </div>
    </div>
</div>
