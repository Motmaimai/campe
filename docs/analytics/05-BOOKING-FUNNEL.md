# Hành trình đặt chỗ

Mẫu số là số session distinct có page_view trong kỳ. Mở checkout và submit đếm distinct session thuộc mẫu số nền. Bước xác nhận đếm distinct session thuộc mẫu số và có reservation xác nhận trong kỳ. Các mốc thao tác được hiển thị như số phiên quan sát được. Trình duyệt có thể bỏ lỡ beacon nên đây chưa phải funnel tuần tự bắt buộc. Không tính drop-off theo thứ tự khi thiếu bước.

Booking tạo, xác nhận, hủy là số booking theo timestamp tương ứng. Một booking chỉ có một attribution. Thực thu ròng quy thuộc bằng captured trong kỳ trừ refund thành công trong kỳ của reservation đã liên kết. Đơn đồ uống không cộng vào chỉ số này. Attribution theo session tại lúc gửi checkout; kỳ đọc theo múi giờ hiển thị và timestamp UTC đầu ngày bao gồm, cuối kỳ loại trừ.
