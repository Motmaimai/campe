@foreach (['Kỳ lưu trú' => $stay, 'Tổng hợp thanh toán' => $totals] as $heading => $rows)
    <h2 style="margin:24px 0 8px;font-size:18px;line-height:1.35;color:#1e3b2e">{{ $heading }}</h2>
    <table width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e1e8e3;border-radius:10px;font-size:14px">
        @foreach ($rows as $label => $value)
            <tr>
                <th scope="row" align="left" style="padding:8px 12px;font-weight:normal;color:#4e6256;border-bottom:1px solid #eef2ef">{{ $label }}</th>
                <td align="right" style="padding:8px 12px;font-weight:bold;color:#1e3b2e;border-bottom:1px solid #eef2ef">{{ $value }}</td>
            </tr>
        @endforeach
    </table>
@endforeach

@foreach (['Chi tiết ghi vào hồ sơ lưu trú' => $details, 'Lịch sử giao dịch' => $payments, 'Biên bản bàn giao' => $documents] as $heading => $entries)
    @continue($heading === 'Chi tiết ghi vào hồ sơ lưu trú' && count($entries) === 0)
    <h2 style="margin:24px 0 8px;font-size:18px;line-height:1.35;color:#1e3b2e">{{ $heading }}</h2>
    @forelse ($entries as $entry)
        <p style="margin:0;padding:9px 0;border-bottom:1px solid #eef2ef;font-size:14px">
            <strong>{{ $entry['title'] }}</strong><br>
            <span style="color:#4e6256;overflow-wrap:anywhere">{{ $entry['detail'] }}</span>
            @if (isset($entry['url']))
                <br><a style="color:#23533b" href="{{ $entry['url'] }}">Tải PDF {{ mb_strtolower($entry['title']) }}</a>
            @endif
        </p>
    @empty
        <p style="margin:0;font-size:14px;color:#4e6256">Chưa có dữ liệu trong hồ sơ này.</p>
    @endforelse
@endforeach

<p style="margin:18px 0 4px;font-size:14px"><a style="color:#23533b" href="{{ $invoiceUrl }}">Xem hóa đơn lưu trú</a></p>
<p style="margin:0 0 20px;font-size:13px;color:#4e6256">Đăng nhập bằng tài khoản đã đặt chỗ để mở hóa đơn và tải biên bản PDF.</p>
