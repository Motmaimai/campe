# Định nghĩa KPI

Kỳ báo cáo dùng ngày trọn vẹn theo múi giờ hiển thị Campe. Với timestamp, truy vấn theo UTC [đầu ngày đầu, đầu ngày sau ngày cuối). Các chỉ số hôm nay theo ngày kinh doanh của từng chi nhánh. Các bộ lọc chi nhánh áp dụng cả hai nhóm.

| KPI | Nguồn và công thức | Quy tắc và màn hình xử lý |
|---|---|---|
| Việc cần xử lý | Tổng số lần khớp nhóm cảnh báo hiện tại | Một đối tượng có thể khớp nhiều nguyên nhân. Mở bảng cảnh báo |
| Đơn đang mở | orders Pending, Confirmed, Preparing, Ready | Loại AwaitingPayment và trạng thái kết thúc. Mở đơn |
| Khách tại chỗ | SUM guests của reservation CheckedIn | Không cộng khách dự kiến. Mở đặt chỗ |
| Lấp đầy theo đặt hôm nay | SUM reservation_nights.quantity của Confirmed/CheckedIn trong ngày ÷ số phòng/lều Active thuộc hạng Active | Không tính lượt giữ chưa thanh toán, hủy, no-show. Bảo trì/retired loại khỏi mẫu số. Hiện — khi mẫu số 0. Có thể vượt 100% nếu công suất bị giảm sau khi nhận đặt chỗ |
| Phòng đã nhận | reservation_units gắn booking CheckedIn và cùng branch với hạng chỗ ở | Danh sách thao tác giới hạn 10, mở đúng đặt chỗ |
| Nhận/trả hôm nay | Confirmed có check_in hôm nay và CheckedIn có check_out hôm nay | Số việc còn dự kiến theo trạng thái hiện tại |
| Đêm phòng trong kỳ | reservation_nights.date trong kỳ, Confirmed/CheckedIn/CheckedOut | Cộng số chỗ cho booking nhiều phòng. Xếp hạng hạng chỗ theo đêm |
| Giá trị đêm phòng | SUM quantity × unit_price của đêm đã chọn | Giá trị đêm theo giá lưu tại đặt chỗ, chưa phân bổ giảm giá toàn booking. Không cộng vào thực thu |
| Đơn/đặt chỗ tạo trong kỳ | COUNT theo created_at và trạng thái hiện tại | Tách đơn hoàn tất tính theo completed_at. Biểu đồ theo ngày tạo |
| Món bán chạy | SUM order_items.quantity của đơn Completed có completed_at trong kỳ | Theo branch và tên snapshot + ID sản phẩm, có thể tách khi đổi tên. Giá trị dòng trước phân bổ giảm giá order |
| Nguồn đơn | POS trước, sau đó QR phòng nếu có QR và booking, QR bàn nếu có QR, còn lại Web | Từ snapshot order, đếm theo ngày tạo. Liên kết QR bị xóa có thể làm mất nhận diện nguồn cũ |
| Thực thu ròng | Payments thuộc capturedCases theo succeeded_at trừ refunds thành công theo processed_at | Không cộng subtotal đơn ghi phòng hoặc tổng folio. Kỳ có thể âm khi hoàn tiền của kỳ trước |
| Chờ chuyển khoản | Payments Pending thuộc transferMethods, hiện tại | Là payment attempt, không mang nghĩa tiền thực tế đã vào |
| Ngoại lệ SePay | Payment event AmountMismatch, Late hoặc Review đã gắn payment cùng branch trong kỳ | Không bao gồm webhook chưa rõ chi nhánh. Mở SePay nếu có quyền |

Tồn và tài sản được định nghĩa trong [Inventory & Asset Analytics](INVENTORY_ASSET_ANALYTICS.md). KPI không có mẫu số hoặc dữ liệu nguồn cần thiết dùng trạng thái riêng. Tổng bằng 0 diễn tả truy vấn không có giao dịch/số đếm phù hợp.
