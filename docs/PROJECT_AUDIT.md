# PROJECT AUDIT – Campe (12/11/2026)

Audit trước đợt nâng cấp "vận hành thực tế nhiều chi nhánh". Mỗi mục ghi rõ
**đã có / thiếu / chưa đúng** dựa trên mã nguồn tại commit `ee23594`.

## 1. Kiến trúc & quy chuẩn

| Hạng mục | Hiện trạng |
|---|---|
| Stack | Laravel 13, PHP 8.3, Livewire 4, Filament 5, Tailwind 4, Vite 8, PHPUnit 12, MySQL/MariaDB (SQLite khi test). |
| Phân lớp | Controller / Livewire / Filament → `app/Services` → Model. Đã tuân thủ: không có nghiệp vụ trong view/controller. |
| Enum trạng thái | `app/Enums/*` có bảng chuyển trạng thái (`canTransitionTo`). Nhãn enum đang là **tiếng Anh**, phía khách dịch qua `lang/vi.json`, Admin hiển thị tiếng Anh. |
| Tiền tệ | `decimal(12,2)` + `App\Support\Money` (số nguyên đơn vị nhỏ). Đúng. |
| Đồng thời | Khóa `lockForUpdate` loại chỗ ở, đọc tồn kho bằng locking read; `ConcurrentBookingTest` chạy trên MySQL. Đúng. |
| Idempotency | Khóa idempotency cho đặt chỗ/đơn; webhook duy nhất theo `(gateway, event_id)`. Đúng. |
| Audit log | `AuditLogger` cho thao tác nhạy cảm. Đúng. |
| Queue | `QUEUE_CONNECTION=database`; email xác nhận gửi qua listener `ShouldQueue` sau commit. |
| Scheduler | `reservations:expire-holds`, `orders:expire-unpaid` mỗi phút. |

## 2. Module hiện có (tái sử dụng)

| Module | Thành phần chính | Đánh giá |
|---|---|---|
| Chi nhánh, tỉnh, tiện ích, 3D | `BranchService`, `ProvinceService`, `BranchSceneService`, Filament resources | Ổn định, giữ nguyên. |
| Lưu trú & đặt chỗ | `ReservationService`, `BranchAvailabilityService`, `AccommodationPricingService`, `RoomInventoryService` | Đúng nghiệp vụ đặt/giữ chỗ/hủy/check-in/out/no-show. **Thiếu**: yêu cầu check-in/check-out trực tuyến, trạng thái lưu trú (chờ nhận, đang ở, chờ trả). |
| Thực đơn & đơn đồ uống | `MenuService`, `CartService`, `OrderPricingService`, `OrderService` | Giá tính phía server, snapshot món. **Thiếu**: liên kết đơn với lượt lưu trú, "ghi vào hóa đơn lưu trú". |
| Thanh toán | `PaymentService`, `PaymentGatewayManager`, cổng Offline / BankTransfer / VietQR (+ SePay webhook) / Sandbox, `RefundService`, `payment_settings` | Webhook xác minh, chống trùng, đối chiếu số tiền. **Thiếu**: thanh toán một phần/số còn thiếu, tài khoản VietQR theo chi nhánh, tiền tố nội dung chuyển khoản, trạng thái công nợ (chưa trả / một phần / đủ). |
| Hóa đơn | — | **Chưa có** (không có bảng, không có PDF). |
| Email | 2 Notification cứng (`ReservationConfirmed`, `OrderReady`), tiếng Anh | **Thiếu** quản lý mẫu, biến động, lịch sử gửi, gửi lại, các sự kiện khác. |
| Telegram | — | **Chưa có**. |
| Báo cáo | `DashboardService`, `BranchReportingService`, trang Reports | Số liệu lấy từ DB. **Thiếu** chỉ số vận hành tại quầy (đang ở, chờ trả, đơn mới…). |
| Phân quyền | `UserRole` (Super Admin / Branch Admin / Staff / Customer) + `Permission`, Policies, `forUserScope` | Đúng, có test chéo chi nhánh. |

## 3. Giao diện

| Khu vực | Hiện trạng |
|---|---|
| Trang chủ, điểm đến, chi nhánh, chọn chỗ, thanh toán đặt chỗ/đơn | Đã tiếng Việt, mobile ổn (kiểm tra Playwright, không tràn ngang). |
| Tài khoản khách: danh sách đặt chỗ, danh sách đơn, trang tài khoản | **Tiếng Anh**, giao diện sơ sài, không lọc/tìm kiếm. |
| Chi tiết đặt chỗ | Đã thiết kế lại (QR, hóa đơn tạm) nhưng chưa là "trung tâm chuyến đi": thiếu timeline, đơn liên quan, check-in/out, hóa đơn PDF. |
| Đăng nhập/đăng ký/quên mật khẩu | Cần kiểm tra và Việt hóa đồng bộ. |
| Điều hướng mobile | Chỉ có menu hamburger; chưa có thanh điều hướng dưới cho khách. |
| Admin (Filament) | **Toàn bộ tiếng Anh** (`CAMPE_ADMIN_LOCALE=en`). Bảng dữ liệu dạng desktop, thiếu tab vận hành (chờ nhận, đang ở, chờ trả), thiếu hàng chờ yêu cầu check-in/out. |

## 4. Rủi ro / điểm chưa đúng

1. Admin tiếng Anh trái với yêu cầu "100% tiếng Việt".
2. Khách không thể trả phần còn thiếu online (VD: đặt "thanh toán tại điểm đến" rồi muốn trả trước) — chỉ trả đủ ở bước đặt.
3. Đơn đồ uống của khách đang lưu trú phải trả riêng từng đơn; không gộp vào hóa đơn trả phòng.
4. Không có chứng từ (hóa đơn) để khách tải/in.
5. Email tiếng Anh, không quản lý được nội dung.
6. Nhân viên không nhận thông báo tức thời (chỉ có polling 10 giây trên trang Đơn hàng).

## 5. Quyết định giữ nguyên (không làm lại)

- Không thay đổi các bảng `reservations`, `orders`, `payments` theo hướng phá hủy; chỉ **thêm cột** bằng migration mới.
- Giữ mô hình "một payment = một lần thu cho một payable"; thanh toán một phần = payment có `amount` nhỏ hơn số còn nợ.
- Staff vẫn **không** ghi nhận thanh toán thủ công (quyền `payments.record_offline` chỉ Branch Admin trở lên) — thay đổi quyền này cần chủ sở hữu xác nhận.
- Hóa đơn là **hóa đơn dịch vụ nội bộ**, không phải hóa đơn điện tử theo quy định thuế.
