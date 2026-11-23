# Thiết kế dữ liệu

| Bảng | Grain | Bảo toàn dữ liệu |
|---|---|---|
| analytics_sessions | Một UUID phiên | Landing path, source bucket, campaign slug, device bucket, started/last seen |
| analytics_events | Một UUID sự kiện | PK khử trùng, FK session cascade, branch/size có thể null, index branch + timestamp + event |
| analytics_bookings | Một reservation | PK reservation để chống đếm đôi, FK session cascade khi rút consent hoặc purge |

Thời gian sự kiện do server ghi. Theo dõi không tạo visitor ID bền vững. Một UUID mới sau 30 phút bất hoạt. Tác vụ xóa theo last_seen, xóa liên kết analytics bằng FK mà không xóa reservation hay payment. Xem [migration](../../database/migrations/2026_11_23_000100_create_website_analytics.php).
