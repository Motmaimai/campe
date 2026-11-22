# Chiến lược kiểm thử

| Nhóm | Kịch bản bắt buộc | Invariant |
|---|---|---|
| Recipe / unit | Product và size, override, ngày biên, clone/version, modifier bao bì, quy đổi kg/g và hộp/cái, mật độ, yield 0/95/100%, lượng không hợp lệ | Quy đổi decimal chính xác. Công thức cũ/snapshot không đổi khi publish |
| Kho | Tồn đầu, phiếu nhập, giữ/xuất/nhả, chuyển nhận thiếu, supplier return, adjustment/reversal, nhầm payload với cùng key | Tồn bằng tổng movement, reserved đúng, không âm, không trùng, failure rollback nguyên tử |
| Capacity | Ingredient giới hạn, đồng hạng, BOM thiếu, món non-tracked, lô hết hạn/khóa, nhiều biến thể chung nguyên liệu | Check toàn giỏ và đúng branch, loại hàng không bán được |
| POS/QR/Web | Tiền mặt, VietQR, ghi phòng, thanh toán tại quầy, duplicate submit/event, retry cùng key, TTL, callback đến sau hủy, QR room/table | Tối đa một allocation và movement cho mỗi nghiệp vụ, đúng thứ tự trạng thái |
| Trạng thái | Hủy trước Preparing, hủy sau Preparing/Ready, từ chối Pending, scheduler hết hạn, transition sai, batch retry | Nhả đúng một lần, không tự hoàn hàng đã pha, không mark paid từ báo chuyển tiền |
| Cost | Giá bình quân với nhiều lần nhập, trả NCC, chuyển kho, làm tròn khi xuất hết, giá cũ sau nhập giá mới, order ghi phòng | Giá trị nguồn = giá trị đích khi chuyển, tổng cost chính xác, biên gộp tách khỏi lợi nhuận ròng |
| Reconciliation | Expected/đo trực tiếp/đo kiểm kê, movement sau cut-off, đồng thời approve và posting, waste đã nằm trong actual, nguyên liệu dùng chung | Không ghi hai lần, số đo có nguồn, adjustment bảo toàn movement hợp lệ |
| Quyền | BranchAdmin branch khác, Staff truy cập URL Admin, forged branch ID/transfer đích, publish và approve không quyền, API khách | Kiểm tra ở endpoint, policy và service. Khách không thấy tồn/cost nội bộ |
| UI và báo cáo | 6 tab, empty/loading/error, focus bàn phím và mobile, query count danh mục, branch timezone, dedupe cảnh báo | Chứng từ thao tác được, dữ liệu không N+1, không rò cross-branch |

## Integration và regression

- SQLite cho unit/feature và migration thường. MySQL thật cho unique với scope nullable, isolation REPEATABLE READ, deadlock/retry và chạy migration. Dùng nhiều kết nối/process với barrier sau khi đọc/khóa, dựa vào mẫu ConcurrentBookingTest. Kiểm tra hai đơn tranh lượng cuối, hai thu tiền cùng lúc, webhook đua scheduler, hủy đua Preparing, publish BOM đua checkout, nhập đua xuất và kiểm kê đua movement.
- Rerun PosOrderTest, QrOrderingTest, VietQrPaymentTest, ReportingTest và luồng account/folio. Seed fixture tối thiểu theo branch, không dùng dữ liệu khách thật.
- Kiểm tra query count và load bằng danh mục hàng nghìn món/ingredient và lịch sử dài. Chốt ngưỡng p95 checkout và alert lock wait sau baseline pilot. Test stale cache vẫn không vượt tồn. Tổng hợp lại báo cáo từ sổ sau chạy lại job hoặc job out-of-order.
- Tiêu chí triển khai: toàn bộ PHPUnit đạt theo cấu hình repo, job MySQL bắt buộc cho race, không drift khi rebuild balance, shadow đối chiếu với một kỳ đã đếm, test phân quyền toàn bộ entry point, có hướng dẫn tắt feature flag và xử lý giữ tồn đang mở.

Đây là ma trận dự kiến. Trong giai đoạn lập kế hoạch chỉ đối chiếu mã và tên test hiện có.
