# Kiểm thử

`php artisan test --filter=WorkforceTest` kiểm tra ca đêm, trùng ca, nháp, chi nhánh, quyền sở hữu, GPS, QR hết hạn, nhận/trả ca, duyệt tăng ca, CSV, đổi ca hai bước và điều chỉnh bảo toàn dữ liệu gốc. `php artisan test` dùng SQLite trong môi trường kiểm thử. Cần kiểm tra GPS và quét QR bằng thiết bị thực trên HTTPS khi triển khai.

Kết quả triển khai gồm 3 bài kiểm thử Workforce đạt với 65 xác nhận. Toàn bộ bộ kiểm thử đạt 325 bài, bỏ qua 1 bài chạy song song dành riêng cho MySQL/MariaDB.
