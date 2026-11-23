# Dữ liệu

Migration `2026_11_23_000300_create_workforce_tables.php` thêm mẫu ca, lịch ca, bản chấm công, yêu cầu duyệt, cấu hình GPS và hai bảng QR. Lịch giữ thời gian UTC và có chỉ mục theo người/chi nhánh. Mỗi ca có tối đa một bản giờ gốc. Yêu cầu đã duyệt được lưu riêng để giữ lịch sử. Khóa ngoại hạn chế xóa dữ liệu có lịch sử. Scheduler dọn dữ liệu QR hết hạn mỗi giờ. Phạm vi bảng công trong tháng được tính theo ngày bắt đầu ca tại chi nhánh.

Bảng đổi ca lưu hai ca, người yêu cầu, người nhận đề nghị, quyết định của đồng nghiệp và quản lý. Mã chia sẻ của mỗi ca được tạo lại khi duyệt đổi.
