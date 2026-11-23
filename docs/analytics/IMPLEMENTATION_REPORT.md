# Báo cáo triển khai

Đã thêm SDK JS tách chunk, consent, hai route web, WebsiteTracking, WebsiteAnalytics, migration, attribution sau checkout, purge theo lịch, dashboard Admin và các bài kiểm thử. Xem KPI ở [Booking Funnel](05-BOOKING-FUNNEL.md) và [Branch Attribution](06-BRANCH-ATTRIBUTION.md).

Chức năng hiện dựa trên phiên first-party. Các mục chưa triển khai gồm visitor bền vững và multi-session, funnel bắt buộc tuần tự, breakdown tỷ lệ theo device/source, Web Vitals, báo cáo lỗi frontend, export, rollup lưu theo kỳ, dashboard cấu hình retention, GA4/GTM và Search Console. Không có dữ liệu giả. Lượt truy cập lịch sử trước khi bật thu thập không backfill được.

Kiểm chứng bằng PHPUnit với 320 bài đạt và 1 bài bỏ qua. Migration và truy vấn báo cáo chạy trên MySQL local. Vite tạo chunk analytics riêng 1,39 KB gzip. Chưa đo hiệu năng production hoặc kiểm tra tracking qua phiên trình duyệt thật.
