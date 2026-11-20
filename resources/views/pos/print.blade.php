@php
    use App\Enums\Payment\PaymentStatus;
    use App\Support\Money;
    $tz = $order->branch->timezone;
    $captured = $order->payments->filter(fn ($p) => in_array($p->status, PaymentStatus::capturedCases(), true));
    $cash = $captured->first(fn ($p) => $p->tendered_amount !== null);
    $paid = $captured->isNotEmpty();
    $width = $paper === 58 ? '48mm' : '72mm';
@endphp
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <title>{{ $kind === 'kitchen' ? 'Phiếu pha chế' : 'Hóa đơn' }} {{ $order->code }}</title>
    <meta name="robots" content="noindex">
    <style>
        @page { size: {{ $paper }}mm auto; margin: 0; }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; background: #fff; color: #000; }
        body { font-family: 'Be Vietnam Pro', 'Segoe UI', Arial, sans-serif; font-size: {{ $paper === 58 ? '11px' : '12px' }}; line-height: 1.35; }
        .ticket { width: {{ $width }}; margin: 0 auto; padding: 3mm 0; }
        .c { text-align: center; } .r { text-align: right; } .b { font-weight: 700; }
        .big { font-size: 1.5em; font-weight: 700; } .muted { color: #333; }
        hr { border: 0; border-top: 1px dashed #000; margin: 2mm 0; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; padding: 0.4mm 0; }
        .meta td:first-child { white-space: nowrap; padding-right: 2mm; }
        .qty { width: 2.2em; font-weight: 700; }
        .opt { padding-left: 2.2em; font-size: 0.92em; }
        .k-item { font-size: 1.25em; font-weight: 700; }
        .k-opt { font-size: 1.1em; padding-left: 1.6em; }
        .stamp { border: 1.5px solid #000; display: inline-block; padding: 0.5mm 2mm; font-weight: 700; letter-spacing: .05em; }
        @media screen { body { background: #eee; } .ticket { background: #fff; padding: 4mm; margin: 6mm auto; } }
    </style>
</head>
<body>
<div class="ticket">
@if ($kind === 'kitchen')
    <div class="c b">PHIẾU PHA CHẾ</div>
    <div class="c big">{{ $order->code }}</div>
    <div class="c b">{{ mb_strtoupper($order->type->getLabel()) }}{{ $order->delivery_location ? ' · '.$order->delivery_location : '' }}</div>
    <div class="c muted">{{ $order->created_at->timezone($tz)->format('H:i d/m/Y') }}@if ($order->createdBy) · {{ $order->createdBy->name }}@endif</div>
    <hr>
    @foreach ($order->items as $item)
        <div class="k-item">{{ $item->quantity }} × {{ $item->product_name }}@if ($item->variant_name) ({{ $item->variant_name }})@endif</div>
        @foreach ($item->modifiers as $m)
            <div class="k-opt">+ {{ $m->option_name }}</div>
        @endforeach
        @if ($item->note)<div class="k-opt">» {{ $item->note }}</div>@endif
    @endforeach
    @if ($order->notes)<hr><div class="b">Ghi chú: {{ $order->notes }}</div>@endif
    <hr>
    <div class="c muted">{{ $order->items->sum('quantity') }} món</div>
@else
    <div class="c b" style="font-size:1.3em">{{ $order->branch->name }}</div>
    @if ($order->branch->address)<div class="c muted">{{ $order->branch->address }}</div>@endif
    @if ($order->branch->phone)<div class="c muted">ĐT: {{ $order->branch->phone }}</div>@endif
    <hr>
    <div class="c b">HÓA ĐƠN BÁN HÀNG</div>
    <table class="meta">
        <tr><td>Mã đơn</td><td class="r b">{{ $order->code }}</td></tr>
        <tr><td>Thời gian</td><td class="r">{{ $order->created_at->timezone($tz)->format('H:i d/m/Y') }}</td></tr>
        <tr><td>Thu ngân</td><td class="r">{{ $order->createdBy?->name ?? '—' }}</td></tr>
        <tr><td>Hình thức</td><td class="r">{{ $order->type->getLabel() }}{{ $order->delivery_location ? ' · '.$order->delivery_location : '' }}</td></tr>
    </table>
    <hr>
    <table>
        @foreach ($order->items as $item)
            <tr><td colspan="3" class="b">{{ $item->product_name }}@if ($item->variant_name) ({{ $item->variant_name }})@endif</td></tr>
            @foreach ($item->modifiers as $m)
                <tr><td colspan="2" class="opt">+ {{ $m->option_name }}</td><td class="r opt">@if ((float) $m->price_delta > 0){{ format_money($m->price_delta) }}@endif</td></tr>
            @endforeach
            <tr>
                <td class="qty">{{ $item->quantity }}×</td>
                <td>{{ format_money($item->unit_price) }}</td>
                <td class="r b">{{ format_money($item->line_total) }}</td>
            </tr>
        @endforeach
    </table>
    <hr>
    <table class="meta">
        <tr><td>Tạm tính</td><td class="r">{{ format_money($order->subtotal) }}</td></tr>
        @if ((float) $order->discount_total > 0)
            <tr><td>Giảm giá</td><td class="r">−{{ format_money($order->discount_total) }}</td></tr>
        @endif
        <tr><td class="b" style="font-size:1.25em">TỔNG CỘNG</td><td class="r b" style="font-size:1.25em">{{ format_money($order->total) }}</td></tr>
        @if ((float) $order->tax_total > 0)
            <tr><td class="muted">Đã gồm VAT</td><td class="r muted">{{ format_money($order->tax_total) }}</td></tr>
        @endif
        <tr><td>Thanh toán</td><td class="r">{{ $order->payment_method->getLabel() }}{{ $order->reservation ? ' · '.$order->reservation->code : '' }}</td></tr>
        @if ($cash)
            <tr><td>Khách đưa</td><td class="r">{{ format_money($cash->tendered_amount) }}</td></tr>
            <tr><td>Tiền thối</td><td class="r">{{ Money::of((string) $cash->tendered_amount)->minus(Money::of((string) $cash->amount))->format() }}</td></tr>
        @endif
    </table>
    <hr>
    <div class="c">
        @if ($order->isChargedToStay())
            <span class="stamp">GHI VÀO HÓA ĐƠN LƯU TRÚ</span>
        @elseif ($paid)
            <span class="stamp">ĐÃ THANH TOÁN</span>
        @else
            <span class="stamp">CHƯA THANH TOÁN</span>
        @endif
    </div>
    <div class="c" style="margin-top:2mm">Cảm ơn quý khách — hẹn gặp lại!</div>
    <div class="c muted" style="font-size:.85em">Phiếu thu nội bộ, không phải hóa đơn GTGT.</div>
@endif
</div>
@if (request()->boolean('autoprint'))
    <script>window.addEventListener('load', () => window.print());</script>
@endif
</body>
</html>
