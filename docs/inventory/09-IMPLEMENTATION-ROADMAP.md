# Roadmap và các quyết định cần duyệt

| Phase | Scope và phụ thuộc | DB / service / UI | Tests và tiêu chí hoàn thành | Rủi ro / độ phức tạp |
|---|---|---|---|---|
| 1. Audit | Xác minh call graph, kho thực tế và catalog | Không thay đổi hệ thống. Chốt danh sách webhook, từng checkout, sơ đồ khóa | Đủ nhánh thanh toán/hủy, baseline regression và dữ liệu pilot | Phụ thuộc quy trình quầy / vừa |
| 2. Nguyên liệu | Sau 1. Danh mục, đơn vị, NCC, quy cách | Ingredient, unit, conversion, supplier. Conversion service và CRUD theo quyền | Quy đổi cùng chiều/chính xác, mật độ, block thay đơn vị lịch sử | Dữ liệu quy cách / vừa |
| 3. Ledger | Sau 2. Tồn đầu, phiếu nhập, chuyển kho | Balance/ledger/receipt/transfer, location; StockLedgerService và màn nhập, nhật ký | Atomic posting, dedupe, chuyển đích theo giá trị, tồn âm, isolation | Baseline/lock / cao |
| 4. BOM | Sau 2. Version, size, modifier, publish | Recipe tables; resolver, editor và preview | Effective windows, precedence, replacement, branch access, snapshot | Option và đóng gói / cao |
| 5. Capacity | Sau 3+4. Hàm tính và trạng thái hiển thị | Read queries, không cần thêm bảng nếu cache đủ, cards cảnh báo thiếu | Giỏ dùng nguyên liệu chung, held/expired, limiter, batch queries | Cache cũ / vừa |
| 6. POS/QR | Sau 3–5, chốt lock graph | Holds, order snapshots; adapter vào OrderService, trạng thái sold out | QR, POS, webhook, hủy/trùng/đồng thời. Shadow đối chiếu trước enforce | Tiền đã thu, deadlock / rất cao |
| 7. Costing | WAC ghi nhận nền từ 3, snapshot xuất ở 6 | Cost history, service và breakdown/margin | Receipt/transfer/refund, rounding, snapshot lịch sử, không trùng folio | Làm tròn/thuế / cao |
| 8. Waste và stocktake | Sau 3, có thêm dữ liệu từ 6 khi đối soát theo món | Record, adjustment, phiếu đếm/duyệt, đo batch | Cut-off, đếm đồng thời, không double count, actual có provenance | Sai phân bổ / cao |
| 9. Product UI | Bản đọc sau 5, hoàn thiện sau 7–8 | Trang 6 tab, kết nối editor và chứng từ, không cần DB riêng | Mobile, trạng thái trống, loading, quyền, keyboard | Form dài/quá nhiều KPI / vừa |
| 10. Báo cáo & alert | Sau 5–8 | Dedupe alerts, read aggregates nếu cần, dashboard theo branch | Kỳ, timezone, scope, cảnh báo chỉ một lần mỗi đợt, rebuild aggregates | Báo động sai / cao |
| 11. Kiểm thử và docs | Chiến lược xuyên suốt, kiểm tra cuối khi rollout | Fixtures, runbooks, migration rehearsal và backout | SQLite + MySQL, diễn tập pilot và đối chiếu sổ/tồn/giá trị | Thiếu fixture đúng sản lượng / vừa |

Triển khai theo từng lát cắt: danh mục → phiếu nhập và tồn đầu → BOM từng size → capacity chỉ đọc → shadow cho nhóm món đủ recipe → enforce tại branch pilot. Costing nền phải vào schema trước đợt nhập đầu. Tách chuyển kho nâng cao và batch production sang đợt sau nếu branch pilot chỉ có một kho và pha theo đơn. Kiểm thử, audit và quyền là điều kiện của từng lát cắt. Chỉ mở rộng branch khi đã đối chiếu tồn, dữ liệu bán, số giữ hết hạn và tải concurrent theo ngưỡng được duyệt.

## Quyết định chờ chủ dự án phê duyệt

1. Branch pilot và danh sách SKU/size/topping. Chọn nguyên liệu theo dõi kho và mức thiếu cho phép với món chưa có BOM, đề xuất chặn khi enforce.
2. Một kho pha chế mỗi branch hay đa kho ngay, có cần lô, hạn dùng và FEFO ở MVP.
3. Giữ tại checkout, xuất khi Preparing, thời hạn QR tiền mặt/Pending và cách xử lý lô hết hạn hoặc đơn trả tiền muộn.
4. Phạm vi override recipe và quy trình phê duyệt global/branch, quy tắc yield/quantum, bao bì và topping thay thế.
5. WAC theo kho hay branch, xử lý giá mua/thuế/chiết khấu, giá chuyển kho, giá trả NCC và số liệu đầu kỳ.
6. Quyền staff ghi hao hụt/kiểm kê, tách người lập/duyệt, ngưỡng cảnh báo, ngưỡng acceptable variance và nguồn đo thực tế.
7. Cut-off đếm ngắn hay vận hành liên tục, thời điểm khóa sổ, số ngày giữ lịch sử báo cáo và ngưỡng hiệu năng cho pilot.

Dừng tại kế hoạch này để chờ chốt quyết định trước khi triển khai.
