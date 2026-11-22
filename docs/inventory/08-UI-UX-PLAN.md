# Kế hoạch giao diện quản lý F&B

Thêm trang xem thuộc ProductResource trên Filament hiện có. Dùng Blade cho thẻ/màn hình đọc, Filament action và bảng cho thao tác, Livewire khi cần bảng soạn recipe tương tác. Tái sử dụng cách làm từ chi tiết đơn/đặt chỗ trong Admin. Một branch hiện hành và variant/tùy chọn hiển thị rõ ở đầu. Sản phẩm dùng chung không gộp tồn nhiều branch vào capacity.

| Khu vực | Nội dung | Tương tác |
|---|---|---|
| Header | Tên món, SKU của variant, branch, giá bán, trạng thái | Đổi branch hợp lệ, chọn size, mở bản nháp nếu có quyền |
| Overview | Giá vốn ước tính, biên gộp, capacity, nguyên liệu giới hạn, trạng thái tồn và bán | Xem lý do hết món, so sánh branch theo quyền |
| Recipe / BOM | Phiên bản, ngày hiệu lực, ingredient, net, unit, yield, gross, cost, bao bì và option | Bảng inline thêm/xóa dòng, sao chép, clone từ size khác, xem trước và publish có xác nhận |
| Inventory | On hand, held, available, reorder, lô sắp hết hạn, phiếu nhập gần nhất | Lọc theo nguyên liệu, mở sổ hoặc nhập hàng theo quyền |
| Cost Analysis | Chi phí theo nguyên liệu/bao bì, chuẩn, xuất kho, đo được, gross profit/margin, lịch sử | Lọc kỳ và branch. Biểu đồ tỷ trọng khi có đủ dữ liệu |
| Production & Consumption | Đã pha, đã bán, expected, measured actual, variance, waste, batch | Xem nguồn đo, xem chênh, điều tra cảnh báo, xuất báo cáo |
| History | Version công thức, movement, điều chỉnh, biến động cost và audit | Tìm theo chứng từ/kỳ, phân trang, hiển thị actor theo quyền |

Admin có màn riêng cho nguyên liệu/quy đổi và chứng từ nhập, chuyển kho, đếm, duyệt, cảnh báo. Staff portal ưu tiên thao tác nhanh gồm nhận cảnh báo món thiếu, báo waste và kiểm kê theo từng dòng nếu có quyền. POS hiển thị trạng thái món và hỗ trợ đổi option trước khi checkout. QR/web hiển thị thông báo hết món và gợi ý sửa giỏ mà chỉ công bố khả dụng.

Mobile: bộ lọc và cards xếp dọc, bảng cuộn trong khung, thao tác ghim trong editor nếu hữu ích. Có nhãn, keyboard focus, empty/loading/error/success, trạng thái dữ liệu chưa có BOM hoặc chưa đo. Dùng bảng/pagination thay modal chồng. Có cảnh báo thay branch khi sửa bản nháp. Ẩn dữ liệu cost ở cả server và UI theo policy. Customer thấy khả dụng, còn staff biết nguyên liệu thiếu khi có quyền và phạm vi phù hợp.
