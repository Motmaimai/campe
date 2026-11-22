# Gọi món bằng QR tại bàn và phòng

## Khởi tạo

1. Chạy `php artisan migrate`. `APP_URL` phải trỏ đến địa chỉ khách có thể mở.
2. Trong **Admin → Vị trí gọi món QR**, chọn chi nhánh, nhập mã, tên và khu vực.
   Để trống trường phòng nếu đây là bàn. Mỗi phòng chỉ gắn được một mã.
3. Bật **Nhận đơn từ mã này**, sau đó chọn **In mã QR**. Chi nhánh phải nhận
   đơn trực tuyến. Với phòng, bật thêm giao tới chỗ ở.
4. Tắt vị trí để dừng nhận đơn từ mã đó. **Đổi mã QR** làm mã đã in hết hiệu lực.
   Có thể tắt toàn hệ thống bằng `CAMPE_QR_ORDERING_ENABLED=false` và nạp lại cấu hình.

## Khách và nhân viên

Khách có thể xem menu từ mã QR. Checkout yêu cầu tài khoản Customer. Giỏ hàng
được phân theo vị trí. Checkout khóa bàn/phòng theo mã và tính lại giá trên máy
chủ. Mã phòng yêu cầu khách đã nhận phòng và được xếp đúng phòng. Ghi nợ lưu trú
cần cùng xác minh này.

VietQR dùng gateway hiện có và đơn chỉ vào hàng chờ pha chế sau xác nhận.
Tại màn hình VietQR, khách có thể gửi ảnh biên lai để báo đã chuyển khoản.
Biên lai được lưu riêng tư và hiển thị cho nhân viên đúng chi nhánh. Khi giao
dịch chưa được ngân hàng xác nhận, khoản thanh toán vẫn ở trạng thái chờ.
Nhân viên có thể hủy đơn chưa thu tiền và phải ghi lý do nếu giao dịch bất thường.
Tiền mặt tạo khoản thanh toán chờ. Trong **Vận hành → Đơn hàng**, nhân viên
chọn bộ lọc **Quét mã tại bàn/phòng** và mở đơn. Bấm **Đã thu tiền mặt** sau
khi thực nhận. Hệ thống ghi người thu, thời gian, audit và giữ trạng thái phục
vụ độc lập. Màn hình tự làm mới khi hiển thị. Khách theo dõi đơn qua khu vực
Đơn hàng hiện có.

Đơn QR dùng chung bảng đơn và thanh toán. Tác vụ POS không tạo thêm đơn hoặc
doanh thu khi thu tiền cho đơn QR.
