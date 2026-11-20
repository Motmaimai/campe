@props(['method', 'selected' => false, 'description' => null, 'recommended' => false, 'model' => 'paymentMethod'])
@php
    $icon = match ($method) {
        \App\Enums\Payment\PaymentMethod::PayAtBranch => 'heroicon-o-banknotes',
        \App\Enums\Payment\PaymentMethod::BankTransfer => 'heroicon-o-building-library',
        \App\Enums\Payment\PaymentMethod::VietQr => 'heroicon-o-qr-code',
        \App\Enums\Payment\PaymentMethod::Online => 'heroicon-o-credit-card',
        \App\Enums\Payment\PaymentMethod::ChargeToStay => 'heroicon-o-home-modern',
        \App\Enums\Payment\PaymentMethod::Cash => 'heroicon-o-banknotes',
    };
@endphp
<label @class([
    'relative flex cursor-pointer items-start gap-3.5 rounded-xl border-2 p-4 transition focus-within:ring-4 focus-within:ring-forest-600/15',
    'border-forest-700 bg-forest-50/60' => $selected,
    'border-forest-900/10 bg-white hover:border-forest-700/35' => ! $selected,
])>
    <input type="radio" wire:model.live="{{ $model }}" value="{{ $method->value }}" class="sr-only">
    <span @class(['mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full border-2', 'border-forest-700' => $selected, 'border-forest-900/25' => ! $selected])>
        @if ($selected)<span class="h-2.5 w-2.5 rounded-full bg-forest-700"></span>@endif
    </span>
    <span class="min-w-0 flex-1">
        <span class="flex flex-wrap items-center gap-2">
            <span class="font-semibold">{{ __($method->getLabel()) }}</span>
            @if ($recommended)
                <span class="rounded-full bg-ember-500 px-2 py-0.5 text-[0.65rem] font-bold text-white">{{ __('Khuyên dùng') }}</span>
            @endif
        </span>
        @if ($description)<span class="mt-0.5 block text-sm text-forest-900/65">{{ $description }}</span>@endif
        {{ $slot }}
    </span>
    <span @class(['flex h-10 w-10 shrink-0 items-center justify-center rounded-xl', 'bg-forest-700 text-ivory-50' => $selected, 'bg-forest-900/5 text-forest-800' => ! $selected])>
        <x-dynamic-component :component="$icon" class="h-5 w-5" />
    </span>
</label>
