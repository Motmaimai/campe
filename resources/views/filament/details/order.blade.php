@include('filament.details.styles')
<div class="campe-detail">
    @php $timezone = $order->branch->timezone; @endphp
    <div class="detail-meta">
        <x-filament::badge :color="$order->status->getColor()">{{ $order->status->getLabel() }}</x-filament::badge>
        <x-filament::badge color="gray">{{ $order->qr_service_location_id ? 'Quét mã QR' : $order->channel->getLabel() }}</x-filament::badge>
        <span>{{ $order->branch->name }}</span>
        <time datetime="{{ $order->created_at->toAtomString() }}">{{ $order->created_at->setTimezone($timezone)->format('H:i · d/m/Y') }}</time>
        @include('filament.details.copy', ['value' => $order->code, 'label' => 'Sao chép mã đơn'])
    </div>
    <dl class="detail-stats">
        <div><dt>Tổng đơn</dt><dd>{{ $order->totalMoney()->format() }}</dd></div>
        <div><dt>Số món</dt><dd>{{ $order->items->sum('quantity') }}</dd></div>
        <div @if ($balance && ! $balance->isZero()) data-due @endif><dt>Còn phải thu</dt><dd>{{ $balance?->format() ?? 'Ghi vào lưu trú' }}</dd></div>
        <div><dt>{{ $order->isChargedToStay() ? 'Thanh toán lưu trú' : 'Thanh toán' }}</dt><dd><x-filament::badge :color="$status->getColor()">{{ $status->getLabel() }}</x-filament::badge></dd></div>
    </dl>
    <div class="detail-layout">
        <div class="detail-stack">
            <x-filament::section heading="Món đã đặt" icon="heroicon-o-clipboard-document-list">
                @if ($order->items->isEmpty())
                    <p class="detail-muted">Đơn chưa có món.</p>
                @else
                    <div class="detail-scroll" tabindex="0" role="region" aria-label="Bảng món đã đặt">
                        <table aria-label="Món đã đặt">
                            <thead><tr><th scope="col">Món và tùy chọn</th><th scope="col" class="detail-number">SL</th><th scope="col" class="detail-number">Đơn giá</th><th scope="col" class="detail-number">Thành tiền</th></tr></thead>
                            <tbody>
                                @foreach ($order->items as $item)
                                    <tr>
                                        <td><div class="detail-product">
                                            @if ($image = $item->product?->imageUrl())
                                                <img src="{{ $image }}" alt="" loading="lazy" width="40" height="40">
                                            @endif
                                            <div>
                                                <strong>{{ $item->product_name }}</strong>
                                                @if ($item->variant_name)<div class="detail-muted">{{ $item->variant_name }}</div>@endif
                                                @foreach ($item->modifiers as $modifier)
                                                    <div class="detail-muted">{{ $modifier->option_name }}</div>
                                                @endforeach
                                                @if ($item->note)<div class="detail-note detail-muted">{{ $item->note }}</div>@endif
                                            </div>
                                        </div></td>
                                        <td class="detail-number">{{ $item->quantity }}</td>
                                        <td class="detail-number">{{ format_money($item->unit_price, $order->currency) }}</td>
                                        <td class="detail-number">{{ format_money($item->line_total, $order->currency) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot><tr><th scope="row" colspan="3">Tổng đơn</th><td class="detail-number"><strong>{{ $order->totalMoney()->format() }}</strong></td></tr></tfoot>
                        </table>
                    </div>
                @endif
            </x-filament::section>
            <x-filament::section heading="Tổng hợp thanh toán" icon="heroicon-o-credit-card">
                <dl class="detail-fields">
                    <div><dt>Phương thức</dt><dd>{{ $order->payment_method?->getLabel() ?? '—' }}</dd></div>
                    <div><dt>Tổng đơn</dt><dd>{{ $order->totalMoney()->format() }}</dd></div>
                    @if ($paid !== null)
                        <div><dt>Đã thu sau hoàn tiền</dt><dd>{{ $paid->format() }}</dd></div>
                        <div><dt>Còn phải thu</dt><dd>{{ $balance->format() }}</dd></div>
                    @else
                        <div><dt>Thu tiền qua</dt><dd>Hồ sơ thanh toán lưu trú</dd></div>
                    @endif
                </dl>
            </x-filament::section>
            @include('filament.details.payments')
        </div>
        <div class="detail-stack">
            <x-filament::section heading="Phục vụ" icon="heroicon-o-map-pin">
                <dl class="detail-fields">
                    <div><dt>Hình thức</dt><dd>{{ $order->type->getLabel() }}</dd></div>
                    @if ($order->type->requiresLocation())
                        <div><dt>{{ $order->type === \App\Enums\Order\OrderType::SiteDelivery ? 'Phòng / lều' : 'Bàn' }}</dt><dd>{{ $order->delivery_location ?: '—' }}</dd></div>
                    @endif
                    @if ($order->qrServiceLocation?->area)
                        <div><dt>Khu vực QR</dt><dd>{{ $order->qrServiceLocation->area }}</dd></div>
                    @endif
                    <div><dt>Đặt chỗ liên kết</dt><dd>
                        @if ($order->reservation && auth()->user()->can('view', $order->reservation))
                            <a href="{{ \App\Filament\Resources\Reservations\ReservationResource::getUrl('view', ['record' => $order->reservation]) }}">{{ $order->reservation->code }}</a>
                        @else
                            —
                        @endif
                    </dd></div>
                    @if ($order->createdBy)<div><dt>Nhân viên tạo đơn</dt><dd>{{ $order->createdBy->name }}</dd></div>@endif
                </dl>
            </x-filament::section>
            <x-filament::section heading="Khách và ghi chú" icon="heroicon-o-user">
                <dl class="detail-fields">
                    <div><dt>Khách hàng</dt><dd>{{ $order->customer_name ?: '—' }}</dd></div>
                    <div><dt>Số điện thoại</dt><dd>{{ $order->customer_phone ?: '—' }}</dd></div>
                </dl>
                @if ($order->notes)<p class="detail-note">{{ $order->notes }}</p>@endif
            </x-filament::section>
            @include('filament.details.timeline', [
                'events' => [
                    'Tạo đơn' => $order->created_at,
                    'Xác nhận đơn' => $order->confirmed_at,
                    'Bắt đầu pha chế' => $order->preparing_at,
                    'Sẵn sàng phục vụ' => $order->ready_at,
                    'Hoàn tất' => $order->completed_at,
                    'Đóng đơn' => $order->cancelled_at,
                ],
                'reason' => $order->cancellation_reason,
            ])
        </div>
    </div>
</div>
