# Kiểm tra Technical SEO

| Hạng mục | Hiện trạng và thay đổi |
|---|---|
| Route public | Đã kiểm tra Home, điểm đến/tỉnh, tìm kiếm, chi nhánh, chọn chỗ, menu, trải nghiệm, chính sách, checkout, xác thực, tài khoản, QR, sitemap và robots. Bảng URL cũ và mới ở [URL migration](URL_MIGRATION.md). |
| Metadata | Layout đã có canonical và Open Graph. Đã bổ sung Twitter Card, robots rõ ràng, metadata chi nhánh có thể chỉnh và mô tả cho trang hạng phòng. |
| Canonical | URL sạch dùng origin cấu hình. Bộ lọc phòng/điểm đến dùng canonical trang gốc và noindex. DNS, HTTPS, chuyển www và quy tắc trailing slash cần kiểm tra trên host public. |
| Schema | Home có Organization, WebSite. Chi nhánh có Campground và breadcrumb. Hạng phòng có Accommodation và breadcrumb. Chưa xác thực rich-result eligibility trên host public. |
| Sitemap | Chỉ liệt kê tuyến nội dung canonical công khai đủ điều kiện. Trang tỉnh rỗng và chi nhánh noindex được loại. Bỏ priority/changefreq giả định. |
| Ảnh | Hero có bố cục giữ tỷ lệ, ảnh thư viện/chỗ ở đang lazy-load và dùng alt từ dữ liệu. Metadata dùng ảnh có sẵn. Chưa có pipeline srcset/CDN hoặc biên tập alt riêng cho từng ảnh phòng. |
| Link nội bộ | Header, footer, email và CTA dùng tên route hoặc chuẩn hóa các CTA cũ khi render. Có liên kết giữa chi nhánh, danh sách chỗ nghỉ và trang hạng phòng. |
| Quyền | Giữ authentication/authorization của admin, staff, tài khoản, thanh toán. Thêm chỉ thị robots cho các trang riêng. |

Blog, giới thiệu và liên hệ riêng chưa có tuyến nội dung trong repo. Chưa đo Lighthouse, Core Web Vitals hoặc trạng thái lập chỉ mục thực tế. Sitemap đọc trực tiếp dữ liệu và chưa có benchmark dữ liệu lớn. Cấu hình canonical theo host cưỡng chế và báo cáo Search Console cần kiểm tra khi triển khai.
