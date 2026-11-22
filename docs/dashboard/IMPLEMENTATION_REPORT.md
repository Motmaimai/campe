# Báo cáo triển khai

Dashboard Admin dùng trang Điều hành Campe với bộ lọc kỳ, chi nhánh và khu vực, CTA tải lại, năm KPI, hàng cảnh báo, so sánh branch, xu hướng đơn/đặt chỗ, xếp hạng đồ uống/chỗ ở, kho, sự cố, tiền và hoạt động gần đây. Giao diện dùng các thành phần Filament hiện có và bảng cuộn trong vùng riêng.

Nhóm dịch vụ cập nhật gồm [OperationsDashboard](../../app/Services/Reporting/OperationsDashboard.php), [Dashboard](../../app/Filament/Pages/Dashboard.php), [Blade](../../resources/views/filament/pages/operations-dashboard.blade.php) và ngữ cảnh chi nhánh của [FoodInventoryPage](../../app/Filament/Pages/FoodInventoryPage.php). Các widget cũ được thay trên dashboard, xem [audit](CURRENT_DASHBOARD_AUDIT.md). Không thay đổi quy trình giao dịch hay thêm migration.

Không có dữ liệu lịch sử công suất vật lý theo ngày, ngưỡng tồn tối thiểu/lô, phân bổ COGS theo món và sổ tài sản vật lý riêng. Biên gộp theo món, tỷ lệ lấp đầy lịch sử, giá trị dư nợ tổng hợp folio, cảnh báo hết hạn lô và kiểm định quá hạn cần nguồn dữ liệu hoặc định nghĩa bổ sung. Số liệu hiện tại được gắn nhãn phạm vi thay vì tính suy diễn. Bản đầu dùng báo cáo theo kỳ hiện tại, chưa tính phần trăm so với kỳ trước.

SQL theo nhóm thay vòng lặp truy vấn thực thu mỗi chi nhánh. Không có benchmark production trước/sau. Các bảng được giới hạn đầu ra. Kỳ tùy chỉnh tối đa 366 ngày. Kiểm thử dashboard tập trung vào đối soát tiền, phạm vi chi nhánh, cảnh báo và rendering.

Kiểm chứng bằng `php artisan test --compact` với 311 bài đạt, 1 bỏ qua. Dashboard được render trong HTTP test cho SuperAdmin và BranchAdmin. Một truy vấn chỉ đọc chạy thành công trên MySQL local. Pint và `git diff --check` đạt. Lần thử mở `campe.test` bằng trình duyệt tích hợp bị timeout, nên chưa xác minh bố cục trực quan trên trình duyệt.
