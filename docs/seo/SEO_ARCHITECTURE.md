# Kiến trúc Technical SEO

- Layout public xuất title, description, canonical, robots, Open Graph và Twitter Card. Canonical và sitemap dùng origin `APP_URL`.
- Cấu hình trang chủ Filament quản lý metadata và ảnh Home. Phần SEO toàn trang quản lý mô tả, ảnh dự phòng và mã xác minh Google. Resource chi nhánh hỗ trợ title, description và ảnh chia sẻ. Chỉ quản trị hệ thống được bật noindex cho toàn bộ trang con của chi nhánh.
- Cấu hình triển khai `CAMPE_SEO_OG_IMAGE` và `CAMPE_GOOGLE_SITE_VERIFICATION` được dùng khi tương ứng chưa cấu hình trong Admin. Hồ sơ xã hội lấy từ cấu hình thương hiệu hiện có.
- JSON-LD gồm Organization, WebSite, Campground, Accommodation và BreadcrumbList. Hạng phòng lấy sức chứa, ảnh và mô tả từ dữ liệu công khai của đúng chi nhánh.
- Sitemap đọc trực tiếp dữ liệu hiện hành để trạng thái công khai và noindex có hiệu lực ngay. Khi gần 50.000 URL, sitemap chuyển sang index và chia nhóm. Trang nội dung hiển thị ngày cập nhật khi có trường tương ứng.
- Trang lọc theo ngày, số khách, loại phòng hoặc query điểm đến dùng noindex, follow trong production. Trang khách, checkout, thanh toán và QR có noindex. Local và demo chặn crawler.
