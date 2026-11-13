# Thanh toán VietQR & hóa đơn

## Tổng quan

| Thành phần | Vị trí |
|---|---|
| Tạo payload VietQR (EMVCo NAPAS, CRC-16) | `App\Support\VietQr` — đã đối chiếu vector chuẩn (`tests/Unit/VietQrTest.php`) |
| Cổng VietQR + xác minh webhook SePay | `App\Services\Payment\Gateways\VietQrGateway` |
| Cấu hình (DB, mã hóa) | `payment_settings`, `PaymentSettingsService`, Admin → Hệ thống → Cấu hình thanh toán |
| Hồ sơ lưu trú (folio) | `App\Services\Stay\FolioService` |
| Thanh toán số còn thiếu / một phần / thu tại quầy | `PaymentService::createBalancePayment`, `openBalancePayment`, `recordDeskPayment` |
| Hóa đơn PDF | `InvoiceService`, `InvoicePdf`, `resources/views/pdf/invoice.blade.php` |

## Cấu hình

**Admin → Hệ thống → Cấu hình thanh toán** (chỉ Quản trị hệ thống):

- *Cấu hình cho*: **Tài khoản mặc định** hoặc từng **chi nhánh** (tài khoản nhận riêng).
  Chi nhánh không có tài khoản riêng (hoặc đang tắt) dùng tài khoản mặc định.
- Ngân hàng (BIN NAPAS), số tài khoản, chủ tài khoản.
- **Tiền tố nội dung chuyển khoản** (≤ 10 ký tự không dấu): nội dung = `TIỀNTỐ CPAYxxxxxxxxxx`.
- **QR kiểm tra** 10.000 ₫ để quét thử bằng app ngân hàng trước khi bật.
- **Khóa API SePay** (chỉ ở tài khoản mặc định): bật tự động xác nhận.

`CAMPE_VIETQR_*` trong `.env` chỉ được chép vào DB **một lần** khi chạy migration tạo bảng.

## QR động theo từng khoản

Mỗi khoản thu là một bản ghi `payments` có mã `CPAY…` riêng và số tiền cố định:

| Mục đích (`payments.purpose`) | Khi nào |
|---|---|
| `initial` | Khi đặt chỗ / đặt món (toàn bộ số tiền) |
| `balance` | Khách trả **số còn thiếu** hoặc **một phần** (≥ 10.000 ₫) từ trang chuyến đi, nhận phòng, trả phòng, hoặc QR trên hóa đơn PDF |
| `desk` | Quản lý chi nhánh ghi nhận tiền đã thu tại quầy |

Số tiền luôn tính trên server từ folio: tiền phòng + đồ uống "ghi vào hóa đơn lưu trú"
+ phụ phí − giảm giá − tiền đã thu. Khách chỉ có thể chọn **nhỏ hơn** số còn thiếu.

## Xác minh giao dịch (SePay)

`POST /payments/webhooks/vietqr`, header `Authorization: Apikey <khóa>`:

1. So khớp khóa (thời gian hằng định); sai → 400, không ghi gì.
2. Bỏ qua giao dịch tiền ra (`transferType != in`) hoặc không có mã `CPAY…` (vẫn trả 200 để SePay không gửi lại).
3. Chống trùng theo `(gateway, event_id = sepay:<id>)`.
4. Khóa dòng `payments`, đối chiếu **đúng số tiền**: sai → ghi nhật ký `payment.amount_mismatch`, không xác nhận.
5. Thành công → `PaymentSucceeded` → xác nhận đặt chỗ / chuyển đơn tới quầy; nếu folio đã đủ, các lần thu còn mở bị đóng.
6. Chuyển khoản lần hai cho mã đã thanh toán → `payment.duplicate_capture_requires_review`.

Quét QR **không** làm thay đổi trạng thái: chỉ webhook đã xác minh hoặc nhân viên ghi nhận mới đánh dấu "đã thanh toán".

Không có SePay: Quản lý chi nhánh đối soát sao kê và dùng **Ghi nhận thanh toán** (đặt chỗ) / **Đã nhận chuyển khoản VietQR** (đơn hàng). Giữ chỗ khi đó là 12 giờ, đơn đồ uống chờ 30 phút.

## Trạng thái

- `payments.status`: Chờ thanh toán · Đã thanh toán · Thất bại · Đã hủy · Hết hạn · Hoàn tiền một phần · Đã hoàn tiền.
- `BalanceStatus` (của đặt chỗ/đơn, tính toán): Chờ thanh toán · Thanh toán một phần · Đã thanh toán · Đã hoàn tiền.

## Đối soát

- Admin → Thanh toán → tab **Chuyển khoản cần đối soát** (chuyển khoản/VietQR đang chờ).
- `payment_events` lưu nguyên payload mọi webhook; Nhật ký thao tác ghi sai số tiền, chuyển trùng, tiền về muộn.

## Hóa đơn PDF

- Mã `HD-YYMM-#####`, loại: **Hóa đơn đặt chỗ** (trước nhận phòng), **Hóa đơn trả phòng** (đang/đã lưu trú, gồm đồ uống và phụ phí), **Hóa đơn đơn hàng**.
- Mỗi lần mở/tải, nếu số liệu thay đổi thì phát hành phiên bản mới (bản cũ vẫn lưu).
- Còn nợ → in **VietQR** cho đúng số còn thiếu (khoản `balance` riêng); đã đủ → dấu **ĐÃ THANH TOÁN**.
- A4, font DejaVu Sans (đủ dấu tiếng Việt), in trực tiếp, tải xuống, chia sẻ trên điện thoại.
- Ghi rõ: *hóa đơn dịch vụ nội bộ, không phải hóa đơn điện tử (GTGT)*. Xuất hóa đơn điện tử hợp lệ cần tích hợp nhà cung cấp được cấp phép.
- Đường dẫn: `/invoices/stay/{mã đặt chỗ}`, `/invoices/order/{mã đơn}` (`?download=1` để tải). Chủ đơn hoặc nhân viên của chi nhánh; người khác nhận 404.
