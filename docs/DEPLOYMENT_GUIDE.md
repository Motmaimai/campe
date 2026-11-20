# Hướng dẫn triển khai

## Yêu cầu

PHP 8.3 (ext: gd, mbstring, intl, pdo_mysql), Composer 2, Node 20+, MySQL 8 / MariaDB 10.6+, Redis (khuyến nghị cho queue), HTTPS.

## Cài đặt / cập nhật

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan campe:email-templates:sync
php artisan optimize
```

- **Không** chạy `--seed` trên production (seeder demo bị chặn ở production).
- Migration của đợt này **chỉ thêm** bảng/cột: `payment_settings` (+ `branch_id`), `orders.reservation_id`, cột nhận/trả phòng trên `reservations`, `payments.purpose`, `stay_charges`, `invoices`, `email_templates`, `email_logs`, `telegram_channels`, `telegram_messages`.
- Đợt POS (2026-11-19): thêm `orders.channel`, `orders.created_by`, `payments.tendered_amount`; nới `orders.user_id` thành NULL được (không xóa dữ liệu). Máy quầy cần máy in nhiệt cài làm máy in của trình duyệt (khổ 58/80 mm, lề 0).
- Đợt trang chủ động (2026-11-20): thêm bảng `homepage_settings` (không sửa bảng cũ). Mặc định *Tự động* → site đang có ≥2 cơ sở công khai giữ nguyên trang chủ hiện tại.
- Đợt Staff Portal (2026-11-21): thêm bảng `inventory_templates(_items)`, `room_handovers`, `room_handover_items`, `room_handover_signatures`, `room_inspection_incidents` (chỉ thêm). Nhân viên chi nhánh đăng nhập ở `/login` và vào `/staff`; `/admin` chỉ dành cho quản lý. Ảnh/chữ ký/PDF biên bản lưu ở `storage/app/private` — cần sao lưu thư mục này.
- 2026-11-22: thêm cột `payments.proof_path` (ảnh giao dịch thu tại quầy, lưu `storage/app/private`).
- Giữ nguyên `APP_KEY`: cấu hình thanh toán và Bot Token được mã hóa bằng khóa này.

## Biến môi trường chính

| Biến | Ghi chú |
|---|---|
| `APP_URL` | Dùng trong email, hóa đơn, webhook |
| `QUEUE_CONNECTION` | `database` hoặc `redis` (email, Telegram chạy qua queue) |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | SMTP gửi email |
| `CAMPE_PUBLIC_LOCALE`, `CAMPE_ADMIN_LOCALE` | Mặc định `vi` |
| `CAMPE_VIETQR_*`, `CAMPE_SEPAY_WEBHOOK_TOKEN` | Chỉ để chép vào DB lần đầu; sau đó sửa trong Admin |
| `CAMPE_HOLD_MINUTES_VIETQR`, `CAMPE_HOLD_MINUTES_VIETQR_MANUAL`, `CAMPE_ORDER_MANUAL_PAYMENT_WINDOW_MINUTES` | Thời gian giữ chỗ/chờ thanh toán |

Telegram (Bot Token, Chat ID) cấu hình hoàn toàn trong Admin.

## Tiến trình nền

```bash
# Queue worker (supervisor/systemd), luôn chạy:
php artisan queue:work --tries=4 --backoff=60 --max-time=3600

# Scheduler (cron mỗi phút):
* * * * * cd /path/to/campe && php artisan schedule:run >> /dev/null 2>&1
```

Scheduler chạy: hết hạn giữ chỗ, hủy đơn chưa thanh toán (mỗi phút), nhắc nhận/trả phòng & cảm ơn (mỗi giờ 7:00–20:00).
Sau mỗi lần deploy: `php artisan queue:restart`.

## Kết nối bên ngoài

| Dịch vụ | Việc cần làm |
|---|---|
| VietQR | Admin → Cấu hình thanh toán: ngân hàng, số TK, chủ TK; quét QR kiểm tra; bật |
| SePay (tùy chọn) | Webhook `https://<tên-miền>/payments/webhooks/vietqr`, xác thực *API Key*, dán cùng khóa vào Admin |
| SMTP | Điền `MAIL_*`; gửi thử từ Admin → Mẫu email → Gửi thử |
| Telegram | Tạo bot, thêm vào nhóm, khai báo kênh trong Admin, Kiểm tra kết nối, Gửi thử |

Máy chủ cần ra Internet tới `api.telegram.org` và máy chủ SMTP; SePay cần gọi được tới máy chủ qua HTTPS.

## Phụ thuộc bên thứ ba / giới hạn

- Hóa đơn PDF là **hóa đơn dịch vụ nội bộ**; hóa đơn điện tử theo quy định thuế cần nhà cung cấp được cấp phép (chưa tích hợp).
- Tự động xác nhận chuyển khoản phụ thuộc SePay; không có SePay thì nhân viên đối soát.
- Cổng thẻ/ví trực tuyến (VNPay, MoMo…) chưa tích hợp; cổng sandbox chỉ dùng khi phát triển.
- Chưa kiểm thử trên thiết bị iOS/Android thật.
