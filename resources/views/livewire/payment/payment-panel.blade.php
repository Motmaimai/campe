@php
    $labels = [
        'Bank' => __('Ngân hàng'),
        'Bank name' => __('Ngân hàng'),
        'Account name' => __('Chủ tài khoản'),
        'Account number' => __('Số tài khoản'),
        'Amount' => __('Số tiền'),
        'Transfer content' => __('Nội dung chuyển khoản'),
    ];
    $copyable = ['Account number', 'Amount', 'Transfer content'];
    $deadline = $payment->expires_at;
@endphp
<div @if ($instruction?->confirmsAutomatically) wire:poll.5s="checkStatus" @elseif ($instruction) wire:poll.20s="checkStatus" @endif>
    @if ($error)
        <p class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ __($error) }}</p>
    @elseif ($instruction)
        <div class="overflow-hidden rounded-2xl border border-forest-900/10 bg-white">
            {{-- Title bar with deadline --}}
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-forest-900/10 bg-forest-50/70 px-5 py-3.5">
                <p class="flex items-center gap-2 font-semibold">
                    @if ($instruction->hasQrCode())
                        <x-heroicon-o-qr-code class="h-5 w-5 text-forest-700" /> {{ __('Thanh toán bằng VietQR') }}
                    @elseif ($instruction->requiresRedirect())
                        <x-heroicon-o-credit-card class="h-5 w-5 text-forest-700" /> {{ __('Thanh toán trực tuyến') }}
                    @else
                        <x-heroicon-o-building-library class="h-5 w-5 text-forest-700" /> {{ __('Chuyển khoản ngân hàng') }}
                    @endif
                </p>
                @if ($deadline)
                    <p x-data="countdown(@js($deadline->toIso8601String()))" class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold"
                       :class="expired ? 'bg-red-100 text-red-800' : (remaining < 300000 ? 'bg-ember-500/15 text-ember-600' : 'bg-white text-forest-800 ring-1 ring-forest-900/10')">
                        <x-heroicon-m-clock class="h-4 w-4" />
                        <span x-show="!expired">{{ __('Còn') }} <span x-text="label" class="tabular-nums">--:--</span></span>
                        <span x-show="expired" x-cloak>{{ __('Đã hết thời gian') }}</span>
                    </p>
                @endif
            </div>

            @if ($instruction->hasQrCode())
                <div class="grid gap-6 p-5 sm:p-6 md:grid-cols-[minmax(0,15rem)_minmax(0,1fr)] md:gap-8">
                    {{-- QR --}}
                    <div class="mx-auto w-full max-w-60 text-center" x-data="qrDownload(@js('VietQR-'.$payment->reference.'.png'))">
                        <div class="relative rounded-2xl border border-forest-900/10 bg-white p-3 shadow-(--shadow-soft)">
                            <span class="pointer-events-none absolute -top-px -left-px h-6 w-6 rounded-tl-2xl border-t-[3px] border-l-[3px] border-ember-500"></span>
                            <span class="pointer-events-none absolute -top-px -right-px h-6 w-6 rounded-tr-2xl border-t-[3px] border-r-[3px] border-ember-500"></span>
                            <span class="pointer-events-none absolute -bottom-px -left-px h-6 w-6 rounded-bl-2xl border-b-[3px] border-l-[3px] border-ember-500"></span>
                            <span class="pointer-events-none absolute -right-px -bottom-px h-6 w-6 rounded-br-2xl border-r-[3px] border-b-[3px] border-ember-500"></span>
                            <div class="aspect-square w-full [&>svg]:h-full [&>svg]:w-full" role="img" aria-label="{{ __('Mã VietQR thanh toán :amount', ['amount' => format_money($payment->amount)]) }}">{!! $qrSvg !!}</div>
                            <p class="mt-1 flex items-center justify-center gap-1.5 text-[0.7rem] font-semibold tracking-wide text-forest-900/55">
                                <span class="rounded bg-red-600 px-1 py-px text-[0.6rem] font-bold text-white">VIET<span class="text-amber-300">QR</span></span> napas 247
                            </p>
                        </div>
                        <p class="mt-3 text-xs text-forest-900/55">{{ __('Số tiền cần chuyển') }}</p>
                        <p class="text-2xl font-bold text-forest-950 tabular-nums">{{ format_money($payment->amount) }}</p>
                        <button type="button" @click="save" :disabled="busy" class="btn btn-primary mt-3 w-full md:w-auto">
                            <x-heroicon-m-arrow-down-tray class="h-4 w-4" /> {{ __('Tải ảnh mã QR') }}
                        </button>
                    </div>

                    {{-- Steps + details --}}
                    <div class="min-w-0">
                        <ol class="grid gap-2.5 text-sm">
                            @foreach ([
                                __('Mở ứng dụng ngân hàng hoặc ví điện tử, chọn "Quét mã QR".'),
                                __('Quét mã QR. Nếu đang dùng chính điện thoại này: tải ảnh mã QR, rồi chọn "Quét từ thư viện ảnh" trong ứng dụng.'),
                                __('Kiểm tra đúng số tiền và nội dung chuyển khoản, rồi xác nhận.'),
                            ] as $i => $step)
                                <li class="flex gap-3">
                                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-forest-800 text-xs font-bold text-ivory-50">{{ $i + 1 }}</span>
                                    <span class="pt-0.5 text-forest-900/80">{{ $step }}</span>
                                </li>
                            @endforeach
                        </ol>

                        <p class="mt-5 text-xs font-semibold tracking-wide text-forest-900/50 uppercase">{{ __('Hoặc chuyển khoản thủ công') }}</p>
                        <dl class="mt-2 divide-y divide-forest-900/8 rounded-xl border border-forest-900/10 text-sm">
                            @foreach ($instruction->details as $label => $value)
                                @php $copyValue = $label === 'Amount' ? (string) intdiv($payment->amountMoney()->minor, 100) : $value; @endphp
                                <div class="flex items-center justify-between gap-3 px-3.5 py-2.5" @if (in_array($label, $copyable, true)) x-data="copyable(@js($copyValue))" @endif>
                                    <dt class="shrink-0 text-forest-900/60">{{ $labels[$label] ?? __($label) }}</dt>
                                    <dd class="flex min-w-0 items-center gap-2">
                                        <span @class(['min-w-0 text-right font-semibold break-words', 'font-mono text-ember-600' => $label === 'Transfer content', 'tabular-nums' => $label !== 'Transfer content'])>{{ $value }}</span>
                                        @if (in_array($label, $copyable, true))
                                            <button type="button" @click="copy" class="-my-1 shrink-0 rounded-lg p-2.5 text-forest-700 hover:bg-forest-50 focus-visible:ring-2 focus-visible:ring-forest-600 focus-visible:outline-none"
                                                    :aria-label="copied ? @js(__('Đã sao chép')) : @js(__('Sao chép :label', ['label' => mb_strtolower($labels[$label] ?? $label)]))">
                                                <x-heroicon-m-check x-show="copied" x-cloak class="h-4 w-4 text-forest-600" />
                                                <x-heroicon-m-document-duplicate x-show="!copied" class="h-4 w-4" />
                                            </button>
                                        @endif
                                    </dd>
                                </div>
                            @endforeach
                        </dl>

                        <p class="mt-4 flex gap-2 rounded-xl bg-ember-500/8 px-3.5 py-2.5 text-xs leading-relaxed text-earth-700">
                            <x-heroicon-m-exclamation-triangle class="mt-px h-4 w-4 shrink-0 text-ember-500" />
                            <span>{{ $instruction->confirmsAutomatically
                                ? __('Giữ nguyên nội dung :ref và chuyển đúng số tiền. Sai nội dung hoặc số tiền, hệ thống không thể tự xác nhận.', ['ref' => $payment->reference])
                                : __('Giữ nguyên nội dung :ref và chuyển đúng số tiền để chúng tôi đối soát nhanh và chính xác.', ['ref' => $payment->reference]) }}</span>
                        </p>
                    </div>
                </div>
            @elseif ($instruction->requiresRedirect())
                <div class="p-5 sm:p-6">
                    <p class="text-sm text-forest-900/75">{{ __($instruction->summary) }}</p>
                    <a href="{{ route('payments.pay', $payment) }}" class="btn btn-accent mt-4">{{ __('Thanh toán :amount', ['amount' => format_money($payment->amount)]) }} <x-heroicon-m-arrow-right class="h-4 w-4" /></a>
                </div>
            @else
                <div class="p-5 sm:p-6">
                    <p class="text-sm text-forest-900/75">{{ __($instruction->summary) }}</p>
                    @if ($instruction->details)
                        <dl class="mt-4 divide-y divide-forest-900/8 rounded-xl border border-forest-900/10 text-sm">
                            @foreach ($instruction->details as $label => $value)
                                <div class="flex items-center justify-between gap-3 px-3.5 py-2.5" @if (in_array($label, $copyable, true)) x-data="copyable(@js($value))" @endif>
                                    <dt class="shrink-0 text-forest-900/60">{{ $labels[$label] ?? __($label) }}</dt>
                                    <dd class="flex min-w-0 items-center gap-2">
                                        <span class="truncate text-right font-semibold">{{ $value }}</span>
                                        @if (in_array($label, $copyable, true))
                                            <button type="button" @click="copy" class="-my-1 shrink-0 rounded-lg p-2.5 text-forest-700 hover:bg-forest-50" :aria-label="copied ? @js(__('Đã sao chép')) : @js(__('Sao chép'))">
                                                <x-heroicon-m-check x-show="copied" x-cloak class="h-4 w-4 text-forest-600" />
                                                <x-heroicon-m-document-duplicate x-show="!copied" class="h-4 w-4" />
                                            </button>
                                        @endif
                                    </dd>
                                </div>
                            @endforeach
                        </dl>
                    @endif
                </div>
            @endif

            {{-- Status footer --}}
            @if ($payment->customer_transfer_reported_at)
                <p class="border-t border-forest-900/10 bg-forest-50 px-5 py-4 text-sm text-forest-800" role="status">
                    <strong>{{ __('Đã gửi biên lai') }}</strong> · {{ __('Giao dịch đang chờ đối soát.') }}
                </p>
            @elseif ($payment->acceptsCustomerTransferProof())
                <form wire:submit="reportTransfer" class="space-y-3 border-t border-forest-900/10 px-5 py-4">
                    <div>
                        <label for="customer-transfer-proof-{{ $payment->reference }}" class="field-label">{{ __('Ảnh biên lai chuyển khoản') }}</label>
                        <input id="customer-transfer-proof-{{ $payment->reference }}" type="file" wire:model="customerProof" accept="image/jpeg,image/png,image/webp" class="field-input">
                        <p class="mt-1 text-xs text-forest-900/65">{{ __('JPG, PNG hoặc WebP, tối đa 8 MB.') }}</p>
                        @error('customerProof')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                    </div>
                    <span wire:loading wire:target="customerProof" class="text-sm">{{ __('Đang tải ảnh…') }}</span>
                    <button type="submit" wire:loading.attr="disabled" wire:target="customerProof,reportTransfer" class="btn btn-primary btn-sm">
                        {{ __('Tôi đã chuyển khoản · Gửi biên lai') }}
                    </button>
                </form>
            @endif
            <div class="flex items-center gap-2.5 border-t border-forest-900/10 bg-ivory-50 px-5 py-3 text-sm">
                @if ($instruction->confirmsAutomatically)
                    <span class="relative flex h-2.5 w-2.5 shrink-0"><span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-ember-400 opacity-75"></span><span class="relative inline-flex h-2.5 w-2.5 rounded-full bg-ember-500"></span></span>
                    <span class="text-forest-900/75">{{ __('Đang chờ thanh toán… Trang sẽ tự cập nhật ngay khi nhận được tiền.') }}</span>
                @else
                    <x-heroicon-m-information-circle class="h-4 w-4 shrink-0 text-forest-700" />
                    <span class="text-forest-900/75">{{ __('Chúng tôi xác nhận sau khi đối soát sao kê ngân hàng và gửi email cho bạn.') }}</span>
                @endif
            </div>
        </div>
    @endif
</div>
