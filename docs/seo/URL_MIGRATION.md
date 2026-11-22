# Bản đồ chuyển URL

Chỉ chuyển các tuyến GET/HEAD công khai hiện có. Tên route Laravel và slug đã lưu giữ nguyên.

| URL cũ | URL mới | HTTP |
|---|---|---|
| `/destinations` | `/diem-den` | 301 |
| `/destinations/{province}` | `/diem-den/{province}` | 301 |
| `/branches/{branch}` | `/co-so/{branch}` | 301 |
| `/branches/{branch}/rooms` | `/co-so/{branch}/luu-tru` | 301 |
| `/branches/{branch}/menu` | `/co-so/{branch}/thuc-don` | 301 |
| `/branches/{branch}/experience` | `/co-so/{branch}/trai-nghiem` | 301 |
| `/policies` | `/chinh-sach` | 301 |
| `/search` | `/tim-kiem` | 301 |

Trang mới `/co-so/{branch}/luu-tru/{stay}` hiển thị hạng chỗ nghỉ đang hoạt động trong chi nhánh công khai.
Query string đi qua chuyển hướng 301. Các URL booking, tài khoản, admin, staff, thanh toán, webhook và QR tiếp tục theo route cũ.
Giữ chuyển hướng khi triển khai và kiểm tra chuỗi chuyển hướng cùng cấu hình HTTPS/host tại máy chủ.
[Xem hướng dẫn chuyển URL của Google](https://developers.google.com/search/docs/crawling-indexing/site-move-with-url-changes)
