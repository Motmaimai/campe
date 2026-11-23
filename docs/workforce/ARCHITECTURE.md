# Kiến trúc

`WorkforceController` kiểm tra đầu vào HTTP, dựng dữ liệu đọc và chuyển thao tác ghi sang `WorkforceService`. Service kiểm tra quyền và chạy các giao dịch ghi. `StaffBranch` chọn chi nhánh và `AuditLogger` lưu các thao tác cần truy vết. Tác vụ Laravel Scheduler dọn mã và dấu vết dùng mã đã hết hạn.
