# Audit dashboard Campe

Phiên bản trong composer.lock là Laravel 13.39.0, Filament 5.11.0 và Livewire 4.4.8. Context Mode chỉ cung cấp công cụ chẩn đoán trong phiên này, nên audit dùng rg và đọc tệp theo phạm vi.

| Widget cũ | Nguồn và giá trị | Hạn chế | Xử lý |
|---|---|---|---|
| GlobalStatsOverview | DashboardService, KPI hệ thống | Trộn giá trị đặt với thực thu trong tổng quan | Thay bằng KPI hiện tại và tài chính theo kỳ |
| BranchTodayOverview | BranchReportingService, vận hành ngày | Chỉ nhìn một chi nhánh | Thay bằng so sánh chi nhánh và trạng thái hiện tại |
| PendingActionsOverview | Đơn, đặt chỗ, trao đổi thanh toán, đánh giá | Số tổng thiếu địa điểm và phân mức | Thay bằng hàng cảnh báo có chi nhánh và đường xử lý |
| ActivityTrendChart | Đơn và booking theo ngày | Phạm vi riêng widget | Thay bằng biểu đồ chung bộ lọc và bảng số liệu |
| UpcomingArrivalsWidget | Danh sách sắp đến | Ít ngữ cảnh phòng và lịch tiếp nhận | Dùng số nhận/trả hôm nay và phòng đã nhận |
| BranchPerformanceWidget | Doanh thu và số đơn trên từng branch | Hai truy vấn tiền mỗi chi nhánh | Tổng hợp theo branch ở SQL |
| RecentAuditWidget | Audit log | Nội dung thô, ít ngữ cảnh | Timeline tiếng Việt và quyền audit |

Các class widget cũ vẫn ở repo để tránh xóa mã ngoài phạm vi, dashboard mới bỏ đăng ký chúng trên trang. Reports, staff dashboard và các service vận hành hiện có vẫn phục vụ các entry point cũ.

Nguồn kiểm tra gồm [Dashboard](../../app/Filament/Pages/Dashboard.php), [DashboardService](../../app/Services/Reporting/DashboardService.php), [BranchReportingService](../../app/Services/Reporting/BranchReportingService.php), [Kiến trúc](../ARCHITECTURE.md) và [Phân quyền](../SECURITY_AND_PERMISSIONS.md).
