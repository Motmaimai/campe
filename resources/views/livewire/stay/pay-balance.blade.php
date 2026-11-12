<div>
    @if ($folio->isSettled())
        <p class="flex items-center gap-2 rounded-xl bg-forest-50 px-4 py-3 text-sm font-semibold text-forest-800"><x-heroicon-m-check-badge class="h-5 w-5" /> {{ __('Bạn đã thanh toán đủ. Cảm ơn bạn!') }}</p>
    @elseif ($payment)
        <livewire:payment.payment-panel :payment="$payment" :key="'bal-'.$payment->reference" />
        <button type="button" wire:click="change" class="mt-3 inline-flex items-center gap-1.5 text-sm font-semibold text-forest-700 hover:underline">
            <x-heroicon-m-pencil-square class="h-4 w-4" /> {{ __('Đổi số tiền thanh toán') }}
        </button>
    @elseif (! $method)
        <p class="rounded-xl bg-ivory-100 px-4 py-3 text-sm text-forest-900/75">{{ __('Bạn có thể thanh toán :amount tại quầy lễ tân khi nhận hoặc trả phòng.', ['amount' => $folio->balance->format()]) }}</p>
    @else
        <form wire:submit="start" class="grid gap-3">
            <div class="grid grid-cols-2 gap-2" role="radiogroup" aria-label="{{ __('Số tiền thanh toán') }}">
                <label @class(['cursor-pointer rounded-xl border-2 p-3 text-sm', 'border-forest-700 bg-forest-50/60' => $mode === 'full', 'border-forest-900/10' => $mode !== 'full'])>
                    <input type="radio" wire:model.live="mode" value="full" class="sr-only">
                    <span class="block text-xs text-forest-900/60">{{ __('Toàn bộ') }}</span>
                    <span class="block font-bold tabular-nums">{{ $folio->balance->format() }}</span>
                </label>
                <label @class(['cursor-pointer rounded-xl border-2 p-3 text-sm', 'border-forest-700 bg-forest-50/60' => $mode === 'partial', 'border-forest-900/10' => $mode !== 'partial'])>
                    <input type="radio" wire:model.live="mode" value="partial" class="sr-only">
                    <span class="block text-xs text-forest-900/60">{{ __('Một phần') }}</span>
                    <span class="block font-bold">{{ __('Tự nhập số tiền') }}</span>
                </label>
            </div>
            @if ($mode === 'partial')
                <div>
                    <label for="pay-amount" class="field-label">{{ __('Số tiền (₫)') }}</label>
                    <input id="pay-amount" type="text" inputmode="numeric" wire:model="amount" class="field-input text-lg font-semibold tabular-nums" placeholder="{{ __('VD: 500000') }}" autocomplete="off">
                    <p class="mt-1 text-xs text-forest-900/55">{{ __('Từ 10.000 ₫ đến :max.', ['max' => $folio->balance->format()]) }}</p>
                </div>
            @endif
            @error('amount')<p class="field-error" role="alert">{{ $message }}</p>@enderror
            <button type="submit" class="btn btn-accent btn-lg w-full" wire:loading.attr="disabled" wire:target="start">
                <x-heroicon-m-qr-code class="h-5 w-5" />
                <span wire:loading.remove wire:target="start">{{ $method === \App\Enums\Payment\PaymentMethod::VietQr ? __('Tạo mã VietQR thanh toán') : __('Thanh toán trực tuyến') }}</span>
                <span wire:loading wire:target="start">{{ __('Đang tạo mã…') }}</span>
            </button>
        </form>
    @endif
</div>
