# Luồng chấm công

Nhân viên mở Cổng vận hành, chọn ca đã công bố rồi bấm Nhận ca hoặc Trả ca. Máy chủ ghi thời điểm UTC. Nhận ca được phép từ ngưỡng vào sớm đến trước giờ kết thúc. Trả ca được phép đến bốn giờ sau ca. Ca quá hạn thiếu dữ liệu hiển thị Cần xác minh. Nhân viên gửi giờ đề xuất và lý do để quản lý duyệt. Bảng công dùng giờ duyệt nhưng giữ nguyên bản ghi chấm công gốc.

Tổng hợp giờ công theo ngày bắt đầu ca và múi giờ chi nhánh. Phút làm việc lấy khoảng nhận–trả rồi trừ thời gian nghỉ không hưởng công theo mẫu. Nhân viên có thể gửi số phút tăng ca trong phạm vi thời gian thực tế đã ghi nhận sau ca. Quản lý phê duyệt riêng. Bảng công và CSV hiển thị số phút tăng ca đã duyệt, giới hạn theo giờ hiệu lực nếu sau đó có điều chỉnh.

GPS bật mặc định. Super Admin có thể thay đổi cấu hình từng chi nhánh tại Quản trị → Lịch làm việc → Cấu hình GPS. Khi GPS bật, máy chủ kiểm tra bán kính và sai số. Khi GPS tắt, trình duyệt gửi chấm công ngay. Nhật ký lưu user-agent, IP và mã băm định danh cookie trình duyệt theo nhân viên và chi nhánh. Thay đổi cookie chỉ là tín hiệu để đối chiếu.
