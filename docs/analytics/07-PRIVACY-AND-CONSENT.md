# Quyền riêng tư

Chỉ bắt đầu ghi sau thao tác Đồng ý. Cài đặt đo lường ở các trang có tracking, hỗ trợ từ chối và rút lại. Khi rút lại, server xóa các UUID còn biết trong session Laravel hiện tại và dữ liệu liên kết. Nếu khách đã xóa cookie hoặc chuyển trình duyệt, dữ liệu cũ sẽ hết hạn theo retention.

Không truyền query string, mã đặt chỗ trong URL, email/số điện thoại, nội dung form, thông tin thẻ hay IP vào bảng analytics. Không fingerprint, không nạp GA/GTM. Tên campaign nên dùng mã chiến dịch do Campe tạo, tránh chèn tên hoặc dữ liệu khách vào UTM. Mặc định dữ liệu hết hạn sau 90 ngày kể từ lần cuối, cấu hình CAMPE_ANALYTICS_RETENTION_DAYS. Việc vận hành cần cron chạy Laravel Scheduler. Bản này chưa đánh giá pháp lý theo khu vực triển khai.
