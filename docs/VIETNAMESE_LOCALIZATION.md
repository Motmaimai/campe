# Việt hóa

Toàn bộ giao diện khách hàng **và Admin** dùng tiếng Việt.

| Lớp | Cách làm |
|---|---|
| Locale | `CAMPE_PUBLIC_LOCALE=vi` (trang khách, middleware `UsePublicLocale`), `CAMPE_ADMIN_LOCALE=vi` (Admin, `UseAdminLocale`). Mặc định đều `vi`. |
| Nhãn trạng thái | Nhãn tiếng Việt viết **ngay trong enum** (`getLabel()`), dùng chung cho khách, Admin, email, Telegram, PDF. |
| Chuỗi giao diện khách | `__('Câu tiếng Việt')` trong Blade/Livewire. |
| Admin (Filament) | Nhãn, tiêu đề, thông báo viết tiếng Việt trong code; nhãn Filament tự sinh từ tên cột đi qua `translateLabel()` + `lang/vi.json`; tiêu đề viết hoa chữ đầu (`SentenceCaseLabels`). |
| Chuỗi của Filament | Bản dịch `vi` có sẵn của Filament + `lang/vendor/filament-*/vi/*.php` bổ sung các khóa còn thiếu. |
| Validation / đăng nhập / mật khẩu / phân trang | `lang/vi/{validation,auth,passwords,pagination}.php`. |
| Thông báo nghiệp vụ | Thông điệp `DomainException` (tiếng Anh cũ) được dịch qua `lang/vi.json`; thông điệp mới viết thẳng tiếng Việt. |
| Ngày tháng | `vn_date()` → "Thứ Năm, 12/11/2026"; giờ `H:i`, ngày `d/m/Y`. |
| Tiền | `format_money()` → "45.000 ₫"; thực đơn `format_menu_price()` → "35k". |

## Thuật ngữ

| Tiếng Anh | Tiếng Việt |
|---|---|
| Dashboard | Tổng quan |
| Reservation / Booking | Đặt chỗ |
| Check-in / Check-out | Nhận phòng / Trả phòng |
| Stay | Lưu trú |
| Order | Đơn hàng |
| Guest / Customer | Khách lưu trú / Khách hàng |
| Payment / Invoice / Transaction | Thanh toán / Hóa đơn / Giao dịch |
| Pending / Confirmed / Cancelled / Completed / Refunded | Chờ xử lý / Đã xác nhận / Đã hủy / Hoàn thành / Đã hoàn tiền |

Không dịch: tên thương hiệu (Campe, VietQR, SePay, Telegram), tên bảng, biến, class, API.

## Kiểm tra

`docs` không tự kiểm. Khi thêm màn hình Admin: chạy script crawl (Playwright) đăng nhập và quét chữ tiếng Anh còn sót, hoặc xem trực tiếp các trang danh sách/sửa/tạo.
Còn lại có chủ ý: dữ liệu demo (tên người/chi nhánh), một số chuỗi trợ năng ẩn trong JavaScript của Filament.
