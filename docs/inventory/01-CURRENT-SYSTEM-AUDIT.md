# Audit hệ thống hiện tại

Phạm vi là mã nguồn, migration và test trong workspace Campe. Phiên bản khóa của Filament là 5.11.0. Kết quả dưới đây mô tả cấu trúc tìm thấy trong repo. Tình trạng triển khai, dữ liệu tồn thực tế và thao tác pha chế tại chi nhánh cần xác minh riêng.

| Module | Hiện có | Còn thiếu hoặc cần cải tiến | Thay đổi đề xuất | Ưu tiên |
|---|---|---|---|---|
| Product, Menu | Product dùng chung hoặc độc quyền chi nhánh. BranchMenuItem duy nhất theo chi nhánh và sản phẩm, có trạng thái bán thủ công | Tồn của nguyên liệu, trạng thái bán theo sức sản xuất | Kết hợp khả năng cung ứng và trạng thái bán thủ công, giữ Product làm danh mục chuẩn | P0 |
| Size, toppings | ProductVariant có SKU, giá và trạng thái. ModifierGroup/Option cấu hình lựa chọn và chênh giá | Định mức nguyên liệu theo size và tùy chọn | BOM theo variant và phần thay đổi theo option đã chọn | P0 |
| Kho | RoomInventoryService cho công suất phòng. InventoryTemplate cho tài sản bàn giao | Kho F&B, đơn vị, nhà cung cấp, phiếu nhập, lô, chuyển kho, kiểm kê nguyên liệu | Đặt miền F&B riêng, tránh trùng tên và quyền với bàn giao | P0 |
| Cart và pricing | OrderPricingService đọc menu theo branch, kiểm tra product, variant và modifier, định giá lại khi checkout | Gom nhu cầu của toàn giỏ và giữ nguyên liệu | Dùng kết quả định giá hiện có làm đầu vào cho kho | P0 |
| Đơn hàng | Snapshot tên/SKU/giá/số lượng và modifier. Liên kết danh mục có thể thành null khi xóa | Snapshot BOM, giá vốn, hoàn giữ nguyên liệu | Lưu snapshot và sự kiện kho riêng, bảo vệ tham chiếu lịch sử | P0 |
| POS | PosOrderService dùng OrderPricingService, OrderService và PaymentService. Catalog cache 30 phút | Cache động theo tồn, xử lý nguyên liệu khi thu tiền hoặc ghi phòng | Giữ kho trước khi chấp nhận giao dịch và tách trạng thái khả dụng khỏi cache danh mục | P0 |
| Web và QR | QR xác định bàn/phòng từ token. OrderService kiểm tra branch, vị trí và kỳ lưu trú, rồi tạo đơn chung | Giữ tồn trước khi khách trả tiền, thông báo món/topping thiếu | Giữ tồn tại checkout và đồng bộ thời hạn thanh toán | P0 |
| Payment | GatewayManager, SePay và PaymentSucceeded. Có dedupe webhook và logic xử lý tiền đến sau hủy | Phối hợp giữ tồn/hết hạn khi thanh toán chạy đồng thời | Khóa theo thứ tự nhất quán, diễn tập đua webhook và hủy | P0 |
| Reporting | DashboardService dùng salesCases gồm cả Pending. recognizedRevenue là luồng tài chính hiện có | COGS, sản lượng pha chế, tiêu hao đo được, chênh lệch, hao hụt | Báo cáo kho độc lập về grain và thời điểm, đối chiếu với doanh thu | P1 |

## Vòng đời đã truy vết

1. Product và biến thể nằm trong catalog. MenuService gắn sản phẩm vào chi nhánh. OrderPricingService đọc lại trạng thái, giá và option.
2. OrderCheckout gọi OrderService::place. Route QR chỉ bổ sung ngữ cảnh đã được xác thực. POS gọi PosOrderService::checkout rồi OrderService::createCounterOrder.
3. Web/QR trả trước bắt đầu AwaitingPayment, thanh toán thành công chuyển Pending. POS tiền mặt/VietQR được chuyển tiếp sang Confirmed sau thu, ghi phòng đi Pending rồi Confirmed khi phát hành tới quầy.
4. OrderStatus cho phép hủy ở AwaitingPayment, Pending, Confirmed, Preparing và Ready. Từ chối chỉ từ Pending. Hủy khách được phép ở AwaitingPayment/Pending. Scheduler hết hạn đơn chưa trả tiền mỗi phút. POS có nhánh kiểm tra và hoàn tiền riêng trước khi chuyển trạng thái.
5. Dedupe ở checkout theo khóa khách hoặc nhân viên và idempotency key. SePay dedupe theo gateway và event ID. Các cơ chế này chưa tạo invariant chống ghi kho trùng.

## Điểm xung đột cần xác minh trước khi triển khai

- PaymentService khóa payment trong một số đường đi, OrderService hủy và hết hạn từ phía order. FulfilPaidPayable gọi ngược OrderService khi thanh toán thành công. Kiểm tra tất cả call graph và transaction boundary trước khi thêm khóa kho.
- Cần xác minh thu tiền mặt thực tế xảy ra trước hay sau thao tác POS và nhà cung cấp có gửi dữ liệu lô/hạn hay không.
- Phải thống nhất chính sách option thay thế, bán qua nhiều kho trong cùng chi nhánh và định mức riêng chi nhánh.
- Không suy luận mức tồn hoặc giá vốn từ dữ liệu bán hiện tại. Đơn cũ thiếu bằng chứng BOM được đánh dấu ngoài phạm vi báo cáo tồn/giá vốn.

Nguồn trong repo  
[Schema catalog và order](../../database/migrations/2026_10_28_000400_create_menu_and_order_tables.php) · [Product](../../app/Models/Product.php) · [MenuService](../../app/Services/Menu/MenuService.php) · [Pricing](../../app/Services/Order/OrderPricingService.php) · [OrderService](../../app/Services/Order/OrderService.php) · [POS](../../app/Services/Pos/PosOrderService.php) · [QR](../../app/Services/Order/QrOrderingService.php) · [Payment](../../app/Services/Payment/PaymentService.php) · [Dashboard](../../app/Services/Reporting/DashboardService.php) · [Phân quyền](../SECURITY_AND_PERMISSIONS.md)
