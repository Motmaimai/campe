# Taxonomy

| Sự kiện hoặc nguồn | Điểm ghi nhận | Định nghĩa |
|---|---|---|
| page_view | Module công khai, mặc định (trừ khi khách đã tắt) | Một lần tải trang trong allowlist |
| booking_started | Đường dẫn checkout lưu trú | Mở trang đặt chỗ |
| booking_submitted | Submit form checkout | Thử gửi từ trình duyệt, kể cả khi validate thất bại |
| availability_search | Submit form tìm phòng | Chỉ ghi khi trang suy được chi nhánh |
| user_engagement | Trang còn hiển thị sau 10 giây | Tín hiệu tương tác gần đúng, chưa phải tổng thời gian tương tác |
| Booking tạo, xác nhận, hủy | Reservation đã quy thuộc | Timestamp backend của từng trạng thái |
| Thanh toán có khoản thu | Payment đã quy thuộc | Ít nhất một khoản thu thành công trong kỳ, kể cả thu một phần |

API chỉ nhận ID UUID, tên allowlist và path chuẩn. payment_started được dự phòng trong allowlist và chưa gắn điểm gọi. Không nhận booking_confirmed hay giá trị tài chính từ trình duyệt.
