# Kiểm tra trước và sau triển khai

## Trước triển khai

- Sao lưu DB. Chạy migration thêm trường SEO ở staging và kiểm tra dữ liệu cũ.
- Đặt `APP_URL` đúng host HTTPS chính thức. Kiểm tra chuyển host và protocol tại reverse proxy. Tắt demo trên production.
- Đối chiếu bản đồ URL và kiểm thử mỗi tuyến cũ trả 301 một bước, giữ query đặt chỗ.
- Kiểm tra canonical, metadata, ảnh chia sẻ, robots và sitemap XML qua host thật.
- Kiểm tra chính sách lập chỉ mục, liên kết nội bộ, ảnh hero, thao tác chọn ngày trên mobile và ảnh hưởng đến checkout.

## Sau triển khai

- Xác minh quyền sở hữu domain trong Search Console bằng DNS hoặc xác minh URL-prefix bằng thẻ meta nếu phù hợp.
- Mở báo cáo Sitemaps và gửi `/sitemap.xml`. Dùng URL Inspection kiểm tra trang chủ, vài chi nhánh và hạng phòng. [Hướng dẫn sitemap của Google](https://developers.google.com/search/docs/crawling-indexing/sitemaps/build-sitemap)
- Theo dõi báo cáo Pages, 404, canonical do Google chọn và hiệu suất tìm kiếm. Kiểm tra schema và đo Lighthouse/CWV trên bản production.
- Giữ các chuyển hướng 301 cho URL cũ. Các bộ lọc công khai dùng noindex phải crawl được để crawler đọc thẻ. [Hướng dẫn noindex của Google](https://developers.google.com/search/docs/crawling-indexing/block-indexing)
