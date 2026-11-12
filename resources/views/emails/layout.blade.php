<!DOCTYPE html>
<html lang="vi" xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="x-apple-disable-message-reformatting">
<title>{{ $subject }}</title>
<style>
    @media (max-width: 620px) { .container { width: 100% !important; } .px { padding-left: 20px !important; padding-right: 20px !important; } }
    body { margin: 0; padding: 0; }
    p { margin: 0 0 14px; }
</style>
</head>
<body style="margin:0;padding:0;background:#f7f2e8;font-family:'Be Vietnam Pro',Arial,Helvetica,sans-serif;color:#16291f;font-size:15px;line-height:1.6">
<div style="display:none;max-height:0;overflow:hidden">{{ $subject }}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f7f2e8">
    <tr><td align="center" style="padding:24px 12px">
        <table role="presentation" class="container" width="600" cellpadding="0" cellspacing="0" style="width:600px;max-width:600px;background:#ffffff;border-radius:16px;overflow:hidden">
            <tr><td class="px" style="background:#1f3d2f;padding:22px 32px">
                <table role="presentation" cellpadding="0" cellspacing="0"><tr>
                    <td style="width:40px;height:40px;background:#fdfbf6;border-radius:10px;text-align:center;font-size:22px;line-height:40px">⛺</td>
                    <td style="padding-left:12px">
                        <div style="color:#fdfbf6;font-size:20px;font-weight:700;line-height:1.2">Campe</div>
                        <div style="color:#e9b27f;font-size:11px;letter-spacing:1px;text-transform:uppercase">Cắm trại &amp; Cà phê</div>
                    </td>
                </tr></table>
            </td></tr>
            <tr><td class="px" style="padding:30px 32px 10px">
                {!! $body !!}
            </td></tr>
            <tr><td class="px" style="padding:18px 32px 28px;border-top:1px solid #eef2ef;color:#5b6b62;font-size:12.5px;line-height:1.6">
                Campe — Cắm trại &amp; Cà phê · <a href="{{ $appUrl }}" style="color:#2f5d46">{{ preg_replace('#^https?://#', '', $appUrl) }}</a>@if ($hotline) · Hotline {{ $hotline }}@endif<br>
                Bạn nhận email này vì có giao dịch với Campe. Đây là email tự động về giao dịch của bạn, không chứa quảng cáo.
            </td></tr>
        </table>
    </td></tr>
</table>
</body>
</html>
