@php
    use App\Enums\Reservation\ReservationStatus as RS;
    use App\Enums\Reservation\StayPhase;
    use App\Enums\Payment\PaymentStatus;

    $branch = $reservation->branch;
    $type = $reservation->accommodationType;
    $tz = $branch->timezone;
    $checkInTime = substr((string) $branch->check_in_time, 0, 5);
    $checkOutTime = substr((string) $branch->check_out_time, 0, 5);
    $at = fn ($ts) => $ts?->setTimezone($tz)->format('H:i d/m');

    [$headline, $message, $icon, $tone] = match ($phase) {
        StayPhase::AwaitingPayment => [__('Hoàn tất thanh toán để giữ chỗ'), __('Chỗ được giữ đến :time. Sau thời điểm này chỗ sẽ tự động được nhả.', ['time' => $at($reservation->hold_expires_at)]), 'heroicon-o-clock', 'ember'],
        StayPhase::Upcoming => [__('Đặt chỗ đã được xác nhận'), $reservation->onlineCheckInOpen() || $reservation->checkin_requested_at
            ? __('Bạn có thể làm thủ tục nhận phòng trực tuyến ngay bây giờ.')
            : __('Thủ tục nhận phòng trực tuyến mở từ :date.', ['date' => $reservation->check_in->subDay()->format('d/m')]), 'heroicon-o-check-badge', 'forest'],
        StayPhase::AwaitingCheckIn => [$reservation->checkin_requested_at ? __('Đã gửi yêu cầu nhận phòng') : __('Hôm nay bạn nhận phòng'), $reservation->checkin_requested_at
            ? __('Đưa mã QR nhận diện cho lễ tân khi đến để nhận phòng nhanh.')
            : __('Nhận phòng từ :time. Làm thủ tục trực tuyến để tiết kiệm thời gian tại quầy.', ['time' => $checkInTime]), 'heroicon-o-key', 'ember'],
        StayPhase::InHouse => [__('Chúc bạn có kỳ nghỉ vui vẻ!'), __('Gọi đồ uống ghi vào hóa đơn lưu trú, trả phòng trước :time ngày :date.', ['time' => $checkOutTime, 'date' => $reservation->check_out->format('d/m')]), 'heroicon-o-fire', 'forest'],
        StayPhase::AwaitingCheckOut => [$reservation->checkout_requested_at ? __('Đang chờ lễ tân xác nhận trả phòng') : __('Hôm nay là ngày trả phòng'), $folio->isSettled()
            ? __('Bạn đã thanh toán đủ. Lễ tân sẽ xác nhận sau khi kiểm tra phòng.')
            : __('Còn :amount cần thanh toán trước khi trả phòng.', ['amount' => $folio->balance->format()]), 'heroicon-o-arrow-right-start-on-rectangle', 'ember'],
        StayPhase::Completed => [__('Cảm ơn bạn đã ghé Campe'), __('Chuyến đi đã hoàn tất. Hóa đơn luôn sẵn sàng để bạn tải về.'), 'heroicon-o-heart', 'forest'],
        StayPhase::Cancelled => [__('Đặt chỗ không còn hiệu lực'), $reservation->cancellation_reason ? __('Lý do: :reason', ['reason' => $reservation->cancellation_reason]) : __($reservation->status->getLabel()), 'heroicon-o-x-circle', 'red'],
    };
    $toneBox = ['ember' => 'border-ember-400/40 bg-ember-500/5', 'forest' => 'border-forest-700/20 bg-forest-50', 'red' => 'border-red-200 bg-red-50'][$tone];
    $toneIcon = ['ember' => 'bg-ember-500 text-white', 'forest' => 'bg-forest-700 text-ivory-50', 'red' => 'bg-red-600 text-white'][$tone];

    // Primary action for the sticky bar (mobile) and the summary card (desktop).
    $primary = match (true) {
        $phase === StayPhase::AwaitingPayment => ['label' => __('Thanh toán'), 'href' => '#thanh-toan', 'icon' => 'heroicon-m-qr-code'],
        in_array($phase, [StayPhase::Upcoming, StayPhase::AwaitingCheckIn], true) && ($reservation->onlineCheckInOpen() || $reservation->checkin_requested_at) => ['label' => $reservation->checkin_requested_at ? __('QR nhận phòng') : __('Nhận phòng trực tuyến'), 'href' => route('reservations.checkin', $reservation), 'icon' => 'heroicon-m-key'],
        in_array($phase, [StayPhase::InHouse, StayPhase::AwaitingCheckOut], true) => ['label' => __('Trả phòng'), 'href' => route('reservations.checkout', $reservation), 'icon' => 'heroicon-m-arrow-right-start-on-rectangle'],
        $phase === StayPhase::Completed => ['label' => __('Tải hóa đơn'), 'href' => route('invoices.show', ['stay', $reservation->code, 'download' => 1]), 'icon' => 'heroicon-m-arrow-down-tray'],
        $canPayBalance => ['label' => __('Thanh toán'), 'href' => '#thanh-toan', 'icon' => 'heroicon-m-qr-code'],
        default => null,
    };
    $secondary = $canOrder ? ['label' => __('Gọi đồ uống'), 'href' => route('branches.menu', $branch), 'icon' => 'heroicon-m-shopping-bag'] : null;

    $timeline = [
        ['label' => __('Đặt chỗ'), 'at' => $reservation->created_at, 'done' => true],
        ['label' => __('Xác nhận'), 'at' => $reservation->confirmed_at, 'done' => $reservation->confirmed_at !== null],
        ['label' => __('Yêu cầu nhận phòng'), 'at' => $reservation->checkin_requested_at, 'done' => $reservation->checkin_requested_at !== null, 'optional' => true],
        ['label' => __('Nhận phòng'), 'at' => $reservation->checked_in_at, 'done' => $reservation->checked_in_at !== null, 'hint' => vn_date($reservation->check_in, short: true).' · '.$checkInTime],
        ['label' => __('Trả phòng'), 'at' => $reservation->checked_out_at, 'done' => $reservation->checked_out_at !== null, 'hint' => vn_date($reservation->check_out, short: true).' · '.$checkOutTime],
    ];
@endphp
<x-layouts.app :title="__('Chuyến đi :code', ['code' => $reservation->code])" :noindex="true" header-variant="forest">
    <x-checkout.header :title="$branch->name" :crumbs="[__('Chuyến đi của tôi') => route('reservations.index')]">
        <x-slot:lead>
            <span class="inline-flex flex-wrap items-center gap-2">
                <span class="font-mono font-bold tracking-wider text-white">{{ $reservation->code }}</span>
                <span class="rounded-full bg-ivory-50/15 px-2.5 py-0.5 text-xs font-semibold text-white ring-1 ring-ivory-50/25">{{ $phase->getLabel() }}</span>
            </span>
        </x-slot:lead>
    </x-checkout.header>

    <div class="container-campe mt-4 grid gap-6 lg:grid-cols-12 lg:gap-8">
        <div class="grid min-w-0 content-start gap-5 lg:col-span-7">
            {{-- 1. Status --}}
            <section @class(['rounded-(--radius-card) border p-5', $toneBox]) aria-labelledby="status-title">
                <div class="flex gap-4">
                    <span @class(['flex h-11 w-11 shrink-0 items-center justify-center rounded-full', $toneIcon])><x-dynamic-component :component="$icon" class="h-6 w-6" /></span>
                    <div class="min-w-0">
                        <h2 id="status-title" class="text-lg font-bold">{{ $headline }}</h2>
                        <p class="mt-0.5 text-sm text-forest-900/75">{{ $message }}</p>
                    </div>
                </div>
                <div class="mt-4 flex flex-wrap items-center gap-2">
                    <span x-data="copyable(@js($reservation->code))" class="inline-flex items-center gap-1.5 rounded-full bg-white px-3 py-1.5 text-sm ring-1 ring-forest-900/10">
                        <span class="text-forest-900/60">{{ __('Mã') }}</span>
                        <span class="font-mono font-bold tracking-wider">{{ $reservation->code }}</span>
                        <button type="button" @click="copy" class="rounded p-0.5 text-forest-700" :aria-label="copied ? @js(__('Đã sao chép')) : @js(__('Sao chép mã đặt chỗ'))"><x-heroicon-m-check x-show="copied" x-cloak class="h-4 w-4" /><x-heroicon-m-document-duplicate x-show="!copied" class="h-4 w-4" /></button>
                    </span>
                    @if ($primary)
                        <a href="{{ $primary['href'] }}" class="btn btn-accent btn-sm hidden lg:inline-flex"><x-dynamic-component :component="$primary['icon']" class="h-4 w-4" /> {{ $primary['label'] }}</a>
                    @endif
                    @if ($secondary)
                        <a href="{{ $secondary['href'] }}" class="btn btn-secondary btn-sm hidden lg:inline-flex"><x-dynamic-component :component="$secondary['icon']" class="h-4 w-4" /> {{ $secondary['label'] }}</a>
                    @endif
                </div>
            </section>

            {{-- Pending booking payment (hold) --}}
            @if ($phase === StayPhase::AwaitingPayment)
                <section id="thanh-toan" class="scroll-mt-28" aria-label="{{ __('Thanh toán') }}">
                    @if ($pendingPayment)
                        <livewire:payment.payment-panel :payment="$pendingPayment" />
                    @else
                        <div class="card p-5">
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

            {{-- 2. Timeline --}}
            @if ($phase !== StayPhase::Cancelled)
                <section class="card p-5" aria-labelledby="timeline-title">
                    <h2 id="timeline-title" class="font-bold">{{ __('Hành trình lưu trú') }}</h2>
                    <ol class="mt-4">
                        @foreach ($timeline as $i => $stepItem)
                            @continue(($stepItem['optional'] ?? false) && ! $stepItem['done'])
                            <li class="relative flex gap-3 pb-4 last:pb-0">
                                @unless ($loop->last)<span @class(['absolute top-6 left-[0.6875rem] h-[calc(100%-1rem)] w-0.5', 'bg-forest-600' => $stepItem['done'], 'bg-forest-900/10' => ! $stepItem['done']]) aria-hidden="true"></span>@endunless
                                <span @class(['relative z-10 flex h-6 w-6 shrink-0 items-center justify-center rounded-full', 'bg-forest-700 text-ivory-50' => $stepItem['done'], 'bg-white ring-2 ring-forest-900/15' => ! $stepItem['done']])>
                                    @if ($stepItem['done'])<x-heroicon-m-check class="h-4 w-4" />@endif
                                </span>
                                <div class="-mt-0.5 min-w-0">
                                    <p @class(['text-sm font-semibold', 'text-forest-900/50' => ! $stepItem['done']])>{{ $stepItem['label'] }}</p>
                                    <p class="text-xs text-forest-900/55">{{ $stepItem['done'] && $stepItem['at'] ? $at($stepItem['at']) : ($stepItem['hint'] ?? '') }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </section>
            @endif

            {{-- 3. Branch & unit --}}
            <section class="card overflow-hidden" aria-labelledby="stay-title">
                <div class="flex gap-4 p-5">
                    <div class="h-20 w-24 shrink-0 overflow-hidden rounded-xl bg-forest-100 sm:w-32">
                        @if ($type->cover_image_path)
                            <img src="{{ Storage::disk('public')->url($type->cover_image_path) }}" alt="" loading="lazy" class="h-full w-full object-cover">
                        @else
                            <x-art.landscape :seed="$type->id + 40" :mood="\App\Support\Artwork::moodFor(null, $type->id)" />
                        @endif
                    </div>
                    <div class="min-w-0">
                        <p class="eyebrow">{{ $type->kind->getLabel() }}</p>
                        <h2 id="stay-title" class="mt-0.5 font-bold">{{ $type->name }} <span class="font-normal text-forest-900/55">× {{ $reservation->quantity }}</span></h2>
                        @if ($reservation->units->isNotEmpty())
                            <p class="mt-0.5 text-sm font-semibold text-ember-600">{{ __('Chỗ của bạn: :units', ['units' => $reservation->units->pluck('name')->join(', ')]) }}</p>
                        @endif
                        <a href="{{ route('branches.show', $branch) }}" class="mt-0.5 inline-flex items-center gap-1 text-sm text-forest-700 hover:underline"><x-heroicon-m-map-pin class="h-4 w-4" /> {{ $branch->name }}</a>
                    </div>
                </div>
                <div class="grid grid-cols-2 border-t border-forest-900/8 text-sm">
                    <div class="p-4"><p class="text-xs text-forest-900/55">{{ __('Nhận phòng') }}</p><p class="font-bold">{{ vn_date($reservation->check_in, short: true) }}</p><p class="text-xs text-forest-900/60">{{ __('Từ :time', ['time' => $checkInTime]) }}</p></div>
                    <div class="border-l border-forest-900/8 p-4"><p class="text-xs text-forest-900/55">{{ __('Trả phòng') }}</p><p class="font-bold">{{ vn_date($reservation->check_out, short: true) }}</p><p class="text-xs text-forest-900/60">{{ __('Trước :time', ['time' => $checkOutTime]) }}</p></div>
                </div>
                <dl class="grid grid-cols-2 gap-4 border-t border-forest-900/8 p-4 text-sm sm:grid-cols-3">
                    <div><dt class="text-xs text-forest-900/55">{{ __('Thời gian') }}</dt><dd class="font-semibold">{{ __(':n đêm', ['n' => $reservation->nights]) }}</dd></div>
                    <div><dt class="text-xs text-forest-900/55">{{ __('Số khách') }}</dt><dd class="font-semibold">{{ $reservation->guests }}</dd></div>
                    <div class="col-span-2 sm:col-span-1"><dt class="text-xs text-forest-900/55">{{ __('Khách đặt') }}</dt><dd class="font-semibold">{{ $reservation->guest_name }}</dd><dd class="text-xs text-forest-900/60">{{ $reservation->guest_phone }}</dd></div>
                </dl>
                @if ($branch->phone)
                    <div class="flex gap-2 border-t border-forest-900/8 p-4">
                        <a href="tel:{{ preg_replace('/[^0-9+]/', '', $branch->phone) }}" class="btn btn-secondary btn-sm flex-1"><x-heroicon-m-phone class="h-4 w-4" /> {{ __('Gọi lễ tân') }}</a>
                        @if ($dir = $branch->directionsUrl())<a href="{{ $dir }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm flex-1"><x-heroicon-m-map class="h-4 w-4" /> {{ __('Chỉ đường') }}</a>@endif
                    </div>
                @endif
            </section>

            {{-- 4. Orders --}}
            @if ($reservation->orders->isNotEmpty() || $canOrder)
                <section class="card p-5" aria-labelledby="orders-title">
                    <div class="flex items-center justify-between gap-3">
                        <h2 id="orders-title" class="font-bold">{{ __('Đồ uống & món ăn') }}</h2>
                        @if ($canOrder)<a href="{{ route('branches.menu', $branch) }}" class="btn btn-accent btn-sm"><x-heroicon-m-plus class="h-4 w-4" /> {{ __('Gọi món') }}</a>@endif
                    </div>
                    @if ($reservation->orders->isEmpty())
                        <p class="mt-3 text-sm text-forest-900/60">{{ __('Gọi món trên điện thoại và chọn "Ghi vào hóa đơn lưu trú" — thanh toán một lần khi trả phòng.') }}</p>
                    @else
                        <ul class="mt-3 divide-y divide-forest-900/8">
                            @foreach ($reservation->orders as $order)
                                <li>
                                    <a href="{{ route('orders.show', $order) }}" class="flex items-center justify-between gap-3 py-3 text-sm">
                                        <span class="min-w-0">
                                            <span class="block font-semibold">{{ $order->code }} · {{ $order->items->sum('quantity') }} {{ __('món') }}</span>
                                            <span class="block truncate text-xs text-forest-900/60">{{ $order->items->pluck('product_name')->join(', ') }}</span>
                                        </span>
                                        <span class="flex shrink-0 flex-col items-end gap-1">
                                            <span class="font-semibold tabular-nums">{{ format_money($order->total) }}</span>
                                            <x-status-pill :status="$order->status" />
                                        </span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endif

            {{-- 5. Payment --}}
            @if ($phase !== StayPhase::AwaitingPayment && $phase !== StayPhase::Cancelled)
                <section id="thanh-toan" class="card scroll-mt-28 p-5" aria-labelledby="pay-title">
                    <h2 id="pay-title" class="font-bold">{{ __('Thanh toán') }}</h2>
                    <dl class="mt-3 grid gap-1.5 text-sm">
                        <div class="flex justify-between"><dt class="text-forest-900/65">{{ __('Tiền phòng') }}</dt><dd class="tabular-nums">{{ $folio->roomTotal->format() }}</dd></div>
                        @unless ($folio->ordersTotal->isZero())<div class="flex justify-between"><dt class="text-forest-900/65">{{ __('Đồ uống ghi vào lưu trú') }}</dt><dd class="tabular-nums">{{ $folio->ordersTotal->format() }}</dd></div>@endunless
                        @unless ($folio->chargesTotal->isZero())<div class="flex justify-between"><dt class="text-forest-900/65">{{ __('Phụ phí / dịch vụ') }}</dt><dd class="tabular-nums">{{ $folio->chargesTotal->format() }}</dd></div>@endunless
                        @unless ($folio->discountsTotal->isZero())<div class="flex justify-between text-forest-700"><dt>{{ __('Giảm giá') }}</dt><dd class="tabular-nums">−{{ $folio->discountsTotal->format() }}</dd></div>@endunless
                        <div class="flex justify-between border-t border-forest-900/10 pt-2 font-bold"><dt>{{ __('Tổng cộng') }}</dt><dd class="tabular-nums">{{ $folio->total->format() }}</dd></div>
                        <div class="flex justify-between"><dt class="text-forest-900/65">{{ __('Đã thanh toán') }}</dt><dd class="tabular-nums text-forest-700">{{ $folio->paid->format() }}</dd></div>
                        <div class="flex items-baseline justify-between"><dt class="font-bold">{{ __('Còn phải thanh toán') }}</dt><dd @class(['text-lg font-bold tabular-nums', 'text-ember-600' => ! $folio->isSettled(), 'text-forest-700' => $folio->isSettled()])>{{ $folio->balance->format() }}</dd></div>
                    </dl>
                    @if ($canPayBalance)
                        <div class="mt-4 border-t border-forest-900/8 pt-4">
                            <livewire:stay.pay-balance :reservation="$reservation" :key="'hub-pay-'.$reservation->code" />
                        </div>
                    @endif
                </section>
            @endif

            {{-- 6. Invoices --}}
            @if (! in_array($reservation->status, [RS::Expired], true))
                <section id="hoa-don" class="card scroll-mt-28 p-5" aria-labelledby="invoice-title">
                    <h2 id="invoice-title" class="font-bold">{{ __('Hóa đơn') }}</h2>
                    <p class="mt-1 text-sm text-forest-900/60">{{ __('Hóa đơn luôn được cập nhật theo số liệu mới nhất khi bạn mở hoặc tải về.') }}</p>
                    <x-stay.invoice-actions kind="stay" :code="$reservation->code" class="mt-3" compact />
                    @if ($reservation->invoices->count() > 1)
                        <details class="mt-3 text-sm">
                            <summary class="cursor-pointer text-forest-700">{{ __('Các phiên bản đã phát hành (:n)', ['n' => $reservation->invoices->count()]) }}</summary>
                            <ul class="mt-2 grid gap-1 text-xs text-forest-900/65">
                                @foreach ($reservation->invoices as $invoice)
                                    <li class="flex justify-between gap-3"><span class="font-mono">{{ $invoice->code }}</span><span>{{ $at($invoice->issued_at) }} · {{ format_money($invoice->total) }}</span></li>
                                @endforeach
                            </ul>
                        </details>
                    @endif
                    @if ($reservation->handovers->isNotEmpty())
                        <ul class="mt-3 grid gap-1.5 text-sm">
                            @foreach ($reservation->handovers as $handover)
                                <li><a href="{{ route('handover.pdf', $handover) }}" class="inline-flex items-center gap-1.5 font-medium text-forest-700 hover:underline"><x-heroicon-m-arrow-down-tray class="h-4 w-4" /> {{ __('Biên bản') }}: {{ $handover->type->getLabel() }}</a></li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endif

            {{-- 7. Transactions --}}
            @if ($reservation->payments->whereNotIn('status', [PaymentStatus::Cancelled])->isNotEmpty())
                <section class="card p-5" aria-labelledby="tx-title">
                    <h2 id="tx-title" class="font-bold">{{ __('Lịch sử giao dịch') }}</h2>
                    <ul class="mt-3 divide-y divide-forest-900/8 text-sm">
                        @foreach ($reservation->payments->sortByDesc('id')->whereNotIn('status', [PaymentStatus::Cancelled]) as $payment)
                            <li class="flex items-center justify-between gap-3 py-2.5">
                                <span class="min-w-0">
                                    <span class="block font-semibold">{{ $payment->method->getLabel() }}</span>
                                    <span class="block text-xs text-forest-900/55">{{ $payment->purpose->getLabel() }} · {{ $at($payment->succeeded_at ?? $payment->created_at) }} · <span class="font-mono">{{ $payment->reference }}</span></span>
                                </span>
                                <span class="flex shrink-0 flex-col items-end gap-1"><span class="font-semibold tabular-nums">{{ format_money($payment->amount) }}</span><x-status-pill :status="$payment->status" /></span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($canReview)
                <section id="danh-gia" class="card scroll-mt-28 p-5" aria-labelledby="review-title">
                    <h2 id="review-title" class="font-bold">{{ __('Kỳ nghỉ của bạn thế nào?') }}</h2>
                    <form method="POST" action="{{ route('reservations.review', $reservation) }}" class="mt-4 grid gap-4">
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
                <p class="card p-5 text-sm">{{ __('Cảm ơn bạn đã đánh giá (:status).', ['status' => mb_strtolower($reservation->review->status->getLabel())]) }}</p>
            @endif

            @if ($canCancel)
                <section class="card p-5" x-data="{ open: false }" aria-labelledby="cancel-title">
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

        {{-- Desktop summary --}}
        <aside class="hidden min-w-0 lg:col-span-5 lg:block" aria-label="{{ __('Tóm tắt') }}">
            <div class="card overflow-hidden lg:sticky lg:top-[calc(var(--site-header-h)+1rem)]">
                <div class="border-b border-dashed border-forest-900/15 bg-forest-50/60 px-6 py-4">
                    <p class="text-xs text-forest-900/60">{{ __('Còn phải thanh toán') }}</p>
                    <p @class(['text-2xl font-bold tabular-nums', 'text-ember-600' => ! $folio->isSettled()])>{{ $folio->balance->format() }}</p>
                    <p class="text-xs text-forest-900/60">{{ __('Tổng :total · đã trả :paid', ['total' => $folio->total->format(), 'paid' => $folio->paid->format()]) }}</p>
                </div>
                <div class="grid gap-2 p-6">
                    @if ($primary)<a href="{{ $primary['href'] }}" class="btn btn-accent btn-lg w-full"><x-dynamic-component :component="$primary['icon']" class="h-5 w-5" /> {{ $primary['label'] }}</a>@endif
                    @if ($secondary)<a href="{{ $secondary['href'] }}" class="btn btn-secondary w-full"><x-dynamic-component :component="$secondary['icon']" class="h-5 w-5" /> {{ $secondary['label'] }}</a>@endif
                    @if (in_array($phase, [StayPhase::AwaitingCheckIn, StayPhase::InHouse, StayPhase::AwaitingCheckOut], true) || $reservation->checkin_requested_at)
                        <div class="mt-3 border-t border-forest-900/8 pt-4"><x-stay.identity-qr :reservation="$reservation" /></div>
                    @endif
                </div>
            </div>
        </aside>
    </div>

    {{-- Mobile sticky action bar --}}
    @if ($primary || $secondary)
        <div class="fixed inset-x-0 bottom-(--bottom-nav-h) z-40 border-t border-forest-900/10 bg-white/95 px-4 py-3 shadow-[0_-8px_24px_rgb(13_25_18/0.08)] backdrop-blur lg:hidden">
            <div class="mx-auto flex max-w-xl gap-2">
                @if ($secondary)<a href="{{ $secondary['href'] }}" class="btn btn-secondary flex-1"><x-dynamic-component :component="$secondary['icon']" class="h-5 w-5" /> {{ $secondary['label'] }}</a>@endif
                @if ($primary)<a href="{{ $primary['href'] }}" class="btn btn-accent flex-1"><x-dynamic-component :component="$primary['icon']" class="h-5 w-5" /> {{ $primary['label'] }}</a>@endif
            </div>
        </div>
        <div class="h-20 lg:hidden" aria-hidden="true"></div>
    @endif
</x-layouts.app>
