# Quy thuộc chi nhánh

Path cho phép gồm trang chủ, tìm kiếm, điểm đến, chi nhánh, danh sách chỗ ở, chi tiết hạng phòng và checkout lưu trú. Chi nhánh và hạng phòng được xác định bằng slug công khai và quan hệ sở hữu ở server. Trang chung có branch null. Booking sử dụng branch thực từ reservation. Tỷ lệ từng branch = session có view tại branch trong kỳ và có booking branch đó xác nhận trong kỳ chia session unique có view tại branch.

SuperAdmin xem lưu lượng chung, BranchAdmin chỉ thấy nhóm theo branch được cấp quyền. Trang đích toàn website chỉ hiện với SuperAdmin khi không lọc branch. Phân loại nguồn theo medium hoặc nhóm referrer; campaign giới hạn ký tự. Thiết bị là nhóm theo kích thước viewport, có thể khác thiết bị thật. Không lấy trình duyệt, OS hay địa lý.
