{{-- Guest count popover with steppers. Plain forms: `name`. Livewire: wire:model (x-modelable). --}}
@props(['name' => null, 'value' => 2, 'min' => 1, 'max' => 20, 'variant' => 'field', 'label' => null])
@php $search = $variant === 'search'; $label ??= __('Số khách'); @endphp
<div x-data="guestPicker(@js(['value' => (int) $value, 'min' => $min, 'max' => $max]))" x-modelable="value"
     {{ $attributes->whereStartsWith('wire:model') }}
     @click.outside="open = false" @keydown.escape.prevent.stop="open = false; $refs.button.focus()"
     {{ $attributes->whereDoesntStartWith('wire:model')->class(['relative']) }}>
    @if ($name)
        <input type="hidden" name="{{ $name }}" :value="value">
    @endif
    @unless ($search)
        <span class="field-label">{{ $label }}</span>
    @endunless
    <button type="button" x-ref="button" @click="open = !open" :aria-expanded="open.toString()" aria-haspopup="dialog" aria-label="{{ $label }}"
        @class([
            'flex w-full items-center gap-3 text-left transition',
            'rounded-xl px-4 py-2.5 hover:bg-forest-50' => $search,
            'field-input pr-3' => ! $search,
        ]) :class="open && 'bg-forest-50'">
        <x-heroicon-o-users class="h-5 w-5 shrink-0 text-ember-500" aria-hidden="true" />
        <span class="min-w-0 flex-1">
            @if ($search)<span class="block text-[0.7rem] font-semibold tracking-wide text-forest-900/55 uppercase">{{ $label }}</span>@endif
            <span class="block font-semibold" x-text="value + ' {{ __('khách') }}'">{{ $value }} {{ __('khách') }}</span>
        </span>
        <x-heroicon-m-chevron-down class="h-4 w-4 shrink-0 text-forest-900/50" aria-hidden="true" />
    </button>
    <div x-show="open" x-cloak x-transition.opacity role="dialog" aria-label="{{ $label }}"
         class="absolute right-0 z-[70] mt-2 w-72 rounded-2xl border border-forest-900/10 bg-white p-5 shadow-(--shadow-lift)">
        <div class="flex items-center justify-between gap-4">
            <div>
                <p class="font-semibold">{{ __('Khách') }}</p>
                <p class="text-xs text-forest-900/55">{{ __('Bao gồm cả trẻ em') }}</p>
            </div>
            <div class="flex items-center gap-3">
                <button type="button" @click="dec()" :disabled="value <= min" class="flex h-9 w-9 items-center justify-center rounded-full border border-forest-900/20 hover:border-forest-700 disabled:opacity-30" aria-label="{{ __('Bớt một khách') }}"><x-heroicon-m-minus class="h-4 w-4" /></button>
                <span class="w-6 text-center text-lg font-semibold tabular-nums" x-text="value" aria-live="polite"></span>
                <button type="button" @click="inc()" :disabled="value >= max" class="flex h-9 w-9 items-center justify-center rounded-full border border-forest-900/20 hover:border-forest-700 disabled:opacity-30" aria-label="{{ __('Thêm một khách') }}"><x-heroicon-m-plus class="h-4 w-4" /></button>
            </div>
        </div>
        <button type="button" @click="open = false; $refs.button.focus()" class="btn btn-primary btn-sm mt-5 w-full">{{ __('Xong') }}</button>
    </div>
</div>
