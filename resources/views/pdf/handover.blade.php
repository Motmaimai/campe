@php
    use App\Enums\Handover\SignerRole;
    use App\Enums\Handover\HandoverType;
    $checkout = $handover->type === HandoverType::CheckOut;
    $customerSig = $handover->signatureFor(SignerRole::Customer);
    $staffSig = $handover->signatureFor(SignerRole::Staff);
    $groups = $handover->items->groupBy(fn ($i) => $i->unit_name ?? '');
@endphp
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="utf-8">
<title>{{ $handover->type->getLabel() }} {{ $reservation->code }}</title>
<style>
    @page { margin: 14mm 13mm 18mm; }
    * { font-family: 'DejaVu Sans', sans-serif; }
    body { font-size: 8.8pt; color: #16291f; line-height: 1.4; }
    .muted { color: #5b6b62; } .small { font-size: 7.5pt; }
    table { width: 100%; border-collapse: collapse; }
    .brand { font-size: 16pt; font-weight: bold; color: #1f3d2f; }
    .title { font-size: 13.5pt; font-weight: bold; text-align: right; color: #1f3d2f; }
    .box td { padding: 3px 6px; vertical-align: top; }
    .label { font-size: 7pt; color: #5b6b62; text-transform: uppercase; }
    .items th { background: #1f3d2f; color: #fdfbf6; font-size: 7.8pt; padding: 5px 6px; text-align: left; }
    .items td { padding: 4px 6px; border-bottom: 1px solid #e7ece9; vertical-align: top; }
    .unit td { background: #eef4ef; font-weight: bold; }
    .diff td { background: #fbeadb; }
    .num { text-align: center; }
    .sig { border: 1px solid #d9e2dc; padding: 6px; height: 34mm; vertical-align: top; }
    .sig img { max-height: 22mm; max-width: 60mm; }
    .footer { position: fixed; bottom: -11mm; left: 0; right: 0; text-align: center; font-size: 6.8pt; color: #7a8a81; }
    .badge { padding: 1px 6px; border-radius: 8px; font-size: 7.5pt; font-weight: bold; background: #e3efe6; color: #1f5d3a; }
    .warn { background: #fbeadb; color: #a65f2c; }
</style>
</head>
<body>
<div class="footer">Biên bản điện tử {{ $handover->uuid }} · phiên bản {{ $handover->version }} · SHA-256 nội dung: {{ $handover->document_hash }}</div>

<table>
    <tr>
        <td><div class="brand">Campe</div><div class="muted">{{ $reservation->branch->name }}</div><div class="small muted">{{ $reservation->branch->address }}</div></td>
        <td class="title">BIÊN BẢN {{ mb_strtoupper($checkout ? 'kiểm tra trả phòng' : 'bàn giao nhận phòng') }}<br>
            <span class="badge {{ $handover->status->value === 'disputed' ? 'warn' : '' }}">{{ $handover->status->getLabel() }}</span></td>
    </tr>
</table>

<table class="box" style="margin-top:8px;border:1px solid #d9e2dc">
    <tr>
        <td><div class="label">Mã đặt chỗ</div>{{ $reservation->code }}</td>
        <td><div class="label">Khách</div>{{ $reservation->guest_name }}</td>
        <td><div class="label">Chỗ ở</div>{{ $reservation->accommodationType->name }} — {{ $handover->items->pluck('unit_name')->filter()->unique()->join(', ') ?: '—' }}</td>
    </tr>
    <tr>
        <td><div class="label">Nhận phòng</div>{{ $reservation->check_in->format('d/m/Y') }}</td>
        <td><div class="label">Trả phòng</div>{{ $reservation->check_out->format('d/m/Y') }}</td>
        <td><div class="label">Nhân viên lập</div>{{ $handover->createdBy?->name ?? '—' }}</td>
    </tr>
</table>

<table class="items" style="margin-top:10px">
    <thead>
        <tr>
            <th>Tài sản</th><th>ĐVT</th>
            @if ($checkout)<th class="num">SL khi nhận</th><th>Tình trạng khi nhận</th>@else<th class="num">SL chuẩn</th>@endif
            <th class="num">SL thực tế</th><th>Tình trạng</th><th>Ghi chú</th>
        </tr>
    </thead>
    <tbody>
    @foreach ($groups as $unitName => $items)
        @if ($unitName !== '')<tr class="unit"><td colspan="{{ $checkout ? 7 : 6 }}">{{ $unitName }}</td></tr>@endif
        @foreach ($items as $item)
            <tr @class(['diff' => $checkout && $item->differs()])>
                <td>{{ $item->name }}@if ($item->category)<br><span class="small muted">{{ $item->category }}</span>@endif</td>
                <td>{{ $item->unit }}</td>
                <td class="num">{{ $item->expected_quantity }}</td>
                @if ($checkout)<td>{{ $item->expected_condition?->getLabel() ?? '—' }}</td>@endif
                <td class="num">{{ $item->actual_quantity ?? '—' }}</td>
                <td>{{ $item->condition?->getLabel() ?? '—' }}</td>
                <td>{{ $item->notes }}
                    @foreach (($item->photo_paths ?? []) as $p)
                        @if ($src = $photo($p))<img src="{{ $src }}" style="height:16mm;margin:2px 2px 0 0">@endif
                    @endforeach
                </td>
            </tr>
        @endforeach
    @endforeach
    </tbody>
</table>

@if ($handover->incidents->isNotEmpty())
    <p style="margin-top:10px;font-weight:bold">Bất thường ghi nhận</p>
    <table class="items">
        <thead><tr><th>Tài sản</th><th>Loại</th><th>Trước → Sau</th><th>Trạng thái</th></tr></thead>
        <tbody>
        @foreach ($handover->incidents as $incident)
            <tr><td>{{ $incident->item_name }}</td><td>{{ $incident->kind->getLabel() }}</td>
                <td>{{ $incident->before_quantity }} / {{ $incident->before_condition?->getLabel() }} → {{ $incident->after_quantity }} / {{ $incident->after_condition?->getLabel() }}</td>
                <td>{{ $incident->status->getLabel() }}</td></tr>
        @endforeach
        </tbody>
    </table>
    <p class="small muted">Việc ghi nhận bất thường không đồng nghĩa với việc quy trách nhiệm; mọi khoản phí (nếu có) cần quản lý phê duyệt.</p>
@endif

<p style="margin-top:10px;font-weight:bold">Điều khoản</p>
<p class="small" style="white-space:pre-line">{{ $handover->terms }}</p>

@if ($handover->customer_comment)
    <p style="margin-top:6px"><b>Ý kiến của khách:</b> {{ $handover->customer_comment }}</p>
@endif

<table style="margin-top:10px">
    <tr>
        @foreach ([[SignerRole::Customer, $customerSig, 'KHÁCH'], [SignerRole::Staff, $staffSig, 'NHÂN VIÊN']] as [$role, $sig, $title])
            <td class="sig" style="width:50%">
                <div class="label">{{ $title }}</div>
                @if ($sig)
                    @if ($src = $signatureImage($sig))<img src="{{ $src }}">@endif
                    <div><b>{{ $sig->signer_name }}</b></div>
                    <div class="small muted">{{ $sig->signed_at->setTimezone($tz)->format('H:i d/m/Y') }} ({{ $sig->signed_at->utc()->format('Y-m-d H:i:s') }} UTC) · {{ $sig->method->getLabel() }}</div>
                @elseif ($role === SignerRole::Customer && $handover->customer_refused)
                    <div style="color:#a65f2c;margin-top:8mm"><b>Khách không đồng ý và không ký.</b></div>
                @elseif ($role === SignerRole::Customer && $handover->customer_absent)
                    <div style="color:#a65f2c;margin-top:8mm"><b>Khách vắng mặt khi kiểm tra.</b></div>
                @else
                    <div class="muted" style="margin-top:8mm">Chưa ký</div>
                @endif
            </td>
        @endforeach
    </tr>
</table>
</body>
</html>
