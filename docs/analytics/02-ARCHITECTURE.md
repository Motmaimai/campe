# Kiến trúc thực tế

Layout công khai được chọn tải module JS tách chunk. POST consent cập nhật session Laravel. POST events xử lý batch tối đa 15 dòng, CSRF và rate limit, đồng thời lọc bot, payload và đường dẫn. WebsiteTracking suy ra branch/size bằng lookup phía server. StayCheckout ghi liên kết attribution sau khi booking đã thành công, lỗi tracking được báo log và khách vẫn nhận điều hướng.

WebsiteAnalytics tổng hợp các truy vấn theo kỳ và scope quyền từ sự kiện, bảng booking attribution, reservation, payment và refund. Không lấy thành công hoặc tiền từ client. Bảng raw chuẩn hóa giúp opt-out và purge tác động ngay lên báo cáo. Bản này tổng hợp theo yêu cầu trên index, chưa lưu bảng rollup hoặc cache theo lịch.
