# Trải nghiệm mobile-first

## Hành trình khách trên điện thoại

| Bước | Màn hình | Ghi chú |
|---|---|---|
| Tìm & đặt | Trang chủ → Điểm đến → Chi nhánh (khung đặt chỗ ngay dưới tên) → Chọn chỗ → Xác nhận & thanh toán | VietQR chọn sẵn, mã QR đủ lớn, nút sao chép, tải ảnh QR |
| Chuyến đi | `/reservations` – thẻ, tìm theo mã/tên/SĐT, tab trạng thái, lọc chi nhánh/tháng | Lượt đang lưu trú nổi bật, thao tác nhanh (Chi tiết · Thanh toán · Nhận phòng · Trả phòng) |
| Trung tâm chuyến đi | `/reservations/{mã}` | Trạng thái, dòng thời gian, chỗ ở, đơn đồ uống, thanh toán (toàn bộ/một phần), hóa đơn, lịch sử giao dịch; **thanh thao tác dính đáy** |
| Nhận phòng trực tuyến | `/reservations/{mã}/check-in` | 6 bước, mỗi màn một quyết định; kết thúc bằng **yêu cầu** + **QR nhận diện** (không phải mã thanh toán); lễ tân xác minh tại quầy |
| Gọi đồ uống | Thực đơn kiểu menu in; giỏ hàng thanh dưới; thanh toán đơn | Khách đang lưu trú: mặc định **Ghi vào hóa đơn lưu trú** + giao tới lều |
| Trả phòng | `/reservations/{mã}/check-out` | Bảng tổng hợp (phòng, đồ uống, phụ phí, giảm giá, đã trả, còn thiếu), QR thanh toán, gửi yêu cầu, chờ xác nhận (tự cập nhật), hóa đơn PDF/chia sẻ |

## Quy tắc giao diện

- Thiết kế từ 360px; không bảng thu nhỏ — danh sách khách là thẻ, Admin dùng `stackedOnMobile()`.
- **Thanh điều hướng dưới** (Trang chủ · Đặt chỗ · Đơn hàng · Lưu trú · Tài khoản), chấm cam khi đang có chuyến; ẩn từ màn `lg`.
- Thanh dính đáy dùng `bottom-(--bottom-nav-h)` để nằm trên thanh điều hướng; `--bottom-nav-h` gồm `env(safe-area-inset-bottom)`.
- Thanh dính chỉ xuất hiện khi không che nội dung cần thao tác (VD: nút trả phòng chỉ dính đáy khi đã thanh toán đủ).
- Nút ≥ 44px, ô nhập 16px (tránh iOS phóng to), `inputmode` cho số điện thoại/số tiền, không `<select>`/`<input type=date>` gốc.
- Ảnh `loading="lazy"`; Three.js/MapLibre tải động chỉ khi cần.

## Kiểm thử đã chạy (Playwright, Chromium)

Kịch bản: đăng nhập → đặt chỗ → tìm trong danh sách → nhận phòng trực tuyến (6 bước) → nhân viên nhận phòng →
gọi món ghi vào lưu trú → trả phòng → tạo VietQR số còn thiếu → gửi yêu cầu → tải hóa đơn PDF.

| Thiết bị | Viewport | Kết quả |
|---|---|---|
| iPhone SE | 375 × 667 | Đạt, không tràn ngang |
| iPhone 14/15 | 390 × 844 | Đạt |
| iPhone Pro Max | 430 × 932 | Đạt |
| Android phổ biến | 360 × 800 | Đạt (đã sửa thanh dính che nút QR) |
| Android lớn | 412 × 915 | Đạt |
| Tablet | 768 × 1024 | Đạt |
| Desktop | 1366 × 768 | Đạt |

Admin trên iPhone (Quản lý chi nhánh): Tổng quan, Đặt chỗ (tab chờ trả phòng) → ghi nhận thanh toán → trả phòng, Đơn hàng — đạt, không tràn ngang.
Chưa kiểm trên thiết bị thật iOS Safari / Android Chrome (chỉ giả lập viewport trong Chromium).
