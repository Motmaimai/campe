@php
    use App\Enums\Reservation\ReservationStatus;
    use App\Enums\Handover\HandoverStatus;
    $statusTone = fn ($s) => match ($s) { HandoverStatus::Completed => 'success', HandoverStatus::Disputed => 'danger', HandoverStatus::AwaitingSignatures => 'warn', default => 'neutral' };
@endphp
<div>
    <x-staff.page-header :title="$r->guest_name" :subtitle="$r->code.' · '.$r->accommodationType->name.' · '.$r->check_in->format('d/m').' → '.$r->check_out->format('d/m/Y')">
        <x-slot:actions>
            <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('staff.reservations') }}" class="btn btn-secondary btn-sm">← Quay lại</a>
            @if ($folio)
                <a href="{{ route('invoices.show', ['kind' => 'stay', 'code' => $r->code]) }}" target="_blank" class="btn btn-secondary btn-sm"><x-heroicon-o-printer class="h-4 w-4" /> Hóa đơn</a>
            @endif
        </x-slot:actions>
    </x-staff.page-header>

    <div class="grid gap-6 px-4 pb-12 lg:grid-cols-[1fr_22rem] lg:px-6">
        <div class="min-w-0 space-y-6">
            @if ($flash)<p class="rounded-md bg-forest-50 px-4 py-2.5 text-sm text-forest-800" role="status">{{ $flash }}</p>@endif
            @if ($failure)<p class="rounded-md bg-red-50 px-4 py-2.5 text-sm text-red-800" role="alert">{{ $failure }}</p>@endif

            {{-- Next step --}}
            <section class="rounded-lg bg-white p-5 ring-1 ring-forest-900/6" aria-labelledby="next-title">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 id="next-title" class="font-semibold">Trạng thái: {{ $r->status->getLabel() }}</h2>
                        @if ($r->checkin_requested_at && $r->status === ReservationStatus::Confirmed)
                            <p class="text-sm text-ember-600">Khách đã gửi yêu cầu nhận phòng trực tuyến lúc {{ $r->checkin_requested_at->timezone($r->branch->timezone)->format('H:i d/m') }}.</p>
                        @endif
                    </div>
                    @if ($canOperate)
                        <div class="flex flex-wrap gap-2">
                            @if ($r->status === ReservationStatus::Confirmed)
                                @if ($needsHandover)
                                    <button type="button" wire:click="startCheckIn" wire:loading.attr="disabled" class="btn btn-primary">{{ $checkInHandover ? 'Tiếp tục biên bản nhận phòng' : 'Lập biên bản nhận phòng' }}</button>
                                @else
                                    <button type="button" wire:click="checkInWithoutHandover" wire:loading.attr="disabled" wire:confirm="Nhận phòng cho {{ $r->guest_name }}? (chỗ ở này chưa có mẫu kiểm kê)" class="btn btn-primary" @disabled(! $isToday)>Nhận phòng</button>
                                @endif
                            @elseif ($r->status === ReservationStatus::CheckedIn)
                                @if ($checkInHandover?->status === HandoverStatus::Completed)
                                    <button type="button" wire:click="startCheckOut" wire:loading.attr="disabled" class="btn btn-primary">{{ $checkOutHandover ? 'Tiếp tục kiểm tra trả phòng' : 'Kiểm tra trả phòng' }}</button>
                                @endif
                                @if (! $checkInHandover || ($checkOutHandover && $checkOutHandover->status->isFinal()))
                                    <button type="button" wire:click="checkOut" wire:loading.attr="disabled" wire:confirm="Xác nhận trả phòng cho {{ $r->guest_name }}?" class="btn btn-secondary">Trả phòng</button>
                                @endif
                            @endif
                        </div>
                    @endif
                </div>
                @if ($r->status === ReservationStatus::Confirmed && ! $isToday)
                    <p class="mt-2 text-sm text-forest-900/60">Nhận phòng từ ngày {{ $r->check_in->format('d/m/Y') }}.</p>
                @endif
            </section>

            {{-- Handovers --}}
            <section class="rounded-lg bg-white ring-1 ring-forest-900/6" aria-labelledby="ho-title">
                <h2 id="ho-title" class="border-b border-forest-900/6 px-5 py-3 font-semibold">Biên bản bàn giao</h2>
                <ul class="divide-y divide-forest-900/6">
                    @forelse ($r->handovers->sortBy('id') as $h)
                        <li class="flex flex-wrap items-center gap-3 px-5 py-3">
                            <div class="min-w-0 flex-1">
                                <p class="font-medium">{{ $h->type->getLabel() }} <span class="text-sm font-normal text-forest-900/50">· phiên bản {{ $h->version }}</span></p>
                                <p class="text-sm text-forest-900/60">{{ $h->signatures->count() }}/2 chữ ký @if ($h->completed_at) · hoàn tất {{ $h->completed_at->timezone($r->branch->timezone)->format('H:i d/m') }}@endif</p>
                            </div>
                            <x-staff.badge :tone="$statusTone($h->status)">{{ $h->status->getLabel() }}</x-staff.badge>
                            <a href="{{ route('staff.handovers.show', $h) }}" class="btn btn-secondary btn-sm">Mở</a>
                            @if ($h->pdf_path)<a href="{{ route('staff.handovers.pdf', $h) }}" class="btn btn-secondary btn-sm">PDF</a>@endif
                            @if ($canOperate && $h->status->isFinal() && in_array($r->status, [ReservationStatus::Confirmed, ReservationStatus::CheckedIn], true))
                                <button type="button" wire:click="retryHandover({{ $h->id }})" class="text-sm font-medium text-forest-700 hover:underline">Áp dụng vào đặt chỗ</button>
                            @endif
                        </li>
                    @empty
                        <li class="px-5 py-6 text-sm text-forest-900/50">Chưa có biên bản.</li>
                    @endforelse
                </ul>
            </section>

            {{-- Incidents --}}
            @if ($r->incidents->isNotEmpty() || $r->status === ReservationStatus::CheckedOut)
                <section class="rounded-lg bg-white ring-1 ring-forest-900/6" aria-labelledby="inc-title">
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
        </div>

        <aside class="space-y-6">
            <section class="rounded-lg bg-white p-5 text-sm ring-1 ring-forest-900/6">
                <h2 class="font-semibold">Thông tin khách</h2>
                <dl class="mt-3 space-y-2">
                    <div class="flex justify-between gap-3"><dt class="text-forest-900/60">Điện thoại</dt><dd><a href="tel:{{ $r->guest_phone }}" class="hover:underline">{{ $r->guest_phone }}</a></dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-forest-900/60">Số khách</dt><dd>{{ $r->guests }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-forest-900/60">Chỗ</dt><dd class="text-right">{{ $r->units->pluck('name')->join(', ') ?: 'Chưa gán' }}</dd></div>
                </dl>
            </section>
            @if ($folio)
                <section class="rounded-lg bg-white p-5 text-sm ring-1 ring-forest-900/6">
                    <div class="flex items-center justify-between"><h2 class="font-semibold">Folio lưu trú</h2><x-staff.badge :tone="$folio->balance->isZero() ? 'success' : 'warn'">{{ $folio->status->getLabel() }}</x-staff.badge></div>
                    <dl class="mt-3 space-y-2">
                        <div class="flex justify-between"><dt class="text-forest-900/60">Tiền phòng</dt><dd class="tabular-nums">{{ $folio->roomTotal->format() }}</dd></div>
                        <div class="flex justify-between"><dt class="text-forest-900/60">Đồ uống ghi lưu trú</dt><dd class="tabular-nums">{{ $folio->ordersTotal->format() }}</dd></div>
                        <div class="flex justify-between font-semibold"><dt>Tổng</dt><dd class="tabular-nums">{{ $folio->total->format() }}</dd></div>
                        <div class="flex justify-between"><dt class="text-forest-900/60">Đã thanh toán</dt><dd class="tabular-nums">{{ $folio->paid->format() }}</dd></div>
                        <div class="flex justify-between text-base font-bold"><dt>Còn lại</dt><dd class="tabular-nums">{{ $folio->balance->format() }}</dd></div>
                    </dl>
                    @if (! $folio->balance->isZero())
                        <p class="mt-3 text-xs text-forest-900/55">Thu tiền bổ sung do Quản lý chi nhánh ghi nhận trong trang quản trị, hoặc khách trả bằng VietQR trên điện thoại.</p>
                    @endif
                </section>
            @endif
        </aside>
    </div>
</div>
