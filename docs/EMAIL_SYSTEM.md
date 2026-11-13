# Hệ thống Email

## Luồng

```
Service (đặt chỗ, đơn, thanh toán…) ──► ActivityOccurred (sau commit)
        ├─► QueueActivityEmail ─► EmailService::queueFor ─► email_logs (unique dedupe_key) ─► job SendTemplatedEmail
        └─► QueueTelegramNotifications (xem TELEGRAM_INTEGRATION.md)
```

- Mỗi lần xảy ra sự kiện tạo **một** dòng `email_logs` với `dedupe_key` duy nhất → không bao giờ gửi trùng.
- Job `SendTemplatedEmail`: 4 lần thử, nghỉ 1 phút / 5 phút / 30 phút; thất bại cuối cùng ghi lỗi vào log.
- Nội dung được dựng **lúc gửi** từ dữ liệu thật trong DB (`ActivityContext`).
- Đặt chỗ, đặt món không chờ gửi email (hàng đợi, sau commit).

## Mẫu email (Admin → Quản lý Email & thông báo → Mẫu email)

| Nhóm | Mã mẫu |
|---|---|
| Tài khoản | `account.welcome`, `account.password_reset` |
| Đặt chỗ & lưu trú | `reservation.created`, `reservation.confirmed`, `reservation.cancelled`, `reservation.expired`, `reservation.checkin_reminder`, `reservation.checked_in`, `reservation.checkout_reminder`, `reservation.checked_out` (đính kèm hóa đơn PDF) |
| Đơn hàng | `order.created`, `order.preparing`, `order.ready`, `order.completed` (đính kèm hóa đơn), `order.cancelled` |
| Thanh toán | `payment.succeeded`, `payment.partial`, `payment.failed`, `payment.refunded` |
| Chăm sóc | `reservation.thank_you` (ngày sau khi trả phòng, mời đánh giá) |

Mẫu mặc định tiếng Việt được tạo khi migrate; `php artisan campe:email-templates:sync` thêm mẫu còn thiếu mà **không ghi đè** mẫu đã sửa. Có thể tạo mẫu cho sự kiện chưa có mẫu.

Chức năng: sửa tiêu đề/HTML/văn bản, bật/tắt, **Xem trước** (iframe sandbox, dữ liệu mẫu), **Gửi thử**, **Lịch sử gửi email** (lọc trạng thái/mẫu, **Gửi lại** khi lỗi; Quản lý chi nhánh thấy email của chi nhánh mình).

## Biến động

`{{customer_name}}`, `{{customer_email}}`, `{{customer_phone}}`, `{{reservation_code}}`, `{{reservation_date}}`,
`{{checkin_date}}`, `{{checkout_date}}`, `{{checkin_time}}`, `{{checkout_time}}`, `{{nights}}`, `{{guests}}`,
`{{branch_name}}`, `{{branch_phone}}`, `{{room_name}}`, `{{order_code}}`, `{{total_amount}}`, `{{paid_amount}}`,
`{{remaining_amount}}`, `{{payment_amount}}`, `{{payment_reference}}`, `{{payment_method}}`, `{{refund_amount}}`,
`{{payable_label}}`, `{{cancellation_reason}}`, `{{order_pickup_note}}`, `{{invoice_url}}`, `{{payment_qr_url}}`,
`{{reservation_url}}`, `{{checkin_url}}`, `{{order_url}}`, `{{review_url}}`, `{{reset_url}}`, `{{reset_expires_minutes}}`, `{{app_url}}`, `{{hotline}}`.

Khối do hệ thống tạo: `{{reservation_summary}}`, `{{order_summary}}`, `{{payment_summary}}`. Liên kết `class="button"` hiển thị thành nút.

## An toàn

- Mẫu là **dữ liệu**: thay thế chuỗi `{{tên}}`, không Blade/PHP; HTML được lọc (bỏ script, `on*`, `javascript:`) bằng Symfony HtmlSanitizer; giá trị biến được escape; biến lạ bị từ chối khi lưu.
- Liên kết đặt lại mật khẩu gửi ngay, **không** lưu vào `email_logs` hay hàng đợi, không gửi lại từ lịch sử.
- Chỉ email giao dịch; không có email quảng cáo (nếu thêm sau cần cơ chế đồng ý/hủy đăng ký).

## Nhắc lịch

`campe:stay-reminders` chạy mỗi giờ 7:00–20:00 (scheduler): nhắc nhận phòng (trước 1 ngày), nhắc trả phòng (sáng ngày trả), cảm ơn (ngày sau). Chạy lại không gửi trùng.

## SMTP

Cấu hình `MAIL_*` trong `.env` (SMTP của nhà cung cấp email). Không lưu SMTP trong Admin để tránh lộ mật khẩu qua giao diện.
