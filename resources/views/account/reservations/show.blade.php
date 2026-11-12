@php
    use App\Enums\Reservation\ReservationStatus as RS;
    use App\Enums\Payment\PaymentMethod;
    use App\Enums\Payment\PaymentStatus;

    $branch = $reservation->branch;
    $type = $reservation->accommodationType;
    $status = $reservation->status;
    $balance = $reservation->balanceDueMoney();

    [$title, $tone, $icon, $message] = match ($status) {
        RS::PendingPayment => [__('Hoàn tất thanh toán'), 'ember', 'heroicon-o-clock',
            __('Chỗ của bạn đang được giữ đến :time. Sau thời điểm này, chỗ sẽ tự động được nhả cho khách khác.', ['time' => $reservation->hold_expires_at?->setTimezone($branch->timezone)->format('H:i').' '.vn_date($reservation->hold_expires_at?->setTimezone($branch->timezone))])],
        RS::Confirmed => [__('Đặt chỗ thành công!'), 'forest', 'heroicon-o-check-badge',
            $reservation->payment_method === PaymentMethod::PayAtBranch && ! $balance->isZero()
                ? __('Campe đã giữ chỗ cho bạn. Vui lòng thanh toán :amount khi nhận chỗ.', ['amount' => $balance->format()])
                : __('Đã nhận thanh toán. Hẹn gặp bạn ở :branch!', ['branch' => $branch->name])],
        RS::CheckedIn => [__('Chúc bạn có kỳ nghỉ vui vẻ'), 'forest', 'heroicon-o-fire', __('Bạn đã nhận chỗ. Cần gì cứ gọi đội ngũ tại điểm đến nhé.')],
        RS::CheckedOut => [__('Cảm ơn bạn đã ghé Campe'), 'forest', 'heroicon-o-heart', __('Hy vọng sớm gặp lại bạn trong một chuyến đi tiếp theo.')],
        RS::Cancelled => [__('Đặt chỗ đã hủy'), 'red', 'heroicon-o-x-circle', $reservation->cancellation_reason ? __('Lý do: :reason', ['reason' => $reservation->cancellation_reason]) : __('Đặt chỗ này đã được hủy.')],
        RS::Expired => [__('Đã hết thời gian giữ chỗ'), 'red', 'heroicon-o-clock', __('Chưa nhận được thanh toán đúng hạn nên chỗ đã được nhả. Bạn có thể đặt lại nếu còn chỗ trống.')],
        RS::NoShow => [__('Không nhận chỗ'), 'red', 'heroicon-o-user-minus', __('Đặt chỗ được ghi nhận là không đến nhận chỗ.')],
    };
    $step = match ($status) { RS::PendingPayment => 2, RS::Cancelled, RS::Expired, RS::NoShow => null, default => 3 };
    $toneClasses = [
        'ember' => ['ring' => 'border-ember-400/40 bg-ember-500/5', 'icon' => 'bg-ember-500 text-white'],
        'forest' => ['ring' => 'border-forest-700/20 bg-forest-50', 'icon' => 'bg-forest-700 text-ivory-50'],
        'red' => ['ring' => 'border-red-200 bg-red-50', 'icon' => 'bg-red-600 text-white'],
    ][$tone];
    $checkIn = substr((string) $branch->check_in_time, 0, 5);
    $checkOut = substr((string) $branch->check_out_time, 0, 5);
@endphp
<x-layouts.app :title="__('Đặt chỗ :code', ['code' => $reservation->code])" :noindex="true" header-variant="forest">
    <x-checkout.header :title="$step === 2 ? __('Thanh toán') : __('Đặt chỗ :code', ['code' => $reservation->code])"
                       :crumbs="[__('Chuyến đi của tôi') => route('reservations.index')]"
                       :steps="$step ? [__('Chọn chỗ'), __('Thông tin & thanh toán'), __('Hoàn tất')] : []" :current="$step ?? 0" />

    <div class="container-campe mt-4 grid gap-8 lg:grid-cols-12">
        <div class="grid min-w-0 content-start gap-6 lg:col-span-7">
            {{-- Status --}}
            <section @class(['rounded-(--radius-card) border p-5 sm:p-6', $toneClasses['ring']]) aria-labelledby="status-title">
                <div class="flex gap-4">
                    <span @class(['flex h-11 w-11 shrink-0 items-center justify-center rounded-full', $toneClasses['icon']])><x-dynamic-component :component="$icon" class="h-6 w-6" /></span>
                    <div class="min-w-0 flex-1">
                        <h2 id="status-title" class="text-xl font-bold">{{ $title }}</h2>
                        <p class="mt-1 text-sm text-forest-900/75">{{ $message }}</p>
                    </div>
                </div>
                <div class="mt-4 flex flex-wrap items-center gap-x-5 gap-y-2 border-t border-forest-900/10 pt-4 text-sm">
                    <span class="text-forest-900/60">{{ __('Mã đặt chỗ') }}</span>
                    <span x-data="copyable(@js($reservation->code))" class="inline-flex items-center gap-1.5">
                        <span class="font-mono text-base font-bold tracking-wider">{{ $reservation->code }}</span>
                        <button type="button" @click="copy" class="rounded-lg p-1 text-forest-700 hover:bg-white/70" :aria-label="copied ? @js(__('Đã sao chép')) : @js(__('Sao chép mã đặt chỗ'))">
                            <x-heroicon-m-check x-show="copied" x-cloak class="h-4 w-4" /><x-heroicon-m-document-duplicate x-show="!copied" class="h-4 w-4" />
                        </button>
                    </span>
                    <x-status-pill :status="$status" class="ml-auto" />
                </div>
            </section>

            {{-- Payment --}}
            @if ($status === RS::PendingPayment)
                <section aria-labelledby="pay-title">
                    <h2 id="pay-title" class="sr-only">{{ __('Thanh toán') }}</h2>
                    @if ($pendingPayment)
                        <livewire:payment.payment-panel :payment="$pendingPayment" />
                    @else
                        <div class="card p-6">
                            <p class="text-sm text-forest-900/75">{{ __('Lần thanh toán trước chưa thành công. Bạn có thể thử lại trong thời gian giữ chỗ.') }}</p>
                            <form method="POST" action="{{ route('reservations.pay', $reservation) }}" class="mt-4">
                                @csrf
                                <input type="hidden" name="method" value="{{ $reservation->payment_method->value }}">
                                <button class="btn btn-accent"><x-heroicon-m-arrow-path class="h-4 w-4" /> {{ __('Thử thanh toán lại') }}</button>
                            </form>
                        </div>
                    @endif
                </section>
            @endif

            {{-- Stay --}}
            <section class="card overflow-hidden" aria-labelledby="stay-title">
                <div class="flex gap-4 border-b border-forest-900/8 p-5 sm:p-6">
                    <div class="h-20 w-28 shrink-0 overflow-hidden rounded-xl bg-forest-100 sm:h-24 sm:w-36">
                        @if ($type->cover_image_path)
                            <img src="{{ Storage::disk('public')->url($type->cover_image_path) }}" alt="" class="h-full w-full object-cover">
                        @else
                            <x-art.landscape :seed="$type->id + 40" :mood="\App\Support\Artwork::moodFor(null, $type->id)" />
                        @endif
                    </div>
                    <div class="min-w-0">
                        <p class="eyebrow">{{ __($type->kind->getLabel()) }}</p>
                        <h2 id="stay-title" class="mt-1 text-lg font-bold">{{ $type->name }} <span class="font-normal text-forest-900/60">× {{ $reservation->quantity }}</span></h2>
                        <a href="{{ route('branches.show', $branch) }}" class="mt-0.5 inline-flex items-center gap-1 text-sm text-forest-700 hover:underline"><x-heroicon-m-map-pin class="h-4 w-4" /> {{ $branch->name }}</a>
                    </div>
                </div>

                <div class="grid grid-cols-2 divide-x divide-forest-900/8 border-b border-forest-900/8">
                    <div class="p-5 sm:p-6">
                        <p class="text-xs font-semibold tracking-wide text-forest-900/50 uppercase">{{ __('Nhận chỗ') }}</p>
                        <p class="mt-1 font-bold">{{ vn_date($reservation->check_in) }}</p>
                        <p class="text-sm text-forest-900/60">{{ __('Từ :time', ['time' => $checkIn]) }}</p>
                    </div>
                    <div class="p-5 sm:p-6">
                        <p class="text-xs font-semibold tracking-wide text-forest-900/50 uppercase">{{ __('Trả chỗ') }}</p>
                        <p class="mt-1 font-bold">{{ vn_date($reservation->check_out) }}</p>
                        <p class="text-sm text-forest-900/60">{{ __('Trước :time', ['time' => $checkOut]) }}</p>
                    </div>
                </div>

                <dl class="grid grid-cols-2 gap-x-6 gap-y-4 p-5 text-sm sm:grid-cols-3 sm:p-6">
                    <div><dt class="text-forest-900/55">{{ __('Thời gian') }}</dt><dd class="font-semibold">{{ __(':n đêm', ['n' => $reservation->nights]) }}</dd></div>
                    <div><dt class="text-forest-900/55">{{ __('Số khách') }}</dt><dd class="font-semibold">{{ __(':n khách', ['n' => $reservation->guests]) }}</dd></div>
                    <div><dt class="text-forest-900/55">{{ __('Số chỗ') }}</dt><dd class="font-semibold">{{ $reservation->units->isNotEmpty() ? $reservation->units->pluck('name')->join(', ') : $reservation->quantity }}</dd></div>
                    <div class="col-span-2 sm:col-span-3 border-t border-forest-900/8 pt-4">
                        <dt class="text-forest-900/55">{{ __('Khách đặt') }}</dt>
                        <dd class="mt-0.5 font-semibold">{{ $reservation->guest_name }}</dd>
                        <dd class="text-forest-900/70">{{ $reservation->guest_phone }} · {{ $reservation->guest_email }}</dd>
                    </div>
                    @if ($reservation->special_requests)
                        <div class="col-span-2 sm:col-span-3">
                            <dt class="text-forest-900/55">{{ __('Yêu cầu đặc biệt') }}</dt>
                            <dd class="mt-0.5 whitespace-pre-line text-forest-900/80">{{ $reservation->special_requests }}</dd>
                        </div>
                    @endif
                </dl>
            </section>

            @if ($canReview)
                <section class="card p-6 sm:p-8" aria-labelledby="review-title">
                    <h2 id="review-title" class="text-xl font-bold">{{ __('Kỳ nghỉ của bạn thế nào?') }}</h2>
                    <form method="POST" action="{{ route('reservations.review', $reservation) }}" class="mt-5 grid gap-4">
                        @csrf
                        <fieldset>
                            <legend class="field-label">{{ __('Đánh giá') }}</legend>
                            <div class="flex flex-wrap gap-2">
                                @for ($i = 1; $i <= 5; $i++)
                                    <label class="chip cursor-pointer has-[:checked]:border-ember-500 has-[:checked]:bg-ember-500 has-[:checked]:text-white"><input type="radio" name="rating" value="{{ $i }}" class="sr-only" @checked(old('rating') == $i) required>{{ $i }} ★</label>
                                @endfor
                            </div>
                            @error('rating')<p class="field-error">{{ $message }}</p>@enderror
                        </fieldset>
                        <x-field name="title" :label="__('Tiêu đề (không bắt buộc)')" maxlength="120" />
                        <div>
                            <label for="body" class="field-label">{{ __('Cảm nhận của bạn') }}</label>
                            <textarea id="body" name="body" rows="4" minlength="20" maxlength="2000" class="field-input" required>{{ old('body') }}</textarea>
                            @error('body')<p class="field-error">{{ $message }}</p>@enderror
                        </div>
                        <button class="btn btn-primary justify-self-start">{{ __('Gửi đánh giá') }}</button>
                    </form>
                </section>
            @elseif ($reservation->review)
                <p class="card p-6 text-sm">{{ __('Cảm ơn bạn đã đánh giá (:status).', ['status' => mb_strtolower(__($reservation->review->status->getLabel()))]) }}</p>
            @endif

            @if ($canCancel)
                <section class="card p-6" x-data="{ open: false }" aria-labelledby="cancel-title">
                    <h2 id="cancel-title" class="font-bold">{{ __('Cần hủy đặt chỗ?') }}</h2>
                    <p class="mt-1 text-sm text-forest-900/70">{{ $branch->cancellation_policy ?: __('Miễn phí hủy trước giờ nhận chỗ :hours tiếng.', ['hours' => $branch->free_cancellation_hours]) }}</p>
                    <button type="button" @click="open = true" x-show="!open" class="btn btn-ghost btn-sm mt-3 text-red-700 hover:bg-red-50">{{ __('Hủy đặt chỗ') }}</button>
                    <form x-show="open" x-cloak method="POST" action="{{ route('reservations.cancel', $reservation) }}" class="mt-4 grid gap-3">
                        @csrf
                        <label for="reason" class="field-label">{{ __('Lý do (không bắt buộc)') }}</label>
                        <input id="reason" name="reason" maxlength="255" class="field-input">
                        <div class="flex flex-wrap gap-2">
                            <button class="btn btn-sm bg-red-700 text-white hover:bg-red-800">{{ __('Xác nhận hủy') }}</button>
                            <button type="button" @click="open = false" class="btn btn-ghost btn-sm">{{ __('Giữ đặt chỗ') }}</button>
                        </div>
                    </form>
                </section>
            @endif
        </div>

        {{-- Receipt --}}
        <aside class="min-w-0 lg:col-span-5" aria-labelledby="receipt-title">
            <div class="card overflow-hidden lg:sticky lg:top-[calc(var(--site-header-h)+1rem)]">
                <div class="border-b border-dashed border-forest-900/15 bg-forest-50/60 px-6 py-4">
                    <h2 id="receipt-title" class="font-bold">{{ __('Chi tiết thanh toán') }}</h2>
                    <p class="text-xs text-forest-900/55">{{ __('Đặt lúc :time', ['time' => $reservation->created_at->setTimezone($branch->timezone)->format('H:i d/m/Y')]) }}</p>
                </div>
                <div class="px-6 py-5">
                    <table class="w-full text-sm">
                        <caption class="sr-only">{{ __('Giá theo từng đêm') }}</caption>
                        <tbody>
                            @foreach ($reservation->nightsBreakdown as $night)
                                <tr>
                                    <td class="py-1.5 text-forest-900/75">{{ vn_date($night->date, short: true) }} <span class="text-forest-900/45">× {{ $night->quantity }}</span></td>
                                    <td class="py-1.5 text-right tabular-nums">{{ format_money(\App\Support\Money::of($night->unit_price)->times($night->quantity)) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <dl class="mt-3 grid gap-1.5 border-t border-forest-900/10 pt-3 text-sm">
                        @if ((float) $reservation->discount_total > 0)
                            <div class="flex justify-between"><dt class="text-forest-900/65">{{ __('Giảm giá') }}</dt><dd class="tabular-nums text-forest-700">−{{ format_money($reservation->discount_total) }}</dd></div>
                        @endif
                        <div class="flex items-baseline justify-between"><dt class="font-bold">{{ __('Tổng cộng') }}</dt><dd class="text-xl font-bold tabular-nums">{{ format_money($reservation->total) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-forest-900/65">{{ __('Đã thanh toán') }}</dt><dd class="tabular-nums">{{ $reservation->paidMoney()->format() }}</dd></div>
                        @unless ($balance->isZero() || in_array($status, [RS::Cancelled, RS::Expired], true))
                            <div class="flex justify-between font-semibold text-ember-600"><dt>{{ __('Còn lại') }}</dt><dd class="tabular-nums">{{ $balance->format() }}</dd></div>
                        @endunless
                    </dl>

                    <div class="mt-5 rounded-xl bg-ivory-100 px-4 py-3 text-sm">
                        <p class="flex items-center justify-between gap-3">
                            <span class="text-forest-900/65">{{ __('Phương thức') }}</span>
                            <span class="font-semibold">{{ __($reservation->payment_method->getLabel()) }}</span>
                        </p>
                        @if ($reservation->payments->isNotEmpty())
                            <ul class="mt-2 grid gap-1.5 border-t border-forest-900/10 pt-2">
                                @foreach ($reservation->payments as $payment)
                                    <li class="flex items-center justify-between gap-3 text-xs">
                                        <span class="font-mono">{{ $payment->reference }}</span>
                                        <span class="flex items-center gap-2"><span class="tabular-nums text-forest-900/60">{{ format_money($payment->amount) }}</span><x-status-pill :status="$payment->status" /></span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>
                <div class="border-t border-forest-900/8 px-6 py-4 text-sm">
                    <p class="font-semibold">{{ $branch->name }}</p>
                    <p class="mt-0.5 text-forest-900/65">{{ $branch->address }}, {{ $branch->province->name }}</p>
                    @if ($branch->phone)
                        <a href="tel:{{ preg_replace('/[^0-9+]/', '', $branch->phone) }}" class="mt-2 inline-flex items-center gap-1.5 font-semibold text-forest-700 hover:underline"><x-heroicon-m-phone class="h-4 w-4" /> {{ $branch->phone }}</a>
                    @endif
                </div>
            </div>
        </aside>
    </div>
</x-layouts.app>
