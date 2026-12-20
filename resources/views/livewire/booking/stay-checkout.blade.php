@php
    use App\Enums\Payment\PaymentMethod;
    $duration = fn (int $minutes) => $minutes >= 60 ? __(':n giờ', ['n' => intdiv($minutes, 60)]) : __(':n phút', ['n' => $minutes]);
    $hold = fn (PaymentMethod $m) => $duration((int) ($holdMinutes[$m->value] ?? 30));
@endphp
<div>
    @if (! $type || ! $period)
        <x-empty-state :title="__('Hãy chọn chỗ nghỉ trước nhé')" icon="heroicon-o-calendar-days">
            {{ __($setupError ?? '') }} <a href="{{ route('branches.rooms', $branch) }}" class="font-semibold text-forest-700 underline">{{ __('Xem chỗ trống') }}</a>
        </x-empty-state>
    @else
        @php
            $selected = PaymentMethod::tryFrom($paymentMethod);
            $total = $grandTotal;
            $promoDiscount = $promotion?->discount;
            $checkInTime = $bookingRules['check_in_time'];
            $checkOutTime = $bookingRules['check_out_time'];
        @endphp
        <div class="grid grid-cols-1 gap-5 lg:grid-cols-12 lg:gap-8">
            <form wire:submit="confirm" data-analytics-event="booking_submitted" class="grid min-w-0 content-start gap-6 lg:col-span-7" novalidate>
                {{-- 1. Guest --}}
                <section class="card p-4 sm:p-7" aria-labelledby="guest-title">
                    <div class="flex items-start gap-3">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-forest-800 text-sm font-bold text-ivory-50">1</span>
                        <div>
                            <h2 id="guest-title" class="text-lg font-bold sm:text-xl">{{ __('Thông tin người đặt') }}</h2>
                            <p class="mt-0.5 text-sm text-forest-900/60">{{ __('Điểm đến dùng thông tin này để liên hệ và chuẩn bị đón bạn.') }}</p>
                        </div>
                    </div>
                    <div class="mt-6 grid gap-5 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <label for="guestName" class="field-label">{{ __('Họ và tên') }} <span class="text-red-700" aria-hidden="true">*</span></label>
                            <input id="guestName" type="text" wire:model.blur="guestName" autocomplete="name" class="field-input" placeholder="{{ __('VD: Nguyễn Văn An') }}" @error('guestName') aria-invalid="true" aria-describedby="guestName-error" @enderror>
                            @error('guestName')<p id="guestName-error" class="field-error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="guestPhone" class="field-label">{{ __('Số điện thoại') }} <span class="text-red-700" aria-hidden="true">*</span></label>
                            <input id="guestPhone" type="tel" inputmode="tel" wire:model.blur="guestPhone" autocomplete="tel" class="field-input" placeholder="09xx xxx xxx" @error('guestPhone') aria-invalid="true" aria-describedby="guestPhone-error" @enderror>
                            @error('guestPhone')<p id="guestPhone-error" class="field-error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="guestEmail" class="field-label">{{ __('Email') }} <span class="text-red-700" aria-hidden="true">*</span></label>
                            <input id="guestEmail" type="email" wire:model.blur="guestEmail" autocomplete="email" class="field-input" @error('guestEmail') aria-invalid="true" aria-describedby="guestEmail-error" @enderror>
                            @error('guestEmail')<p id="guestEmail-error" class="field-error">{{ $message }}</p>@else<p class="mt-1.5 text-xs text-forest-900/50">{{ __('Xác nhận đặt chỗ sẽ được gửi về email này.') }}</p>@enderror
                        </div>
                        <div class="sm:col-span-2" x-data="{ open: @js(filled($specialRequests)) }">
                            <button type="button" x-show="!open" @click="open = true; $nextTick(() => $refs.req.focus())" class="inline-flex items-center gap-1.5 text-sm font-semibold text-forest-700 hover:underline">
                                <x-heroicon-m-plus-circle class="h-4 w-4" /> {{ __('Thêm yêu cầu đặc biệt') }}
                            </button>
                            <div x-show="open" x-cloak>
                                <label for="specialRequests" class="field-label">{{ __('Yêu cầu đặc biệt') }} <span class="font-normal text-forest-900/50">({{ __('không bắt buộc') }})</span></label>
                                <textarea id="specialRequests" x-ref="req" wire:model.blur="specialRequests" rows="3" maxlength="1000" class="field-input" placeholder="{{ __('Giờ đến dự kiến, ăn chay, kỷ niệm ngày đặc biệt…') }}"></textarea>
                                <p class="mt-1.5 text-xs text-forest-900/50">{{ __('Điểm đến sẽ cố gắng đáp ứng, tùy tình hình thực tế.') }}</p>
                                @error('specialRequests')<p class="field-error">{{ $message }}</p>@enderror
                            </div>
                        </div>
                        @if ($referralOn)
                            <div class="sm:col-span-2" x-data="{ open: @js(filled($referralCode)) }">
                                <button type="button" x-show="!open" @click="open = true; $nextTick(() => $refs.ref.focus())" class="inline-flex items-center gap-1.5 text-sm font-semibold text-forest-700 hover:underline">
                                    <x-heroicon-m-ticket class="h-4 w-4" /> {{ __('Có mã giới thiệu của nhân viên Campe?') }}
                                </button>
                                <div x-show="open" x-cloak>
                                    <label for="referralCode" class="field-label">{{ __('Mã giới thiệu') }} <span class="font-normal text-forest-900/50">({{ __('không bắt buộc') }})</span></label>
                                    <input id="referralCode" x-ref="ref" type="text" wire:model.blur="referralCode" maxlength="16" autocomplete="off" autocapitalize="characters" spellcheck="false" class="field-input font-mono uppercase tracking-wider" placeholder="VD: K7M2QX9A" aria-describedby="referralCode-hint">
                                    <p id="referralCode-hint" @class(['mt-1.5 flex items-center gap-1 text-xs', 'text-forest-700' => $referralState === 'valid', 'text-earth-700' => $referralState === 'invalid', 'text-forest-900/50' => $referralState === null])>
                                        @if ($referralState === 'valid')
                                            <x-heroicon-m-check-circle class="h-4 w-4 shrink-0" /> {{ __('Mã hợp lệ — cảm ơn bạn đã đặt qua nhân viên của chúng tôi.') }}
                                        @elseif ($referralState === 'invalid')
                                            <x-heroicon-m-information-circle class="h-4 w-4 shrink-0" /> {{ __('Mã không đúng hoặc không áp dụng cho điểm đến này. Bạn vẫn đặt chỗ bình thường.') }}
                                        @else
                                            {{ __('Nếu một nhân viên giới thiệu bạn tới Campe, hãy nhập mã của họ. Giá của bạn không thay đổi.') }}
                                        @endif
                                    </p>
                                </div>
                            </div>
                        @endif
                    </div>
                </section>

                {{-- 2. Payment --}}
                <section class="card p-4 sm:p-7" aria-labelledby="payment-title">
                    <div class="flex items-start gap-3">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-forest-800 text-sm font-bold text-ivory-50">2</span>
                        <div>
                            <h2 id="payment-title" class="text-lg font-bold sm:text-xl">{{ __('Phương thức thanh toán') }}</h2>
                            <p class="mt-0.5 text-sm text-forest-900/60">{{ __('Giá được tính trên hệ thống của Campe; bạn chỉ thanh toán đúng số tiền hiển thị.') }}</p>
                        </div>
                    </div>
                    @if ($methods === [])
                        <p class="mt-5 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-800">{{ __('Đặt chỗ trực tuyến tạm thời gián đoạn. Vui lòng liên hệ điểm đến.') }}</p>
                    @else
                        <fieldset class="mt-5 grid gap-3">
                            <legend class="sr-only">{{ __('Phương thức thanh toán') }}</legend>
                            @foreach ($methods as $method)
                                <x-checkout.method-option :method="$method" :selected="$paymentMethod === $method->value" :recommended="$method === PaymentMethod::VietQr && count($methods) > 1"
                                    :description="match ($method) {
                                        PaymentMethod::PayAtBranch => __('Xác nhận ngay, thanh toán khi nhận chỗ.'),
                                        PaymentMethod::BankTransfer => __('Giữ chỗ :time trong lúc bạn chuyển khoản; xác nhận sau khi đối soát.', ['time' => $hold($method)]),
                                        PaymentMethod::VietQr => $autoConfirm[$method->value]
                                            ? __('Quét mã bằng ứng dụng ngân hàng bất kỳ, xác nhận tự động trong vài giây. Giữ chỗ :time.', ['time' => $hold($method)])
                                            : __('Quét mã bằng ứng dụng ngân hàng. Giữ chỗ :time, xác nhận sau khi đối soát.', ['time' => $hold($method)]),
                                        PaymentMethod::Online => __('Thanh toán bằng thẻ hoặc ví điện tử. Giữ chỗ :time.', ['time' => $hold($method)]),
                                    }">
                                    @if ($method === PaymentMethod::VietQr)
                                        <span class="mt-2 flex flex-wrap gap-1.5" aria-hidden="true">
                                            @foreach (['Vietcombank', 'MB Bank', 'Techcombank', 'BIDV', 'VietinBank'] as $bank)
                                                <span class="rounded-md border border-forest-900/10 bg-white px-1.5 py-0.5 text-[0.65rem] font-semibold text-forest-900/60">{{ $bank }}</span>
                                            @endforeach
                                            <span class="px-1 py-0.5 text-[0.65rem] text-forest-900/50">{{ __('+ mọi ngân hàng hỗ trợ VietQR') }}</span>
                                        </span>
                                    @endif
                                </x-checkout.method-option>
                            @endforeach
                        </fieldset>
                        @error('paymentMethod')<p class="field-error">{{ $message }}</p>@enderror
                    @endif
                </section>

                @error('booking')
                    <p class="flex gap-2 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert"><x-heroicon-m-exclamation-circle class="h-5 w-5 shrink-0" /> {{ __($message) }}</p>
                @enderror

                <p class="px-1 text-xs leading-relaxed text-forest-900/55">
                    {{ __('Bằng việc đặt chỗ, bạn đồng ý với') }} <a href="{{ route('policies') }}" class="font-semibold text-forest-700 underline" target="_blank">{{ __('chính sách đặt chỗ & hủy') }}</a> {{ __('của Campe.') }}
                    <a href="{{ route('branches.rooms', ['branch' => $branch, 'check_in' => $period->checkIn->toDateString(), 'check_out' => $period->checkOut->toDateString(), 'guests' => $guests]) }}" class="ml-1 font-semibold text-forest-700 hover:underline">{{ __('Đổi ngày / chỗ nghỉ') }}</a>
                </p>

                {{-- Submit: a bar pinned to the bottom edge on phones, a card from lg up. --}}
                <div class="card p-5 sm:p-7 max-lg:sticky max-lg:bottom-0 max-lg:z-30 max-lg:rounded-none max-lg:border-x-0 max-lg:border-b-0 max-lg:px-5! max-lg:pt-3! max-lg:pb-[calc(0.75rem+env(safe-area-inset-bottom))]! max-lg:shadow-[0_-10px_30px_-14px_rgb(20_40_30/0.35)] max-sm:-mx-5 sm:max-lg:-mx-8">
                    <div class="flex items-center justify-between gap-3 lg:gap-4">
                        <div class="min-w-0 shrink-0">
                            <p class="text-xs text-forest-900/60 lg:text-sm">{{ $selected?->requiresPrepayment() ? __('Cần thanh toán') : __('Tổng tiền (trả khi nhận chỗ)') }}</p>
                            <p class="text-xl font-bold tabular-nums lg:text-2xl">{{ $total?->format() }}</p>
                        </div>
                        <button type="submit" class="btn btn-accent btn-lg max-lg:min-w-0 max-lg:flex-1 max-lg:px-4" wire:loading.attr="disabled" wire:target="confirm" @disabled(! $check?->isBookable() || $methods === [])>
                            <span wire:loading.remove wire:target="confirm" class="inline-flex items-center gap-2">
                                @if ($selected === PaymentMethod::VietQr)<x-heroicon-m-qr-code class="h-5 w-5 shrink-0" /> <span class="sm:hidden">{{ __('Lấy mã QR') }}</span><span class="max-sm:hidden">{{ __('Đặt chỗ & lấy mã QR') }}</span>
                                @elseif ($selected?->requiresPrepayment()) <span class="sm:hidden">{{ __('Thanh toán') }}</span><span class="max-sm:hidden">{{ __('Đặt chỗ & thanh toán') }}</span> <x-heroicon-m-arrow-right class="h-5 w-5 shrink-0" />
                                @else <x-heroicon-m-check class="h-5 w-5 shrink-0" /> <span class="sm:hidden">{{ __('Đặt chỗ') }}</span><span class="max-sm:hidden">{{ __('Xác nhận đặt chỗ') }}</span>
                                @endif
                            </span>
                            <span wire:loading wire:target="confirm" class="inline-flex items-center gap-2">
                                <svg class="h-5 w-5 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".3" stroke-width="3"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                                {{ __('Đang giữ chỗ…') }}
                            </span>
                        </button>
                    </div>
                </div>
            </form>

            {{-- Summary --}}
            <aside class="min-w-0 max-lg:order-first lg:col-span-5" aria-labelledby="summary-title">
                <div class="card overflow-hidden lg:sticky lg:top-[calc(var(--site-header-h)+1rem)]">
                    <div class="hidden lg:block"><x-branch.stay-photos :stay="$type" :mood="\App\Support\Artwork::moodFor(null, $type->id)" :thumbnails="true" /></div>
                    <div class="p-4 sm:p-6">
                        @php $thumb = $type->photoUrls()[0] ?? null; @endphp
                        <div class="flex items-center gap-3.5">
                            @if ($thumb)
                                <img src="{{ $thumb }}" alt="" class="size-16 shrink-0 rounded-xl object-cover lg:hidden" loading="lazy" decoding="async">
                            @endif
                            <div class="min-w-0 flex-1">
                                <h2 id="summary-title" class="text-lg font-bold leading-snug lg:text-xl">{{ $type->name }}</h2>
                                <p class="mt-0.5 flex items-center gap-1 text-sm text-forest-900/65"><x-heroicon-m-map-pin class="h-4 w-4 shrink-0" /> <span class="truncate">{{ $branch->name }}</span></p>
                            </div>
                            <a href="{{ route('branches.rooms', ['branch' => $branch, 'check_in' => $period->checkIn->toDateString(), 'check_out' => $period->checkOut->toDateString(), 'guests' => $guests]) }}" class="inline-flex min-h-10 shrink-0 items-center rounded-full px-3 text-sm font-semibold text-forest-700 ring-1 ring-forest-900/15 lg:hidden">{{ __('Đổi') }}</a>
                        </div>

                        <div class="mt-4 grid grid-cols-2 overflow-hidden rounded-xl border border-forest-900/10 lg:mt-5">
                            <div class="p-3.5">
                                <p class="text-[0.7rem] font-semibold tracking-wide text-forest-900/50 uppercase">{{ __('Nhận chỗ') }}</p>
                                <p class="mt-0.5 text-sm font-bold">{{ vn_date($period->checkIn) }}</p>
                                <p class="text-xs text-forest-900/60">{{ __('Từ :time', ['time' => $checkInTime]) }}</p>
                            </div>
                            <div class="border-l border-forest-900/10 p-3.5">
                                <p class="text-[0.7rem] font-semibold tracking-wide text-forest-900/50 uppercase">{{ __('Trả chỗ') }}</p>
                                <p class="mt-0.5 text-sm font-bold">{{ vn_date($period->checkOut) }}</p>
                                <p class="text-xs text-forest-900/60">{{ __('Trước :time', ['time' => $checkOutTime]) }}</p>
                            </div>
                        </div>
                        <p class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm text-forest-900/75">
                            <span class="inline-flex items-center gap-1.5"><x-heroicon-o-moon class="h-4 w-4" /> {{ __(':n đêm', ['n' => $period->nights()]) }}</span>
                            <span class="inline-flex items-center gap-1.5"><x-heroicon-o-user-group class="h-4 w-4" /> {{ __(':n khách', ['n' => $guests]) }}</span>
                            <span class="inline-flex items-center gap-1.5"><x-icon.camp :name="$type->kind->value" class="h-4 w-4" /> {{ __(':n chỗ', ['n' => $check->unitsNeeded]) }}</span>
                        </p>

                        @if ($check->quote)
                            <div class="mt-4 border-t border-dashed border-forest-900/15 pt-3 lg:mt-5 lg:pt-4" x-data="{ all: false, open: window.matchMedia('(min-width: 1024px)').matches }">
                                <p class="text-sm font-semibold max-lg:hidden">{{ __('Chi tiết giá') }}</p>
                                <button type="button" @click="open = !open" :aria-expanded="open" aria-controls="price-nights" class="flex min-h-10 w-full items-center justify-between text-sm font-semibold lg:hidden">
                                    {{ __('Chi tiết giá') }}
                                    <x-heroicon-m-chevron-down class="h-5 w-5 text-forest-900/50 transition" ::class="open && 'rotate-180'" />
                                </button>
                                <div id="price-nights" x-show="open">
                                <table class="mt-2 w-full text-sm">
                                    <caption class="sr-only">{{ __('Giá theo từng đêm') }}</caption>
                                    <tbody>
                                        @foreach ($check->quote->nights as $i => $night)
                                            <tr @if ($i >= 4) x-show="all" x-cloak @endif>
                                                <td class="py-1 text-forest-900/75">
                                                    {{ vn_date($night['date'], short: true) }}
                                                    @if ($night['rate'])<span class="ml-1 rounded bg-ember-500/10 px-1.5 py-px text-[0.65rem] font-semibold text-ember-600">{{ $night['rate'] }}</span>@endif
                                                </td>
                                                <td class="py-1 text-right whitespace-nowrap tabular-nums">{{ $night['unit_price']->format() }}@if ($check->unitsNeeded > 1) <span class="text-forest-900/50">× {{ $check->unitsNeeded }}</span>@endif</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                                @if (count($check->quote->nights) > 4)
                                    <button type="button" @click="all = !all" class="mt-1 text-xs font-semibold text-forest-700 hover:underline" x-text="all ? @js(__('Thu gọn')) : @js(__('Xem tất cả :n đêm', ['n' => count($check->quote->nights)]))"></button>
                                @endif
                                </div>
                                <x-checkout.promo-code class="mt-3" :promotion="$promotion" :applied="$promoCode" />
                                <dl class="mt-3 grid gap-1 border-t border-forest-900/10 pt-3 text-sm" wire:loading.class="opacity-60" wire:target="applyPromo,removePromo">
                                    @if (! $check->quote->discount->isZero() || ($promoDiscount && ! $promoDiscount->isZero()))
                                        <div class="flex justify-between"><dt class="text-forest-900/65">{{ __('Tạm tính') }}</dt><dd class="tabular-nums">{{ $check->quote->subtotal->format() }}</dd></div>
                                        @unless ($check->quote->discount->isZero())
                                            <div class="flex justify-between text-forest-700"><dt>{{ __('Giảm giá') }}</dt><dd class="tabular-nums">−{{ $check->quote->discount->format() }}</dd></div>
                                        @endunless
                                        @if ($promoDiscount && ! $promoDiscount->isZero())
                                            <div class="flex justify-between text-forest-700"><dt>{{ __('Khuyến mãi') }}</dt><dd class="tabular-nums">−{{ $promoDiscount->format() }}</dd></div>
                                        @endif
                                    @endif
                                    <div class="flex items-baseline justify-between"><dt class="font-bold">{{ __('Tổng cộng') }}</dt><dd class="text-xl font-bold tabular-nums lg:text-2xl">{{ $grandTotal->format() }}</dd></div>
                                    @if ($deposit)
                                        <div class="flex justify-between"><dt>{{ __('Cọc để xác nhận') }}</dt><dd>{{ $deposit->format() }}</dd></div>
                                        <div class="flex justify-between"><dt>{{ __('Còn lại sau khi cọc') }}</dt><dd>{{ $grandTotal->minus($deposit)->format() }}</dd></div>
                                    @endif
                                </dl>
                            </div>
                        @endif

                        @unless ($check->isBookable())
                            <p class="mt-4 flex gap-2 rounded-xl bg-red-50 px-3 py-2.5 text-sm text-red-800" role="alert"><x-heroicon-m-exclamation-triangle class="h-5 w-5 shrink-0" /> {{ __('Rất tiếc, chỗ này vừa hết cho ngày bạn chọn.') }}</p>
                        @endunless

                        <ul class="mt-4 grid gap-2 rounded-xl bg-forest-50/70 p-3.5 text-sm text-forest-900/80 lg:mt-5 lg:p-4">
                            <li class="flex gap-2"><x-heroicon-m-check-circle class="h-5 w-5 shrink-0 text-forest-600" />
                                <span>
                                    {{ __('Miễn phí hủy trước giờ nhận chỗ :hours tiếng.', ['hours' => $bookingRules['cancellation_free_hours'] ?? $branch->free_cancellation_hours]) }}
                                    @if ($bookingRules['cancellation_percent'] !== null)
                                        {{ __('Sau mốc này, phí dự kiến là :percent% giá đặt chỗ. Cơ sở xác nhận khoản hoàn nếu có.', ['percent' => $bookingRules['cancellation_percent']]) }}
                                    @endif
                                </span>
                            </li>
                            <li class="flex gap-2"><x-heroicon-m-shield-check class="h-5 w-5 shrink-0 text-forest-600" /> {{ __('Chỗ được giữ riêng cho bạn ngay khi đặt — không lo trùng chỗ.') }}</li>
                            @if ($branch->phone)
                                <li class="flex gap-2"><x-heroicon-m-phone class="h-5 w-5 shrink-0 text-forest-600" /> {{ __('Cần hỗ trợ? Gọi :phone', ['phone' => $branch->phone]) }}</li>
                            @endif
                        </ul>
                    </div>
                </div>
            </aside>
        </div>
    @endif
</div>
