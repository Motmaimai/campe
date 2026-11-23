@php
    use App\Enums\Order\OrderType;
    use App\Enums\Payment\PaymentMethod;
    $selectedType = OrderType::tryFrom($type);
    $selectedMethod = PaymentMethod::tryFrom($paymentMethod);
@endphp
<div>
    @if ($cart->isEmpty())
        <x-empty-state :title="__('Giỏ hàng của bạn đang trống')" icon="heroicon-o-shopping-bag">
            <a href="{{ $menuUrl }}" class="font-semibold text-forest-700 underline">{{ __('Quay lại thực đơn') }}</a>
        </x-empty-state>
    @else
        <div class="grid gap-8 lg:grid-cols-12">
            <form wire:submit="placeOrder" class="grid min-w-0 content-start gap-6 lg:col-span-7" novalidate>
                {{-- 1. How --}}
                <section class="card p-5 sm:p-7" aria-labelledby="type-title">
                    <div class="flex items-start gap-3">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-forest-800 text-sm font-bold text-ivory-50">1</span>
                        <h2 id="type-title" class="pt-0.5 text-xl font-bold">{{ __('Bạn muốn nhận món thế nào?') }}</h2>
                    </div>
                    @if ($qrLabel)
                        <p class="mt-4 rounded-xl bg-forest-50 px-4 py-3 font-semibold">{{ $qrLabel }}</p>
                    @else
                    <fieldset @class(["mt-5 grid gap-3", "sm:grid-cols-3" => count($types) === 3, "sm:grid-cols-2" => count($types) === 2])>
                        <legend class="sr-only">{{ __('Hình thức nhận món') }}</legend>
                        @foreach ($types as $orderType)
                            @php $on = $type === $orderType->value; @endphp
                            <label @class(['relative flex cursor-pointer flex-col gap-2 rounded-xl border-2 p-4 text-sm transition focus-within:ring-4 focus-within:ring-forest-600/15', 'border-forest-700 bg-forest-50/60' => $on, 'border-forest-900/10 hover:border-forest-700/35' => ! $on])>
                                <input type="radio" wire:model.live="type" value="{{ $orderType->value }}" class="sr-only">
                                <span @class(['flex h-10 w-10 items-center justify-center rounded-xl', 'bg-forest-700 text-ivory-50' => $on, 'bg-forest-900/5 text-forest-800' => ! $on])>
                                    @switch($orderType)
                                        @case(OrderType::Pickup) <x-heroicon-o-shopping-bag class="h-5 w-5" /> @break
                                        @case(OrderType::DineIn) <x-icon.camp name="coffee" class="h-5 w-5" /> @break
                                        @case(OrderType::SiteDelivery) <x-icon.camp name="tent_pitch" class="h-5 w-5" /> @break
                                    @endswitch
                                </span>
                                <span class="font-semibold">{{ __($orderType->getLabel()) }}</span>
                                <span class="text-xs text-forest-900/60">
                                    @switch($orderType)
                                        @case(OrderType::Pickup) {{ __('Nhận tại quầy khi món sẵn sàng.') }} @break
                                        @case(OrderType::DineIn) {{ __('Phục vụ tận bàn của bạn.') }} @break
                                        @case(OrderType::SiteDelivery) {{ __('Mang tới tận lều hoặc nhà gỗ.') }} @break
                                    @endswitch
                                </span>
                                @if ($on)<x-heroicon-s-check-circle class="absolute top-3 right-3 h-5 w-5 text-forest-700" />@endif
                            </label>
                        @endforeach
                    </fieldset>
                    @error('type')<p class="field-error">{{ $message }}</p>@enderror
                    @if ($selectedType?->requiresLocation())
                        <div class="mt-5">
                            <label for="location" class="field-label">{{ $selectedType === OrderType::DineIn ? __('Số bàn') : __('Tên/số lều hoặc nhà gỗ') }} <span class="text-red-700" aria-hidden="true">*</span></label>
                            <input id="location" type="text" wire:model.blur="location" maxlength="120" class="field-input" placeholder="{{ $selectedType === OrderType::DineIn ? __('VD: Bàn 5') : __('VD: Lều chuông số 3') }}" @error('location') aria-invalid="true" @enderror>
                            @error('location')<p class="field-error">{{ $message }}</p>@enderror
                        </div>
                    @endif
                    @endif
                </section>

                {{-- 2. Contact --}}
                <section class="card p-5 sm:p-7" aria-labelledby="contact-title">
                    <div class="flex items-start gap-3">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-forest-800 text-sm font-bold text-ivory-50">2</span>
                        <h2 id="contact-title" class="pt-0.5 text-xl font-bold">{{ $qrToken && ! auth()->check() ? __('Tên và ghi chú cho quầy') : __('Thông tin liên hệ') }}</h2>
                    </div>
                    <div class="mt-5 grid gap-5 sm:grid-cols-2">
                        <div>
                            <label for="name" class="field-label">{{ __('Họ và tên') }} @if ($qrToken && ! auth()->check()) <span class="font-normal">({{ __('không bắt buộc') }})</span> @else <span class="text-red-700" aria-hidden="true">*</span> @endif</label>
                            <input id="name" type="text" wire:model.blur="name" autocomplete="name" class="field-input" @error('name') aria-invalid="true" @enderror>
                            @error('name')<p class="field-error">{{ $message }}</p>@enderror
                        </div>
                        @unless ($qrToken && ! auth()->check())
                        <div>
                            <label for="phone" class="field-label">{{ __('Số điện thoại') }} <span class="font-normal text-forest-900/65">({{ __('không bắt buộc') }})</span></label>
                            <input id="phone" type="tel" inputmode="tel" wire:model.blur="phone" autocomplete="tel" class="field-input" @error('phone') aria-invalid="true" @enderror>
                            @error('phone')<p class="field-error">{{ $message }}</p>@enderror
                        </div>
                        @endunless
                        <div class="sm:col-span-2">
                            <label for="notes" class="field-label">{{ __('Ghi chú cho quầy') }} <span class="font-normal text-forest-900/50">({{ __('không bắt buộc') }})</span></label>
                            <textarea id="notes" wire:model.blur="notes" rows="2" maxlength="500" class="field-input" placeholder="{{ __('VD: ít đá, mang ra sau 15 phút…') }}"></textarea>
                        </div>
                    </div>
                </section>

                {{-- 3. Payment --}}
                <section class="card p-5 sm:p-7" aria-labelledby="payment-title">
                    <div class="flex items-start gap-3">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-forest-800 text-sm font-bold text-ivory-50">3</span>
                        <h2 id="payment-title" class="pt-0.5 text-xl font-bold">{{ __('Phương thức thanh toán') }}</h2>
                    </div>
                    @if ($methods === [])
                        <p class="mt-5 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-800">{{ __('Gọi món trực tuyến tạm thời gián đoạn. Vui lòng gọi món tại quầy.') }}</p>
                    @else
                        <fieldset class="mt-5 grid gap-3">
                            <legend class="sr-only">{{ __('Phương thức thanh toán') }}</legend>
                            @foreach ($methods as $method)
                                <x-checkout.method-option :method="$method" :selected="$paymentMethod === $method->value" :recommended="$method === PaymentMethod::VietQr && count($methods) > 1"
                                    :description="match ($method) {
                                        PaymentMethod::PayAtBranch => __('Thanh toán tiền mặt hoặc chuyển khoản tại quầy khi nhận món.'),
                                        PaymentMethod::Cash => __('Thanh toán tiền mặt cho nhân viên khi nhận món.'),
                                        PaymentMethod::ChargeToStay => __('Ghi vào hóa đơn lưu trú :code — thanh toán một lần khi trả phòng.', ['code' => $stay?->code]),
                                        PaymentMethod::VietQr => $autoConfirm[$method->value]
                                            ? __('Quét mã bằng ứng dụng ngân hàng, xác nhận tự động. Đơn được gửi tới quầy ngay khi nhận tiền.')
                                            : __('Quét mã bằng ứng dụng ngân hàng và chuyển trong :n phút. Quầy xác nhận khi nhận được tiền rồi bắt đầu pha chế.', ['n' => $windows[$method->value]]),
                                        default => __('Thanh toán trong :n phút để gửi đơn tới quầy.', ['n' => $windows[$method->value]]),
                                    }" />
                            @endforeach
                        </fieldset>
                        @error('paymentMethod')<p class="field-error">{{ $message }}</p>@enderror
                    @endif
                </section>

                @error('order')
                    <p class="flex gap-2 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
                        <x-heroicon-m-exclamation-circle class="h-5 w-5 shrink-0" />
                        <span>{{ __($message) }} <a href="{{ $menuUrl }}" class="font-semibold underline">{{ __('Kiểm tra lại giỏ hàng') }}</a></span>
                    </p>
                @enderror

                <div class="card flex flex-wrap items-center justify-between gap-4 p-5 sm:p-7">
                    <div>
                        <p class="text-sm text-forest-900/60">{{ $selectedMethod === PaymentMethod::ChargeToStay ? __('Ghi vào hóa đơn lưu trú') : ($selectedMethod?->requiresPrepayment() ? __('Cần thanh toán') : __('Thanh toán khi nhận món')) }}</p>
                        <p class="text-2xl font-bold tabular-nums">{{ $cart->total->format() }}</p>
                    </div>
                    <button type="submit" class="btn btn-accent btn-lg w-full sm:w-auto" wire:loading.attr="disabled" wire:target="placeOrder" @disabled($cart->hasProblems() || $methods === [])>
                        <span wire:loading.remove wire:target="placeOrder" class="inline-flex items-center gap-2">
                            @if ($selectedMethod === PaymentMethod::VietQr)<x-heroicon-m-qr-code class="h-5 w-5" /> {{ __('Đặt món & lấy mã QR') }}
                            @else <x-heroicon-m-check class="h-5 w-5" /> {{ __('Đặt món') }}
                            @endif
                        </span>
                        <span wire:loading wire:target="placeOrder">{{ __('Đang gửi đơn…') }}</span>
                    </button>
                </div>
            </form>

            {{-- Order summary --}}
            <aside class="min-w-0 lg:col-span-5" aria-labelledby="summary-title">
                <div class="card overflow-hidden lg:sticky lg:top-[calc(var(--site-header-h)+1rem)]">
                    <div class="flex items-center justify-between gap-3 border-b border-dashed border-forest-900/15 bg-forest-50/60 px-5 py-4 sm:px-6">
                        <div class="min-w-0">
                            <h2 id="summary-title" class="font-bold">{{ __('Đơn của bạn') }}</h2>
                            <p class="truncate text-xs text-forest-900/60">{{ $branch->name }}</p>
                        </div>
                        <span class="shrink-0 rounded-full bg-white px-2.5 py-1 text-xs font-semibold ring-1 ring-forest-900/10">{{ __(':n món', ['n' => $cart->itemCount()]) }}</span>
                    </div>
                    <ul class="divide-y divide-forest-900/8 px-5 sm:px-6">
                        @foreach ($cart->lines as $line)
                            <li class="flex gap-3 py-3.5 text-sm">
                                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-forest-900/5 text-xs font-bold">{{ $line->line->quantity }}×</span>
                                <span class="min-w-0 flex-1">
                                    <span class="block font-semibold">{{ $line->product->name }}</span>
                                    <span class="block text-xs text-forest-900/60">{{ $line->variant->name }}@if ($line->options->isNotEmpty()) · {{ $line->options->pluck('name')->join(', ') }}@endif</span>
                                    @if ($line->line->note)<span class="mt-0.5 block text-xs text-earth-600 italic">“{{ $line->line->note }}”</span>@endif
                                </span>
                                <span class="shrink-0 font-medium tabular-nums">{{ $line->lineTotal->format() }}</span>
                            </li>
                        @endforeach
                        @foreach ($cart->problems as $problem)
                            <li class="flex gap-2 py-3 text-sm text-red-700"><x-heroicon-m-exclamation-triangle class="h-5 w-5 shrink-0" /> {{ __($problem) }}</li>
                        @endforeach
                    </ul>
                    <dl class="grid gap-1.5 border-t border-forest-900/10 px-5 py-4 text-sm sm:px-6">
                        @unless ($cart->discount->isZero())
                            <div class="flex justify-between"><dt class="text-forest-900/65">{{ __('Tạm tính') }}</dt><dd class="tabular-nums">{{ $cart->subtotal->format() }}</dd></div>
                            <div class="flex justify-between text-forest-700"><dt>{{ __('Giảm giá') }}</dt><dd class="tabular-nums">−{{ $cart->discount->format() }}</dd></div>
                        @endunless
                        <div class="flex items-baseline justify-between"><dt class="font-bold">{{ __('Tổng cộng') }}</dt><dd class="text-2xl font-bold tabular-nums">{{ $cart->total->format() }}</dd></div>
                        @unless ($cart->includedTax->isZero())
                            <div class="flex justify-between text-xs text-forest-900/50"><dt>{{ __('Đã gồm VAT') }}</dt><dd class="tabular-nums">{{ $cart->includedTax->format() }}</dd></div>
                        @endunless
                    </dl>
                    <div class="border-t border-forest-900/8 px-5 py-3 sm:px-6">
                        <a href="{{ $menuUrl }}" class="inline-flex items-center gap-1.5 text-sm font-semibold text-forest-700 hover:underline"><x-heroicon-m-pencil-square class="h-4 w-4" /> {{ __('Sửa món trong giỏ') }}</a>
                    </div>
                </div>
            </aside>
        </div>
    @endif
</div>
