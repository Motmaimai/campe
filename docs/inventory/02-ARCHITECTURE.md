# Kiến trúc Inventory & Recipe

Miền F&B đề xuất đặt tại app/Services/Inventory. Data/DTO chịu trách nhiệm biểu diễn lượng quy đổi, yêu cầu BOM và chứng từ. Filament/Livewire gọi service và dùng chính sách hiện hành. Các tên dưới đây là đề xuất.

| Trách nhiệm | Service đề xuất | Điểm tích hợp |
|---|---|---|
| Chuẩn hóa định lượng | IngredientConversionService | Mua hàng, recipe, kiểm kê |
| Soạn và phát hành định mức | RecipeService, RecipeResolver | Product, biến thể, option, branch |
| Nhập/xuất bất biến và balance | StockLedgerService | Phiếu nhập, chuyển kho, kiểm kê, pha chế |
| Giữ, tiêu hao và giải phóng | OrderInventoryService | Transaction OrderService, POS và scheduler |
| Năng lực sản xuất, trạng thái bán | ProductionCapacityService | Menu, POS, Product Detail |
| Giá vốn và thống kê | InventoryCostService, InventoryReportingService | Báo cáo theo branch và thời điểm, dữ liệu đọc |
| Duyệt kiểm kê và hao hụt | StocktakeService, WasteService | Admin và staff portal, audit |

## Kiến trúc ghi và đọc

Chứng từ được duyệt sinh movement và cập nhật balance trong một transaction. Sổ là dữ liệu truy vết, balance là projection đồng bộ phục vụ checkout. Tổng hợp báo cáo nặng chạy sau commit, có watermark và khả năng tính lại theo kỳ. Đọc availability theo lô/batch truy vấn cho các variant và option của màn hình. Cache capacity chỉ phục vụ hiển thị, khóa và đọc mới là điều kiện giao dịch. Phiên bản cache theo branch và invalidation sau commit khi balance, reservation, BOM hoặc trạng thái menu thay đổi. Hết hạn lô cũng cần cập nhật trạng thái đọc.

## Quyền và phạm vi

| Vai trò | Quyền đề xuất |
|---|---|
| Super Admin | Toàn branch, quản lý danh mục nguyên liệu, nhà cung cấp, BOM global, chính sách và báo cáo toàn hệ thống |
| Branch Admin | Nhập/xuất, duyệt kiểm kê, giá vốn và báo cáo branch được gán. Override recipe nếu được cấp riêng |
| Branch Staff | Vận hành tại /staff, ghi nhận pha chế, nhập số đếm hoặc báo hao hụt nếu được quyền cụ thể |
| Customer | Chỉ nhận trạng thái món và tùy chọn có thể đặt |

Mở rộng Permission hiện có theo nhóm quyền food_inventory.view, receive, stocktake_count, stocktake_approve, adjust, waste_record, costs_view, recipes_publish_global và recipes_publish_branch. Gắn quyền vào UserRole hoặc cơ chế cấp quyền phù hợp repo khi triển khai. Quyền inventory.manage hiện thuộc tài sản bàn giao. Service nhận actor và kiểm tra branch nguồn/đích, khóa ID phía Livewire, lọc ở query, kiểm tra join cùng branch và kiểm thử truy cập trực tiếp. Dự kiến kiểm soát người lập và người duyệt độc lập đối với chứng từ điều chỉnh vượt ngưỡng.

## Cảnh báo

Duy trì trạng thái mở/đã đọc/đã xử lý, severity, branch, đối tượng, lý do, hành động gợi ý, lần đầu/lần gần nhất. Khóa dedupe theo branch + đối tượng + loại + kỳ hoặc đợt sự cố. Low stock, reorder, hết tồn, hết hạn sắp tới, BOM thiếu/ngừng hiệu lực, món hết bán, giá nhập tăng và variance/waste vượt ngưỡng được đánh giá theo sự kiện hoặc lịch. Tồn âm là cảnh báo lỗi invariant với mặc định chặn ghi. Dùng AuditLogger cho publish, override, điều chỉnh và duyệt. Thông báo ra ngoài theo ActivityOccurred nếu bật.
