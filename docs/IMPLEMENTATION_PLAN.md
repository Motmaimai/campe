# IMPLEMENTATION PLAN – Nâng cấp vận hành Campe

Thứ tự thực hiện ưu tiên nghiệp vụ trước giao diện, để mọi màn hình mới đều nối
với Backend + Database thật. Trạng thái: ✅ xong · 🟡 đang làm · ⬜ chưa làm.

## GĐ1 – Audit ✅
`docs/PROJECT_AUDIT.md`.

## GĐ3a – Hồ sơ lưu trú (folio) & thanh toán còn thiếu ✅
- Migration: `orders.reservation_id` (nullable), `reservations.checkin_requested_at`,
  `checkin_details` (json), `checkout_requested_at`; `payments.purpose`; `payment_settings.branch_id` (+ `transfer_prefix` trong cấu hình mã hóa).
- `PaymentMethod::ChargeToStay` ("Ghi vào hóa đơn lưu trú") cho đơn đồ uống của khách đang lưu trú.
- `FolioService`: tổng tiền phòng + đơn ghi vào lưu trú + đã trả + còn thiếu + trạng thái công nợ.
- `ReservationService::requestCheckIn/requestCheckOut`, nhân viên xác nhận (`checkIn`, `checkOut` hiện có);
  không cho trả phòng khi còn nợ trừ khi Branch Admin ghi nhận thu.
- `PaymentService::createBalancePayment()` – QR động cho số còn thiếu hoặc một phần.
- VietQR theo chi nhánh + tiền tố nội dung chuyển khoản.

## GĐ3b – Hóa đơn PDF ✅
- Bảng `invoices` (mã `HD-YYMM-#####`, loại: đặt chỗ / đơn / trả phòng, snapshot dòng & tổng).
- `InvoiceService` + PDF A4 (dompdf, font tiếng Việt), VietQR khi còn nợ, dấu "ĐÃ THANH TOÁN".
- Khách tải/xem trên điện thoại; Admin in/tải; quyền theo chủ sở hữu/chi nhánh.

## GĐ4 – Email ✅
- Bảng `email_templates`, `email_logs`; renderer biến `{{var}}` an toàn (không thực thi mã).
- Layout email thương hiệu; Job hàng đợi có retry, chống trùng theo khóa sự kiện.
- Gắn sự kiện: tài khoản, đặt chỗ, check-in/out, đơn, thanh toán, hoàn tiền; lịch nhắc nhận/trả phòng, cảm ơn.
- Filament "Quản lý Email": mẫu, xem trước, gửi thử, lịch sử, gửi lại.

## GĐ5 – Telegram ✅
- Bảng `telegram_channels` (token mã hóa, chat ID, chi nhánh, sự kiện), `telegram_messages` (lịch sử).
- Job gửi có retry/chống trùng; kiểm tra kết nối, gửi thử, gửi lại; không gửi email/ghi chú khách.

## GĐ2a – Admin tiếng Việt & vận hành quầy ✅
- Locale Admin = `vi`; nhãn enum tiếng Việt tại nguồn; Việt hóa toàn bộ Filament.
- Đặt chỗ: tab Chờ thanh toán/Chờ nhận phòng/Đang lưu trú/Chờ trả phòng/Hoàn thành/Đã hủy;
  thao tác check-in/out theo yêu cầu, ghi nhận thu, xuất hóa đơn; trang chi tiết có folio + đơn.
- Đơn hàng: tab theo trạng thái, in hóa đơn; bảng xếp chồng trên mobile.
- Dashboard: chỉ số vận hành trong ngày.

## GĐ2b – Khách hàng mobile-first ✅
- Thanh điều hướng dưới (Trang chủ / Đặt chỗ / Đơn hàng / Lưu trú / Tài khoản).
- "Chuyến đi của tôi": danh sách thẻ + tìm kiếm/lọc; trung tâm lưu trú (timeline, đơn, thanh toán,
  hóa đơn, thanh thao tác dính đáy); trình hướng dẫn check-in 6 bước + QR nhận diện; trả phòng.
- Đơn: danh sách/chi tiết, gọi món kiểu ứng dụng F&B, ghi vào lưu trú.

## GĐ8 – POS bán hàng tại quầy ✅
- Migration chỉ thêm/nới: `orders.channel`, `orders.created_by` (+ unique idempotency theo nhân viên), `orders.user_id` cho phép NULL, `payments.tendered_amount`.
- `PosOrderService`, `PosMenuService` (cache), `/pos`, `/pos/orders`, in 58/80 mm; tiền mặt/VietQR/ghi lưu trú; quyền `pos.operate`, `pos.discount`. Chi tiết `docs/POS.md`.

## GĐ9 – Trang chủ động (Auto / Một cơ sở / Nhiều cơ sở) ✅
- Bảng mới `homepage_settings`; `HomepageSettingsService`, `HomepageService` (resolver); Filament *Cấu hình trang chủ*.
- Trang chủ một cơ sở dùng chung booking engine (`StaySearch`). Chi tiết `docs/HOMEPAGE.md`, kế hoạch `docs/plans/dynamic-homepage.md`.

## GĐ10 – Staff Portal & biên bản bàn giao điện tử ✅
- Branch Staff bị chặn khỏi `/admin`; Cổng vận hành `/staff` (tổng quan, POS, đơn, đặt chỗ, nhận/trả phòng, hóa đơn, báo cáo).
- POS hiện có chuyển sang `/staff/pos` (không viết lại); hóa đơn cho khách xem.
- Mẫu kiểm kê (Filament), biên bản nhận/trả phòng có ký điện tử, PDF, so sánh, bất thường/tranh chấp. Chi tiết `docs/STAFF_PORTAL.md`.

## GĐ6–7 – Kiểm thử & bàn giao ✅
- Feature/Unit test cho từng nghiệp vụ; chạy SQLite + MariaDB.
- Playwright 7 viewport; tài liệu `VIETNAMESE_LOCALIZATION`, `MOBILE_FIRST_UX`, `PAYMENT_VIETQR`,
  `EMAIL_SYSTEM`, `TELEGRAM_INTEGRATION`, `DEPLOYMENT_GUIDE`.
