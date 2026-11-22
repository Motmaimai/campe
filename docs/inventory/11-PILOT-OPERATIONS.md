# Vận hành kho F&B giai đoạn pilot

Mở **Admin → Thực đơn → Kho nguyên liệu** hoặc **Kho và công thức** từ trang chỉnh sửa món. Chi nhánh mới khởi đầu với kiểm soát bán tắt.

1. Quản trị hệ thống tạo nguyên liệu với mã duy nhất, đơn vị gốc và cờ theo dõi tồn. Ghi mọi lượng theo đơn vị gốc. Ví dụ nhập một túi 1 kg dưới dạng 1.000 g nếu đơn vị gốc là g.
2. Quản trị chi nhánh ghi tồn đầu qua **Ghi chứng từ kho** bằng số lượng thực đếm, tổng giá trị và tham chiếu bảng kiểm kê. Mỗi chứng từ cần một mã riêng.
3. Phát hành công thức cho từng size đang bán. Chọn topping khi nguyên liệu chỉ dùng cho tùy chọn đó. Nhập hiệu suất theo hệ số, ví dụ 0,95 cho 95%, bằng dấu chấm thập phân. Phiên bản mới áp dụng cho đơn đặt sau khi phát hành.
4. Kiểm tra công suất và giá vốn ước tính. Rà cả các món có bao bì và topping. Chạy thử POS và QR tại chi nhánh pilot, rồi bật **Chế độ kiểm soát bán** khi đủ dữ liệu. Món thiếu công thức hoặc nguyên liệu sẽ bị chặn ở checkout.
5. Khi có đơn, giữ tồn trước thanh toán. Bắt đầu pha chế ghi xuất. Hủy/từ chối trước khi pha hoặc hết hạn thanh toán sẽ nhả lượng giữ. Đơn đã pha giữ nguyên xuất đã ghi. Đơn chưa được tiếp nhận nhưng không có hạn thanh toán cần được kiểm tra và đóng thủ công khi khách bỏ dở.
6. Ghi hao hụt nếu mất từ tồn chưa xuất. Dùng **Chốt kiểm kê** cho một nguyên liệu từ mốc đếm hiện tại. Nếu phát sinh một biến động sau khi lấy mốc, tải lại và đếm lại. Dùng **Ghi số đo tiêu hao** cho ngày đã qua để đối chiếu cân đo với định mức đã xuất. Số đo độc lập phục vụ báo cáo, không tạo movement.

Tắt kiểm soát bán để ngừng tạo lượt giữ mới. Lượt giữ của đơn đã tạo vẫn phải được giải phóng hoặc xuất khi các đơn đó đi tiếp. Lịch sử giá vốn và chứng từ vẫn tồn tại.

Phạm vi pilot dùng một kho cho mỗi chi nhánh, công thức theo size và chi nhánh với phiên bản phát hành ngay. Các mục trong thiết kế dành cho đợt tiếp theo gồm quy đổi tự động theo quy cách, nhà cung cấp, chuyển kho, trả nhà cung cấp, đảo chứng từ, lô/hạn và FEFO, BOM global và ngày hiệu lực, quy trình kiểm kê lập–duyệt, sản xuất theo batch, phân bổ giá vốn tới từng món, cảnh báo và dashboard Product đủ sáu tab.
