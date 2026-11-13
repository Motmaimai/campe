@php
    $money = fn ($v) => format_money($v, $invoice->currency);
    $issued = $invoice->issued_at->setTimezone($tz);
@endphp
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="utf-8">
<title>{{ $invoice->type->getLabel() }} {{ $invoice->code }}</title>
<style>
    @page { margin: 16mm 14mm 18mm; }
    * { font-family: 'DejaVu Sans', sans-serif; }
    body { font-size: 9.5pt; color: #16291f; line-height: 1.45; }
    .muted { color: #5b6b62; }
    .small { font-size: 8pt; }
    table { width: 100%; border-collapse: collapse; }
    .head td { vertical-align: top; }
    .brand { font-size: 17pt; font-weight: bold; color: #1f3d2f; }
    .doc-title { font-size: 15pt; font-weight: bold; text-align: right; color: #1f3d2f; }
    .badge { display: inline-block; padding: 2px 8px; border-radius: 10px; font-size: 8pt; font-weight: bold; }
    .paid { background: #e3efe6; color: #1f5d3a; }
    .due { background: #fbeadb; color: #a65f2c; }
    .box { border: 1px solid #d9e2dc; border-radius: 6px; padding: 8px 10px; }
    .label { font-size: 7.5pt; color: #5b6b62; text-transform: uppercase; }
    .items th { background: #1f3d2f; color: #fdfbf6; font-size: 8.5pt; padding: 6px 8px; text-align: left; }
    .items td { padding: 6px 8px; border-bottom: 1px solid #e7ece9; vertical-align: top; }
    .items tr:nth-child(even) td { background: #f7f9f8; }
    .num { text-align: right; white-space: nowrap; }
    .totals td { padding: 4px 8px; }
    .grand td { font-size: 11.5pt; font-weight: bold; border-top: 2px solid #1f3d2f; padding-top: 7px; }
    .balance td { font-weight: bold; color: #a65f2c; }
    .stamp { border: 3px solid #2f7a4b; color: #2f7a4b; font-size: 16pt; font-weight: bold; padding: 6px 14px; text-align: center; border-radius: 6px; transform: rotate(-6deg); width: 190px; margin: 6px auto 0; }
    .footer { position: fixed; bottom: -10mm; left: 0; right: 0; text-align: center; font-size: 7.5pt; color: #7a8a81; }
</style>
</head>
<body>
<div class="footer">Hóa đơn dịch vụ nội bộ của Campe — không phải hóa đơn điện tử (hóa đơn GTGT). Mã {{ $invoice->code }} · In lúc {{ now($tz)->format('H:i d/m/Y') }}</div>

<table class="head">
    <tr>
        <td style="width: 55%">
            <table><tr>
                <td style="width: 46px"><img src="{{ $logo }}" width="40" height="40" alt="Campe"></td>
                <td>
                    <div class="brand">Campe</div>
                    <div class="muted small">Cắm trại &amp; Cà phê</div>
                </td>
            </tr></table>
            <div style="margin-top: 8px">
                <strong>{{ $branch->name }}</strong><br>
                <span class="muted">{{ $branch->address }}@if ($branch->province), {{ $branch->province->name }}@endif</span><br>
                @if ($branch->phone)<span class="muted">ĐT: {{ $branch->phone }}</span>@endif
                @if ($branch->email)<span class="muted"> · {{ $branch->email }}</span>@endif
            </div>
        </td>
        <td style="width: 45%; text-align: right">
            <div class="doc-title">{{ mb_strtoupper($invoice->type->getLabel()) }}</div>
            <div style="margin-top: 4px">Số: <strong>{{ $invoice->code }}</strong></div>
            <div class="muted">Ngày lập: {{ $issued->format('H:i d/m/Y') }}</div>
            @if ($reference)<div class="muted">{{ $reference }}</div>@endif
            @if ($invoice->issuer)<div class="muted">Người lập: {{ $invoice->issuer->name }}</div>@endif
            <div style="margin-top: 6px">
                @if ($invoice->isPaid())
                    <span class="badge paid">ĐÃ THANH TOÁN</span>
                @else
                    <span class="badge due">CÒN PHẢI THANH TOÁN {{ $money($invoice->balance_due) }}</span>
                @endif
            </div>
        </td>
    </tr>
</table>

<table style="margin-top: 14px">
    <tr>
        <td style="width: 50%; padding-right: 6px; vertical-align: top">
            <div class="box">
                <div class="label">Khách hàng</div>
                <strong>{{ $invoice->customer_name }}</strong><br>
                @if ($invoice->customer_phone)<span class="muted">{{ $invoice->customer_phone }}</span><br>@endif
                @if ($invoice->customer_email)<span class="muted">{{ $invoice->customer_email }}</span>@endif
            </div>
        </td>
        <td style="width: 50%; padding-left: 6px; vertical-align: top">
            <div class="box">
                @if ($stay)
                    <div class="label">Lưu trú</div>
                    <strong>{{ $stay->accommodationType->name }}</strong> × {{ $stay->quantity }} · {{ $stay->guests }} khách<br>
                    <span class="muted">Nhận phòng {{ $stay->check_in->format('d/m/Y') }} · Trả phòng {{ $stay->check_out->format('d/m/Y') }} ({{ $stay->nights }} đêm)</span>
                @else
                    <div class="label">Thanh toán</div>
                    <strong>{{ $invoice->payment_methods }}</strong>
                @endif
            </div>
        </td>
    </tr>
</table>

<table class="items" style="margin-top: 14px">
    <thead>
        <tr>
            <th style="width: 6%">#</th>
            <th>Nội dung</th>
            <th class="num" style="width: 9%">SL</th>
            <th class="num" style="width: 17%">Đơn giá</th>
            <th class="num" style="width: 18%">Thành tiền</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($invoice->lines as $i => $line)
            @php $negative = $line['group'] === 'discount'; @endphp
            <tr>
                <td class="muted">{{ $i + 1 }}</td>
                <td>{{ $line['description'] }}</td>
                <td class="num">{{ $line['quantity'] }}</td>
                <td class="num">{{ $negative ? '−' : '' }}{{ $money($line['unit_price']) }}</td>
                <td class="num">{{ $negative ? '−' : '' }}{{ $money($line['amount']) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<table style="margin-top: 10px">
    <tr>
        <td style="width: 52%; vertical-align: top; padding-right: 10px">
            @if ($qr)
                <div class="box">
                    <table><tr>
                        <td style="width: 120px; vertical-align: top"><img src="{{ $qr['image'] }}" width="115" height="115" alt="VietQR"></td>
                        <td style="vertical-align: top; padding-left: 8px" class="small">
                            <strong style="font-size: 9pt">Quét VietQR để thanh toán</strong><br>
                            Ngân hàng: <strong>{{ $qr['details']['Bank'] ?? '' }}</strong><br>
                            Số TK: <strong>{{ $qr['details']['Account number'] ?? '' }}</strong><br>
                            Chủ TK: {{ $qr['details']['Account name'] ?? '' }}<br>
                            Số tiền: <strong>{{ $qr['details']['Amount'] ?? '' }}</strong><br>
                            Nội dung: <strong>{{ $qr['details']['Transfer content'] ?? '' }}</strong>
                        </td>
                    </tr></table>
                </div>
            @elseif ($invoice->isPaid())
                <div class="stamp">ĐÃ THANH TOÁN</div>
            @endif
        </td>
        <td style="width: 48%; vertical-align: top">
            <table class="totals">
                <tr><td class="muted">Tổng tiền dịch vụ</td><td class="num">{{ $money($invoice->subtotal) }}</td></tr>
                @if ((float) $invoice->surcharge_total > 0)<tr><td class="muted">Phụ phí / dịch vụ phát sinh</td><td class="num">{{ $money($invoice->surcharge_total) }}</td></tr>@endif
                @if ((float) $invoice->discount_total > 0)<tr><td class="muted">Chiết khấu</td><td class="num">−{{ $money($invoice->discount_total) }}</td></tr>@endif
                <tr class="grand"><td>Tổng thanh toán</td><td class="num">{{ $money($invoice->total) }}</td></tr>
                <tr><td class="muted">Đã thanh toán</td><td class="num">{{ $money($invoice->paid_total) }}</td></tr>
                <tr class="balance"><td>Còn phải thanh toán</td><td class="num">{{ $money($invoice->balance_due) }}</td></tr>
                <tr><td class="muted small" colspan="2">Phương thức: {{ $invoice->payment_methods }}</td></tr>
            </table>
        </td>
    </tr>
</table>

<p class="muted small" style="margin-top: 18px">Cảm ơn bạn đã lựa chọn Campe. Mọi thắc mắc về hóa đơn, vui lòng liên hệ {{ $branch->phone ?: config('campe.brand.hotline') }}@if ($branch->email) hoặc {{ $branch->email }}@endif.</p>
</body>
</html>
