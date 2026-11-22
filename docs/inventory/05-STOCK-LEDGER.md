# Stock ledger và vận hành kho

| Nghiệp vụ | Quy trình đề xuất |
|---|---|
| Tồn đầu | Chốt kiểm kê, duyệt lượng và giá đầu kỳ, ghi opening balance có nguồn và cut-off |
| Nhập kho | Draft → kiểm tra quy cách, lô/hạn, giá và chứng từ → duyệt/post → movement purchase receipt và cập nhật WAC |
| Trả nhà cung cấp | Chọn phiếu/lô và số lượng còn khả dụng, ghi supplier return tham chiếu chứng từ, tính giá theo chính sách giá vốn đã chốt |
| Chuyển kho | Reserve nếu cần, xuất tại nguồn, theo dõi đang vận chuyển, nhận tại đích và chuyển đúng giá trị. Nhận thiếu ghi chênh lệch có duyệt. Không đưa hàng đang vận chuyển vào tồn bán |
| Bán/pha chế | Giữ thuộc stock reservations. Xuất gross theo BOM sinh sale consumption đi cùng chuyển trạng thái pha chế. Production consumption dành cho batch/sơ chế có scope riêng |
| Hao hụt | Waste, damage, expiration và internal use có nguyên nhân, actor và liên kết đợt/batch; chỉ sinh movement nếu lượng chưa xuất |
| Kiểm kê và chỉnh | Ghi stocktake variance hoặc stock adjustment có duyệt. Sửa bằng reversal đối ứng liên kết dòng gốc. Lịch sử bất biến |

## Ghi sổ và cạnh tranh

Lock cân đối/lot theo thứ tự ổn định branch/location/ingredient/lot. Khởi tạo dòng balance an toàn bằng unique key trước khi khóa để tránh nhánh dòng chưa tồn tại. Dùng locking read bên trong transaction với MySQL REPEATABLE READ. Tạo event key ổn định theo chứng từ/dòng/operation, kiểm tra replay trùng payload, từ chối key dùng với payload khác. Cập nhật balance, movement, reservation và trạng thái chứng từ trong cùng commit. Retry deadlock có giới hạn với cùng event key. Dùng AuditLogger cho tác nhân/lý do và tác vụ nhạy cảm. Định kỳ so sánh tổng movement với balance và tổng dòng giữ với reserved; phát hiện lệch thì cô lập và điều tra.

## Kiểm kê

1. Tạo kỳ full, theo nhóm hoặc đột xuất cho branch/location, chụp tồn hệ thống và movement watermark tại cut-off.
2. MVP tạm khóa posting đúng ingredient/location trong lúc đếm ngắn, kiểm tra cả đặt giữ đang mở. Phương án vận hành liên tục lưu thời điểm/watermark riêng mỗi dòng, rồi quy actual về cut-off theo movement của phạm vi đã đếm; movement thời điểm không chắc phải đếm lại.
3. Đối chiếu, nhập lý do, gửi duyệt và ghi nhận người duyệt. Trước khi ghi, khóa balance, kiểm tra mốc còn hợp lệ và kiểm tra available/reserved. Kết quả mới = tồn hiện tại + chênh lệch tại mốc đếm, bảo toàn movement hợp lệ sau mốc.
4. Điều chỉnh một lần theo kỳ/dòng, lưu lịch sử recount, approval, movement và bằng chứng. Nếu thiếu nghiêm trọng so với các giữ đang mở, chuyển sang xử lý ngoại lệ trước khi mở bán lại.

Giai đoạn đầu đề xuất một kho pha chế mặc định mỗi branch, thiết kế khóa hỗ trợ nhiều location. Quyết định hỗ trợ lô/hạn ngay phụ thuộc dữ liệu nhà cung cấp và yêu cầu an toàn nguyên liệu.
