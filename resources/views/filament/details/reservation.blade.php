@include('filament.details.styles')
<div class="campe-detail">
    @php
        $timezone = $reservation->branch->timezone;
        $phase = $reservation->stayPhase();
        $orders = $reservation->orders->sortByDesc('id')->take(10);
    @endphp
    <div class="detail-meta">
        <x-filament::badge :color="$phase->getColor()">{{ $phase->getLabel() }}</x-filament::badge>
        <x-filament::badge :color="$folio->status->getColor()">{{ $folio->status->getLabel() }}</x-filament::badge>
        <span>{{ $reservation->branch->name }}</span>
        <time datetime="{{ $reservation->created_at->toAtomString() }}">{{ $reservation->created_at->setTimezone($timezone)->format('H:i · d/m/Y') }}</time>
        @include('filament.details.copy', ['value' => $reservation->code, 'label' => 'Sao chép mã đặt chỗ'])
    </div>
    <dl class="detail-stats">
        <div><dt>Tổng lưu trú</dt><dd>{{ $folio->total->format() }}</dd></div>
        <div><dt>Đã thanh toán</dt><dd>{{ $folio->paid->format() }}</dd></div>
        <div @unless ($folio->isSettled()) data-due @endunless><dt>Còn phải thu</dt><dd>{{ $folio->balance->format() }}</dd></div>
        <div><dt>Số đêm</dt><dd>{{ $reservation->nights }}</dd></div>
    </dl>
    <div class="detail-layout">
        <div class="detail-stack">
            <x-filament::section heading="Lịch lưu trú" icon="heroicon-o-calendar-days">
                <dl class="detail-fields">
                    <div><dt>Nhận phòng</dt><dd>{{ vn_date($reservation->check_in) }} · {{ substr((string) $reservation->branch->check_in_time, 0, 5) }}</dd></div>
                    <div><dt>Trả phòng</dt><dd>{{ vn_date($reservation->check_out) }} · {{ substr((string) $reservation->branch->check_out_time, 0, 5) }}</dd></div>
                    <div><dt>Hạng chỗ ở</dt><dd>{{ $reservation->accommodationType?->name ?? '—' }} × {{ $reservation->quantity }}</dd></div>
                    <div><dt>Số khách</dt><dd>{{ $reservation->guests }}</dd></div>
                    <div><dt>Chỗ đã gán</dt><dd>
                        @forelse ($reservation->units as $unit)
                            <div>{{ $unit->name }} <span class="detail-muted">· {{ $unit->status->getLabel() }}</span></div>
                        @empty
                            @if (in_array($phase, [\App\Enums\Reservation\StayPhase::Upcoming, \App\Enums\Reservation\StayPhase::AwaitingCheckIn], true))
                                <x-filament::badge color="warning">Chưa gán chỗ</x-filament::badge>
                            @else
                                —
                            @endif
                        @endforelse
                    </dd></div>
                    @if ($phase === \App\Enums\Reservation\StayPhase::AwaitingPayment && $reservation->hold_expires_at)
                        <div><dt>Hạn giữ chỗ</dt><dd>{{ $reservation->hold_expires_at->setTimezone($timezone)->format('H:i · d/m/Y') }}</dd></div>
                    @endif
                </dl>
                @if ($phase === \App\Enums\Reservation\StayPhase::AwaitingCheckOut && ! $folio->isSettled())
                    <x-filament::badge color="warning">Cần thu đủ trước khi trả phòng</x-filament::badge>
                @endif
                @if ($phase === \App\Enums\Reservation\StayPhase::AwaitingCheckIn && ! $reservation->checkin_requested_at)
                    <x-filament::badge color="info">Chưa gửi thủ tục nhận phòng online</x-filament::badge>
                @endif
            </x-filament::section>
            <x-filament::section heading="Chi phí lưu trú" icon="heroicon-o-calculator">
                <dl class="detail-fields">
                    <div><dt>Tiền phòng</dt><dd>{{ $folio->roomTotal->format() }}</dd></div>
                    <div><dt>Đồ uống ghi phòng</dt><dd>{{ $folio->ordersTotal->format() }}</dd></div>
                    <div><dt>Phụ phí</dt><dd>{{ $folio->chargesTotal->format() }}</dd></div>
                    <div><dt>Giảm giá</dt><dd>{{ $folio->discountsTotal->format() }}</dd></div>
                </dl>
                @if ($folio->charges->isNotEmpty())
                    <ul class="detail-list">
                        @foreach ($folio->charges->sortByDesc('id')->take(10) as $charge)
                            <li>{{ $charge->kind->getLabel() }} · {{ $charge->description }} × {{ $charge->quantity }} · {{ $charge->amountMoney()->format() }}</li>
                        @endforeach
                    </ul>
                    @if ($folio->charges->count() > 10)
                        <p class="detail-muted">Đang hiển thị 10 khoản điều chỉnh gần nhất.</p>
                    @endif
                @endif
            </x-filament::section>
            <x-filament::section heading="Đơn đồ uống liên kết" icon="heroicon-o-shopping-bag">
                <ul class="detail-list">
                    @forelse ($orders as $order)
                        <li>
                            @can('view', $order)
                                <a href="{{ \App\Filament\Resources\Orders\OrderResource::getUrl('view', ['record' => $order]) }}">{{ $order->code }}</a>
                            @else
                                <strong>{{ $order->code }}</strong>
                            @endcan
                            · {{ $order->totalMoney()->format() }}
                            <x-filament::badge :color="$order->status->getColor()">{{ $order->status->getLabel() }}</x-filament::badge>
                            <div class="detail-muted">
                                {{ $order->qr_service_location_id ? 'Quét mã QR' : $order->channel->getLabel() }} ·
                                {{ $order->isChargedToStay()
                                    ? ($folio->chargedOrders->contains($order) ? 'Ghi vào lưu trú' : 'Đã loại khỏi công nợ lưu trú')
                                    : 'Thanh toán riêng' }}
                            </div>
                        </li>
                    @empty
                        <li class="detail-muted">Chưa có đơn liên kết.</li>
                    @endforelse
                </ul>
                @if ($reservation->orders->count() > 10)
                    <p class="detail-muted">Đang hiển thị 10 đơn gần nhất.</p>
                @endif
            </x-filament::section>
            <x-filament::section :heading="'Biên bản bàn giao & kiểm kê'" icon="heroicon-o-document-check" collapsible>
                @include('filament.reservations.handovers', ['getState' => fn () => $handover])
            </x-filament::section>
        </div>
        <div class="detail-stack">
            <x-filament::section heading="Khách lưu trú" icon="heroicon-o-user">
                <dl class="detail-fields">
                    <div><dt>Họ tên</dt><dd>{{ $reservation->guest_name }}</dd></div>
                    <div><dt>Số điện thoại</dt><dd>
                        @if ($reservation->guest_phone)
                            <a href="tel:{{ preg_replace('/[^0-9+]/', '', $reservation->guest_phone) }}">{{ $reservation->guest_phone }}</a>
                            @include('filament.details.copy', ['value' => $reservation->guest_phone, 'label' => 'Sao chép số điện thoại'])
                        @else
                            —
                        @endif
                    </dd></div>
                    @can('viewContactDetails', $reservation)
                        <div><dt>Email</dt><dd>
                            {{ $reservation->guest_email ?: '—' }}
                            @if ($reservation->guest_email)
                                @include('filament.details.copy', ['value' => $reservation->guest_email, 'label' => 'Sao chép email'])
                            @endif
                        </dd></div>
                    @endcan
                    <div><dt>Thủ tục nhận phòng online</dt><dd>{{ $reservation->checkin_requested_at ? 'Đã gửi' : 'Chưa gửi' }}</dd></div>
                </dl>
                @if ($reservation->checkin_requested_at)
                    <p class="detail-muted">
                        {{ $reservation->checkin_details['guest_name'] ?? $reservation->guest_name }}
                        · {{ $reservation->checkin_details['guests'] ?? $reservation->guests }} khách
                        @if (filled($reservation->checkin_details['arrival_time'] ?? null)) · Dự kiến đến {{ $reservation->checkin_details['arrival_time'] }} @endif
                    </p>
                    @if (filled($reservation->checkin_details['note'] ?? null))
                        <p class="detail-note">{{ $reservation->checkin_details['note'] }}</p>
                    @endif
                @endif
                @if ($reservation->special_requests)
                    <p class="detail-muted">Yêu cầu đặc biệt</p>
                    <p class="detail-note">{{ $reservation->special_requests }}</p>
                @endif
            </x-filament::section>
            @include('filament.details.payments')
            @include('filament.details.timeline', [
                'events' => [
                    'Tạo đặt chỗ' => $reservation->created_at,
                    'Xác nhận đặt chỗ' => $reservation->confirmed_at,
                    'Gán chỗ gần nhất'.($assignment?->user ? ' · '.$assignment->user->name : '') => $assignment?->created_at,
                    'Gửi thủ tục nhận phòng' => $reservation->checkin_requested_at,
                    'Nhận phòng' => $reservation->checked_in_at,
                    'Yêu cầu trả phòng' => $reservation->checkout_requested_at,
                    'Trả phòng' => $reservation->checked_out_at,
                    'Hủy đặt chỗ' => $reservation->cancelled_at,
                    'Hết hạn giữ chỗ' => $reservation->expired_at,
                ],
                'reason' => $reservation->cancellation_reason,
            ])
        </div>
    </div>
</div>
