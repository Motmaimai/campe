@php
    use App\Enums\Reservation\ReservationStatus;
    use App\Enums\Handover\HandoverStatus;
    use App\Enums\Payment\PaymentStatus;
    use App\Services\Staff\StayWorkflowService as W;
    $steps = $workflow['steps'];
    $money = $workflow['money'];
    $confirmed = $r->status === ReservationStatus::Confirmed;
    $inHouse = $r->status === ReservationStatus::CheckedIn;
    $statusTone = fn ($s) => match ($s) { HandoverStatus::Completed => 'success', HandoverStatus::Disputed => 'danger', HandoverStatus::AwaitingSignatures => 'warn', default => 'neutral' };
@endphp
<div @if ($qr) wire:poll.6s @endif>
    {{-- Header: who, where, when --}}
    <div class="border-b border-forest-900/8 bg-white px-4 py-5 lg:px-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <a href="{{ route('staff.reservations') }}" class="text-sm text-forest-900/55 hover:underline">← Đặt chỗ</a>
                <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $r->guest_name }}</h1>
                <p class="mt-1 flex flex-wrap gap-x-3 gap-y-1 text-sm text-forest-900/65">
                    <span class="font-mono font-semibold text-forest-900">{{ $r->code }}</span>
                    <span>{{ $r->accommodationType->name }}{{ $r->units->isNotEmpty() ? ' · '.$r->units->pluck('name')->join(', ') : '' }}</span>
                    <span>{{ $r->check_in->format('d/m') }} → {{ $r->check_out->format('d/m/Y') }} · {{ $r->nights }} đêm · {{ $r->guests }} khách</span>
                    <a href="tel:{{ $r->guest_phone }}" class="hover:underline">{{ $r->guest_phone }}</a>
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <x-staff.badge :tone="match ($r->status) { ReservationStatus::CheckedIn => 'dark', ReservationStatus::Confirmed => 'success', ReservationStatus::CheckedOut => 'neutral', default => 'danger' }">{{ $r->status->getLabel() }}</x-staff.badge>
                @if ($money)
                    <x-staff.badge :tone="$money['balance']->isZero() ? 'success' : 'warn'">{{ $money['balance']->isZero() ? 'Đã thu đủ' : 'Còn thu '.$money['balance']->format() }}</x-staff.badge>
                    <a href="{{ route('invoices.show', ['kind' => 'stay', 'code' => $r->code]) }}" target="_blank" class="btn btn-secondary btn-sm"><x-heroicon-o-printer class="h-4 w-4" /> Hóa đơn</a>
                @endif
            </div>
        </div>
        @if ($r->checkin_requested_at && $confirmed)
            <p class="mt-3 rounded-md bg-ember-500/10 px-3 py-2 text-sm text-ember-600">Khách đã làm thủ tục nhận phòng trực tuyến lúc {{ $r->checkin_requested_at->timezone($r->branch->timezone)->format('H:i d/m') }} — đối chiếu giấy tờ khi khách đến.</p>
        @endif
        <div class="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-sm text-forest-900/70">
            <p>Nhận dự kiến <strong>{{ $scheduledIn->format('H:i d/m/Y') }}</strong>
                @if ($r->checked_in_at) · Thực tế {{ $r->checked_in_at->timezone($scheduledIn->timezone)->format('H:i d/m/Y') }} @endif
            </p>
            <p>Trả dự kiến <strong>{{ $scheduledOut->format('H:i d/m/Y') }}</strong>
                @if ($r->checked_out_at) · Thực tế {{ $r->checked_out_at->timezone($scheduledOut->timezone)->format('H:i d/m/Y') }} @endif
            </p>
            @if ($earlyArrival)<x-staff.badge tone="warn">Nhận phòng sớm</x-staff.badge>@endif
            @if ($lateDeparture)<x-staff.badge tone="warn">Trả phòng muộn</x-staff.badge>@endif
        </div>
        @if (($earlyArrival && $earlyArrivalFee) || ($lateDeparture && $lateDepartureFee))
            <p class="mt-2 text-sm text-forest-900/70">Phụ phí dự kiến
                @if ($earlyArrival && $earlyArrivalFee) · Nhận sớm {{ format_money($earlyArrivalFee) }} @endif
                @if ($lateDeparture && $lateDepartureFee) · Trả muộn {{ format_money($lateDepartureFee) }} @endif
                · Quản lý xác nhận trước khi ghi nhận vào hóa đơn.
            </p>
        @endif
    </div>

    <div class="grid gap-6 px-4 py-6 pb-16 lg:grid-cols-[minmax(0,1fr)_23rem] lg:px-6">
        {{-- ============ Workflow ============ --}}
        <section aria-labelledby="flow-title" class="min-w-0">
            <h2 id="flow-title" class="sr-only">Quy trình lưu trú</h2>
            @if ($flash)<p class="mb-4 rounded-md bg-forest-50 px-4 py-2.5 text-sm text-forest-800" role="status">{{ $flash }}</p>@endif
            @if ($failure)<p class="mb-4 rounded-md bg-red-50 px-4 py-2.5 text-sm text-red-800" role="alert">{{ $failure }}</p>@endif

            <ol class="relative space-y-2">
                @foreach ($steps as $n => $step)
                    @php
                        $state = $step['state'];
                        $isCurrent = $state === W::CURRENT;
                    @endphp
                    <li @class([
                        'relative flex gap-4 rounded-lg p-4 transition',
                        'bg-white ring-2 ring-ember-500/70' => $isCurrent,
                        'bg-white ring-1 ring-forest-900/6' => ! $isCurrent && $state !== W::BLOCKED,
                        'opacity-55' => $state === W::BLOCKED || $state === W::SKIPPED,
                    ]) @if ($isCurrent) aria-current="step" @endif>
                        <span @class([
                            'flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-sm font-bold',
                            'bg-forest-700 text-white' => $state === W::DONE,
                            'bg-ember-500 text-white' => $isCurrent,
                            'bg-ivory-100 text-forest-900/60' => in_array($state, [W::TODO, W::BLOCKED, W::SKIPPED], true),
                        ])>
                            @if ($state === W::DONE)<x-heroicon-m-check class="h-4.5 w-4.5" />@elseif ($state === W::SKIPPED)–@else{{ $n + 1 }}@endif
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="font-semibold">{{ $step['title'] }}</h3>
                                @if ($isCurrent)<x-staff.badge tone="warn">Việc cần làm</x-staff.badge>@elseif ($state === W::SKIPPED)<x-staff.badge>Không áp dụng</x-staff.badge>@endif
                            </div>
                            <p class="mt-1 text-sm text-forest-900/70">{{ $step['detail'] }}</p>

                            @if ($canOperate)
                                <div class="mt-3 flex flex-wrap gap-2 empty:hidden">
                                    @switch($step['key'])
                                        @case('room')
                                            @if ($confirmed && $r->units->isEmpty())
                                                <button type="button" wire:click="assignUnits" wire:loading.attr="disabled" class="btn btn-secondary btn-sm">Gán chỗ tự động</button>
                                            @endif
                                            @break
                                        @case('inventory_in')
                                            @if ($confirmed && $needsHandover)
                                                <button type="button" wire:click="startCheckIn" wire:loading.attr="disabled" @class(['btn btn-sm', 'btn-primary' => $isCurrent, 'btn-secondary' => ! $isCurrent])>{{ $checkInHandover ? 'Tiếp tục biên bản' : 'Bắt đầu kiểm kê' }}</button>
                                            @elseif ($checkInHandover)
                                                <a href="{{ route('staff.handovers.show', $checkInHandover) }}" class="btn btn-secondary btn-sm">Xem biên bản</a>
                                            @endif
                                            @break
                                        @case('payment_in')
                                        @case('settle')
                                            @if ($money && ! $money['balance']->isZero() && $step['state'] !== W::BLOCKED)
                                                <a href="#thanh-toan" class="btn btn-sm {{ $isCurrent ? 'btn-primary' : 'btn-secondary' }}">Thu tiền</a>
                                            @endif
                                            @break
                                        @case('check_in')
                                            @if ($confirmed && ! $needsHandover)
                                                <button type="button" wire:click="checkInWithoutHandover" wire:loading.attr="disabled" wire:confirm="Giao phòng cho {{ $r->guest_name }}?" class="btn btn-primary btn-sm" @disabled(! $isToday)>Nhận phòng</button>
                                            @elseif ($confirmed && $checkInHandover?->status === HandoverStatus::Completed)
                                                <button type="button" wire:click="retryHandover({{ $checkInHandover->id }})" class="btn btn-primary btn-sm">Nhận phòng</button>
                                            @endif
                                            @break
                                        @case('inventory_out')
                                            @if ($inHouse && $checkInHandover?->status === HandoverStatus::Completed)
                                                <button type="button" wire:click="startCheckOut" wire:loading.attr="disabled" @class(['btn btn-sm', 'btn-primary' => $isCurrent, 'btn-secondary' => ! $isCurrent])>{{ $checkOutHandover ? 'Mở biên bản trả phòng' : 'Bắt đầu kiểm tra' }}</button>
                                            @endif
                                            @break
                                        @case('check_out')
                                            @if ($inHouse && (! $checkInHandover || ($checkOutHandover && $checkOutHandover->status->isFinal())))
                                                <button type="button" wire:click="checkOut" wire:loading.attr="disabled" wire:confirm="Xác nhận trả phòng cho {{ $r->guest_name }}?" class="btn btn-sm {{ $isCurrent ? 'btn-primary' : 'btn-secondary' }}">Trả phòng</button>
                                            @endif
                                            @break
                                    @endswitch
                                </div>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>

            {{-- Incidents --}}
            @if ($r->incidents->isNotEmpty() || $r->status === ReservationStatus::CheckedOut)
                <section class="mt-6 rounded-lg bg-white ring-1 ring-forest-900/6" aria-labelledby="inc-title">
                    <h2 id="inc-title" class="border-b border-forest-900/6 px-5 py-3 font-semibold">Bất thường & sự cố</h2>
                    <ul class="divide-y divide-forest-900/6">
                        @foreach ($r->incidents as $i)
                            <li class="px-5 py-4" wire:key="inc-{{ $i->id }}">
                                <div class="flex flex-wrap items-start gap-3">
                                    <div class="min-w-0 flex-1">
                                        <p class="font-medium">{{ $i->item_name }} <span class="font-normal text-forest-900/55">· {{ $i->kind->getLabel() }}{{ $i->after_checkout ? ' · phát hiện sau trả phòng' : '' }}</span></p>
                                        @if ($i->before_quantity !== null || $i->before_condition)
                                            <p class="text-sm text-forest-900/65">Khi nhận: {{ $i->before_quantity }} · {{ $i->before_condition?->getLabel() }} → Khi trả: {{ $i->after_quantity }} · {{ $i->after_condition?->getLabel() }}</p>
                                        @endif
                                        @if ($i->staff_note)<p class="text-sm">Nhân viên: {{ $i->staff_note }}</p>@endif
                                        @if ($i->customer_comment)<p class="text-sm text-ember-600">Khách: {{ $i->customer_comment }}</p>@endif
                                        @if ($i->resolution_note)<p class="text-sm text-forest-900/60">Xử lý: {{ $i->resolution_note }}@if ($i->charge_amount) · {{ format_money($i->charge_amount) }}@endif</p>@endif
                                    </div>
                                    <x-staff.badge :tone="$i->status->isOpen() ? 'warn' : 'success'">{{ $i->status->getLabel() }}</x-staff.badge>
                                </div>
                                @if ($canResolve && $i->status->isOpen())
                                    <div class="mt-3 grid gap-2 sm:grid-cols-[1fr_9rem_auto_auto]">
                                        <input wire:model="notes.{{ $i->id }}" maxlength="255" placeholder="Ghi chú xử lý (bắt buộc)" class="h-10 rounded-md border-0 bg-ivory-50 text-sm ring-1 ring-forest-900/10 focus:ring-2 focus:ring-forest-700/40">
                                        <input wire:model="amounts.{{ $i->id }}" inputmode="numeric" placeholder="Số tiền (₫)" class="h-10 rounded-md border-0 bg-ivory-50 text-right text-sm ring-1 ring-forest-900/10 focus:ring-2 focus:ring-forest-700/40">
                                        <button type="button" wire:click="charge({{ $i->id }})" wire:confirm="Ghi khoản phí này vào folio của khách?" class="btn btn-primary btn-sm">Ghi phí</button>
                                        <button type="button" wire:click="resolveNoCharge({{ $i->id }})" class="btn btn-secondary btn-sm">Không tính phí</button>
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    @if ($canOperate && $r->status === ReservationStatus::CheckedOut)
                        <form wire:submit="reportAfterCheckout" class="grid gap-2 border-t border-forest-900/6 px-5 py-4 sm:grid-cols-[12rem_1fr_auto]">
                            <input wire:model="reportItem" maxlength="120" placeholder="Tài sản" class="h-10 rounded-md border-0 bg-ivory-50 text-sm ring-1 ring-forest-900/10">
                            <input wire:model="reportNote" maxlength="2000" placeholder="Mô tả sự cố phát hiện sau khi khách trả phòng" class="h-10 rounded-md border-0 bg-ivory-50 text-sm ring-1 ring-forest-900/10">
                            <button class="btn btn-secondary btn-sm">Ghi nhận</button>
                        </form>
                    @endif
                </section>
            @endif
        </section>

        {{-- ============ Money + documents ============ --}}
        <aside class="space-y-4 lg:sticky lg:top-4 lg:self-start">
            @if ($money)
                <section id="thanh-toan" class="scroll-mt-4 rounded-lg bg-white p-5 ring-1 ring-forest-900/6" aria-labelledby="money-title">
                    <h2 id="money-title" class="font-semibold">Thanh toán</h2>
                    <dl class="mt-3 space-y-1.5 text-sm">
                        <div class="flex justify-between"><dt class="text-forest-900/60">Tiền phòng</dt><dd class="whitespace-nowrap tabular-nums">{{ $money['room']->format() }}</dd></div>
                        @if (! $money['charges']->isZero())<div class="flex justify-between"><dt class="text-forest-900/60">Phụ phí</dt><dd class="whitespace-nowrap tabular-nums">{{ $money['charges']->format() }}</dd></div>@endif
                        @if (! $money['discounts']->isZero())<div class="flex justify-between"><dt class="text-forest-900/60">Giảm giá</dt><dd class="whitespace-nowrap tabular-nums">−{{ $money['discounts']->format() }}</dd></div>@endif
                        @if (! $money['orders']->isZero())<div class="flex justify-between"><dt class="text-forest-900/60">Đồ uống ghi lưu trú</dt><dd class="whitespace-nowrap tabular-nums">{{ $money['orders']->format() }}</dd></div>@endif
                        <div class="flex justify-between border-t border-forest-900/8 pt-1.5 font-semibold"><dt>Tổng phải thu</dt><dd class="whitespace-nowrap tabular-nums">{{ $money['total']->format() }}</dd></div>
                        <div class="flex justify-between text-forest-700"><dt>Đã thu</dt><dd class="whitespace-nowrap tabular-nums">{{ $money['paid']->format() }}</dd></div>
                    </dl>
                    <div @class(['mt-3 rounded-md px-4 py-3', 'bg-forest-50 text-forest-800' => $money['balance']->isZero(), 'bg-ember-500/10 text-ember-600' => ! $money['balance']->isZero()])>
                        <p class="text-xs font-medium uppercase">Còn phải thu</p>
                        <p class="text-2xl font-bold tabular-nums">{{ $money['balance']->format() }}</p>
                    </div>

                    @if ($money['payments']->isNotEmpty())
                        <h3 class="mt-4 text-xs font-semibold text-forest-900/55 uppercase">Các khoản đã nhận</h3>
                        <ul class="mt-1.5 space-y-1.5 text-sm">
                            @foreach ($money['payments'] as $p)
                                <li class="flex justify-between gap-3">
                                    <span class="min-w-0">{{ $p->method->getLabel() }} <span class="text-forest-900/50">· {{ ($p->succeeded_at ?? $p->created_at)->timezone($r->branch->timezone)->format('d/m H:i') }}{{ $p->recordedBy ? ' · '.$p->recordedBy->name : '' }}</span>
                                        @if ($p->proof_path) · <a href="{{ route('staff.payments.proof', $p->reference) }}" target="_blank" class="text-forest-700 underline">ảnh GD</a>@endif
                                        @if ($p->tendered_amount !== null) <span class="block text-xs text-forest-900/50">Khách đưa {{ format_money($p->tendered_amount) }}</span>@endif
                                    </span>
                                    <span class="shrink-0 whitespace-nowrap tabular-nums">{{ $p->amountMoney()->format() }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    @if ($money['pendingTransfers']->isNotEmpty())
                        <h3 class="mt-4 text-xs font-semibold text-forest-900/55 uppercase">Chuyển khoản đang chờ xác nhận</h3>
                        <ul class="mt-1.5 space-y-1.5 text-sm">
                            @foreach ($money['pendingTransfers'] as $p)
                                <li class="flex justify-between gap-3 text-ember-600">
                                    <span class="min-w-0">{{ $p->method->getLabel() }} · {{ $p->reference }}</span>
                                    <span class="shrink-0 whitespace-nowrap tabular-nums">{{ $p->amountMoney()->format() }}</span>
                                </li>
                            @endforeach
                        </ul>
                        <p class="mt-1 text-xs text-forest-900/55">Chưa tính vào “Đã thu” cho đến khi ngân hàng/quản lý xác nhận.</p>
                    @endif

                    @if (! $money['balance']->isZero() && $canOperate)
                        @php $balanceDong = intdiv($money['balance']->minor, 100); @endphp
                        <div x-data="{ mode: @js($qr ? 'qr' : 'cash'), amount: '', tendered: '' }" x-init="$watch('mode', m => { if (m === 'qr' && ! @js((bool) $qr)) $wire.showPaymentQr(); if (m !== 'qr') $wire.set('deskMethod', m === 'transfer' ? 'transfer' : 'cash') })"
                             class="mt-4 border-t border-forest-900/8 pt-4">
                            <p class="text-xs font-semibold text-forest-900/55 uppercase">Thu tiền</p>
                            <div class="mt-2 grid grid-cols-3 gap-1 rounded-lg bg-ivory-100 p-1" role="radiogroup" aria-label="Cách thu">
                                @foreach (['cash' => 'Tiền mặt', 'qr' => 'VietQR', 'transfer' => 'Chuyển khoản'] as $key => $label)
                                    <button type="button" role="radio" :aria-checked="mode === '{{ $key }}'" @click="mode = '{{ $key }}'"
                                            :class="mode === '{{ $key }}' ? 'bg-white font-semibold shadow-xs' : 'text-forest-900/60'" class="h-9 rounded-md text-sm">{{ $label }}</button>
                                @endforeach
                            </div>

                            @if ($canCollect)
                                {{-- Cash --}}
                                <form x-show="mode === 'cash'" wire:submit="collectPayment" class="mt-3 grid gap-2">
                                    <label class="text-sm">Số tiền thu
                                        <input wire:model="deskAmount" x-model="amount" inputmode="numeric" placeholder="{{ number_format($balanceDong, 0, ',', '.') }}"
                                               class="mt-1 h-11 w-full rounded-md border-0 bg-ivory-50 text-right text-base font-semibold tabular-nums ring-1 ring-forest-900/10 focus:ring-2 focus:ring-forest-700/40">
                                    </label>
                                    <button type="button" @click="amount = '{{ $balanceDong }}'; $wire.set('deskAmount', '{{ $balanceDong }}')" class="justify-self-start text-sm font-medium text-forest-700 hover:underline">Thu đủ {{ $money['balance']->format() }}</button>
                                    <label class="text-sm">Khách đưa (tùy chọn)
                                        <input wire:model="deskTendered" x-model="tendered" inputmode="numeric" placeholder="0"
                                               class="mt-1 h-11 w-full rounded-md border-0 bg-ivory-50 text-right text-base tabular-nums ring-1 ring-forest-900/10 focus:ring-2 focus:ring-forest-700/40">
                                    </label>
                                    <p x-show="(parseInt(tendered.replace(/\D/g,'')) || 0) > 0" class="flex justify-between text-sm">
                                        <span class="text-forest-900/60">Tiền thối</span>
                                        <span class="font-semibold tabular-nums" x-text="(() => { const d = (parseInt(tendered.replace(/\D/g,'')) || 0) - (parseInt(amount.replace(/\D/g,'')) || 0); return d < 0 ? 'Thiếu ' + new Intl.NumberFormat('vi-VN').format(-d) + ' ₫' : new Intl.NumberFormat('vi-VN').format(d) + ' ₫' })()"></span>
                                    </p>
                                    <input wire:model="deskNote" maxlength="255" placeholder="Ghi chú (tùy chọn)" class="h-10 rounded-md border-0 bg-ivory-50 text-sm ring-1 ring-forest-900/10">
                                    <button class="btn btn-primary justify-center" wire:loading.attr="disabled" wire:target="collectPayment" wire:confirm="Xác nhận đã nhận tiền mặt?">Xác nhận đã nhận tiền mặt</button>
                                </form>
                            @endif

                            {{-- VietQR on screen, then confirm with a screenshot --}}
                            <div x-show="mode === 'qr'" x-cloak class="mt-3">
                                @if ($qr && $qr['svg'])
                                    <div class="text-center">
                                        <p class="text-sm font-semibold">Khách quét để chuyển {{ $qr['amount'] }}</p>
                                        <div class="mx-auto mt-2 w-52">{!! $qr['svg'] !!}</div>
                                        <p class="mt-1 text-xs text-forest-900/55">{{ $qr['auto'] ? 'Tự xác nhận khi ngân hàng báo có.' : 'Màn hình tự cập nhật khi giao dịch được xác nhận.' }}</p>
                                    </div>
                                    @if ($canCollect)
                                        <form wire:submit="confirmQrTransfer" class="mt-3 grid gap-2 border-t border-forest-900/8 pt-3">
                                            <p class="text-sm font-medium">Khách đã chuyển khoản?</p>
                                            <x-staff.proof-upload />
                                            <button class="btn btn-primary justify-center" wire:loading.attr="disabled" wire:target="confirmQrTransfer,deskProof">Xác nhận đã nhận chuyển khoản</button>
                                        </form>
                                    @endif
                                    <button type="button" wire:click="hidePaymentQr" @click="mode = 'cash'" class="mt-2 w-full text-center text-sm text-forest-700 hover:underline">Ẩn mã</button>
                                @else
                                    <button type="button" wire:click="showPaymentQr" class="btn btn-primary w-full justify-center"><x-heroicon-o-qr-code class="h-4.5 w-4.5" /> Hiện mã VietQR {{ $money['balance']->format() }}</button>
                                @endif
                            </div>

                            {{-- Transfer made another way (own app / account number): amount + screenshot --}}
                            @if ($canCollect)
                                <form x-show="mode === 'transfer'" x-cloak wire:submit="collectPayment" class="mt-3 grid gap-2">
                                    <label class="text-sm">Số tiền đã chuyển
                                        <input wire:model="deskAmount" inputmode="numeric" placeholder="{{ number_format($balanceDong, 0, ',', '.') }}"
                                               class="mt-1 h-11 w-full rounded-md border-0 bg-ivory-50 text-right text-base font-semibold tabular-nums ring-1 ring-forest-900/10 focus:ring-2 focus:ring-forest-700/40">
                                    </label>
                                    <x-staff.proof-upload />
                                    <input wire:model="deskNote" maxlength="255" placeholder="Ghi chú: ngân hàng, mã giao dịch…" class="h-10 rounded-md border-0 bg-ivory-50 text-sm ring-1 ring-forest-900/10">
                                    <button class="btn btn-primary justify-center" wire:loading.attr="disabled" wire:target="collectPayment,deskProof">Xác nhận đã nhận chuyển khoản</button>
                                </form>
                            @else
                                <p class="mt-3 text-xs text-forest-900/55">Bạn chưa có quyền ghi nhận khoản thu. Báo Quản lý chi nhánh.</p>
                            @endif
                            <p class="mt-3 text-xs text-forest-900/50">Mọi khoản thu được ghi tên người thu, thời gian và ảnh giao dịch (nếu có). Không thu vượt số còn phải thu.</p>
                        </div>
                    @endif
                </section>
            @endif

            <section class="rounded-lg bg-white p-5 ring-1 ring-forest-900/6" aria-labelledby="ho-title">
                <h2 id="ho-title" class="font-semibold">Biên bản bàn giao</h2>
                <ul class="mt-2 space-y-2 text-sm">
                    @forelse ($r->handovers->sortBy('id') as $h)
                        <li class="flex flex-wrap items-center gap-2">
                            <a href="{{ route('staff.handovers.show', $h) }}" class="min-w-0 flex-1 font-medium hover:underline">{{ $h->type->getLabel() }}</a>
                            <x-staff.badge :tone="$statusTone($h->status)">{{ $h->status->getLabel() }}</x-staff.badge>
                            @if ($h->pdf_path)<a href="{{ route('staff.handovers.pdf', $h) }}" class="text-forest-700 hover:underline">PDF</a>@endif
                        </li>
                    @empty
                        <li class="text-forest-900/50">Chưa có biên bản.</li>
                    @endforelse
                </ul>
            </section>
        </aside>
    </div>
</div>
