{{--
    Discount-code box for Livewire checkouts. Expects the component to expose
    `promoInput`, `promoCode`, `applyPromo()` and `removePromo()`; $promotion is
    the server-computed App\Data\PromotionQuote (or null).
--}}
@props(['promotion' => null, 'applied' => ''])
@php($hasCode = filled($applied))
<div {{ $attributes->class(['rounded-xl border border-dashed border-forest-900/20 bg-ivory-50/60 p-3']) }} x-data="{ open: @js($hasCode || $errors->has('promoInput')) }">
    @if ($hasCode)
        <div class="flex items-center gap-2.5">
            <x-heroicon-m-ticket class="h-5 w-5 shrink-0 text-forest-600" aria-hidden="true" />
            <div class="min-w-0 flex-1">
                <p class="font-mono text-sm font-bold tracking-wide text-forest-800">{{ $applied }}</p>
                <p class="text-xs text-forest-900/60">{{ __('Đã áp dụng mã giảm giá') }}</p>
            </div>
            <button type="button" wire:click="removePromo" wire:loading.attr="disabled" wire:target="removePromo,applyPromo"
                class="inline-flex min-h-10 items-center rounded-full px-3 text-sm font-semibold text-forest-700 ring-1 ring-forest-900/15 hover:bg-forest-50 focus-visible:ring-2 focus-visible:ring-forest-700 focus-visible:outline-none">
                {{ __('Bỏ mã') }}
            </button>
        </div>
    @else
        <button type="button" x-show="!open" @click="open = true; $nextTick(() => $refs.promo.focus())"
            class="flex min-h-10 w-full items-center gap-2 text-left text-sm font-semibold text-forest-700 focus-visible:ring-2 focus-visible:ring-forest-700 focus-visible:outline-none">
            <x-heroicon-m-ticket class="h-5 w-5 shrink-0" aria-hidden="true" /> {{ __('Có mã giảm giá?') }}
        </button>
        <div x-show="open" x-cloak>
            <label for="promoInput" class="field-label">{{ __('Mã giảm giá') }}</label>
            <div class="flex gap-2">
                <input id="promoInput" x-ref="promo" type="text" wire:model="promoInput" wire:keydown.enter.prevent="applyPromo" maxlength="32"
                    autocomplete="off" autocapitalize="characters" spellcheck="false" enterkeyhint="done"
                    class="field-input min-w-0 flex-1 font-mono uppercase tracking-wider" placeholder="VD: CAMPE10"
                    @error('promoInput') aria-invalid="true" aria-describedby="promoInput-error" @enderror>
                <button type="button" wire:click="applyPromo" wire:loading.attr="disabled" wire:target="applyPromo" class="btn btn-primary shrink-0 px-4">
                    <span wire:loading.remove wire:target="applyPromo">{{ __('Áp dụng') }}</span>
                    <span wire:loading wire:target="applyPromo">{{ __('Đang kiểm tra…') }}</span>
                </button>
            </div>
            @error('promoInput')<p id="promoInput-error" class="field-error" role="alert">{{ $message }}</p>@enderror
        </div>
    @endif

    @if ($promotion && $promotion->applied !== [])
        <ul class="mt-2 grid gap-1 text-xs text-forest-700" aria-label="{{ __('Ưu đãi đang áp dụng') }}">
            @foreach ($promotion->applied as $entry)
                <li class="flex items-start gap-1.5">
                    <x-heroicon-m-sparkles class="mt-px h-4 w-4 shrink-0" aria-hidden="true" />
                    <span class="min-w-0 flex-1">{{ $entry->promotion->name }}@if ($entry->promotion->isAutomatic()) <span class="text-forest-900/50">· {{ __('tự áp dụng') }}</span>@endif</span>
                    <span class="tabular-nums">−{{ $entry->amount->format() }}</span>
                </li>
            @endforeach
        </ul>
    @endif
</div>
