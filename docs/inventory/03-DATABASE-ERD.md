# ERD và kế hoạch dữ liệu

Tên bảng minh họa có tiền tố F&B tại bước chốt migration nếu cần tránh va chạm. Các bảng dưới đây là đề xuất. branches, products, product_variants, modifier_options, orders, order_items và users là tham chiếu hiện hữu.

```mermaid
erDiagram
    BRANCHES ||--o{ INVENTORY_BALANCES : owns
    INGREDIENTS ||--o{ INGREDIENT_CONVERSIONS : defines
    INGREDIENTS ||--o{ INVENTORY_BALANCES : stocked
    INVENTORY_BALANCES ||--o{ INVENTORY_MOVEMENTS : ledger
    INVENTORY_BALANCES ||--o{ INVENTORY_LOTS : partitions
    SUPPLIERS ||--o{ RECEIPTS : supplies
    RECEIPTS ||--o{ RECEIPT_LINES : contains
    TRANSFERS ||--o{ TRANSFER_LINES : contains
    STOCKTAKES ||--o{ STOCKTAKE_LINES : contains
    PRODUCTS ||--o{ PRODUCT_RECIPES : defines
    PRODUCT_RECIPES ||--o{ RECIPE_VERSIONS : versions
    RECIPE_VERSIONS ||--o{ RECIPE_LINES : contains
    INGREDIENTS ||--o{ RECIPE_LINES : used
    ORDER_ITEMS ||--o{ ORDER_RECIPE_SNAPSHOTS : freezes
    ORDERS ||--o{ STOCK_RESERVATIONS : holds
    INVENTORY_BALANCES ||--o{ STOCK_RESERVATIONS : allocates
    PRODUCTION_RECORDS ||--o{ PRODUCTION_LINES : measures
```

| Bảng | Mục đích, cột và quan hệ | Khóa, chỉ mục và ràng buộc |
|---|---|---|
| ingredients, ingredient_units, ingredient_conversions | code, name, category, active, tracked, base_unit_id FK, shelf_life, storage; unit code/dimension; conversion ingredient/from/to, numerator/denominator, hiệu lực | code unique, conversion unique theo ingredient/from/to/version. Hệ số dương. Đơn vị gốc bất biến sau khi có movement |
| suppliers, ingredient_suppliers | Nhà cung cấp, trạng thái, thông tin liên hệ, mã hàng, quy cách, đơn vị mua | unique supplier + ingredient + pack. Quyền đọc giá riêng. Lịch sử giá có chứng từ nhập |
| inventory_locations, inventory_balances | location thuộc branch, mã kho; balance branch/location/ingredient, on_hand, reserved, blocked, giá trị và WAC; ngưỡng min/max/reorder | unique branch/location/ingredient. FK bảo đảm location thuộc branch. Kiểm soát phương trình tồn, không ghi âm ngoài chính sách |
| inventory_lots | balance ID, mã lô, receipt line, hạn dùng, tình trạng và số lượng | index balance, expiry, id. Lô ghi theo dòng nhập, phân vùng khả dụng. MVP có thể trì hoãn nếu nghiệp vụ chấp thuận |
| inventory_movements | branch/location/ingredient, lot, movement kind, signed base qty, conversion snapshot, cost/value delta, currency, source, reason, actor, effective_at, posted_at, reversal_of | unique event_key, index branch/location/ingredient/id và branch/effective_at. FK nghiệp vụ hoặc source registry. FK đảo và giới hạn đảo tối đa theo dòng gốc |
| inventory_receipts, receipt_lines | branch/location, supplier, trạng thái, chứng từ NCC, actor; ingredient, qty mua, quy đổi, qty gốc, đơn giá, tiền, lot/expiry | unique mã phiếu theo branch, unique receipt/line. Chống trùng hóa đơn khi cùng supplier và branch nếu có khóa nguồn ổn định |
| inventory_transfers, transfer_lines | branch/location nguồn và đích, số lượng, giá trị chuyển, out/in references, trạng thái, người xuất/nhận | unique transfer/line, index branch theo cả hai đầu. Số nhận lũy kế ≤ số đã xuất. Hoàn hàng bằng movement đối ứng |
| product_recipes, recipe_versions, recipe_lines | branch tùy chọn, product_id, variant_id/option_id tùy scope, version, trạng thái, from/to, yield; ingredient, net qty, unit, conversion, operation, loại bao bì | scope_key không null unique để tránh NULL unique trên MySQL; unique recipe/version. Khóa recipe khi publish để chặn khoảng hiệu lực chồng lấn. Validate variant/option thực sự thuộc Product |
| order_recipe_snapshots, stock_reservations | Snapshot dòng order theo ingredient và version, lượng gốc trước/sau hao hụt, units, option, giá chuẩn/currency, tên lưu lịch sử; giữ theo order/balance/lot, qty, expires, state | unique order item/ingredient và bảng thành phần nếu cần nhiều nguồn. Reservation unique theo order/balance/lot bằng khóa không null, index state/expires_at và order. Khóa order trước cập nhật trạng thái |
| stocktakes, stocktake_lines | branch/location, cut-off, watermark, state, actor, actual, system snapshot, lý do, phiên/recount | unique kỳ/ingredient/lot, index branch/state. Duyệt một lần, adjustment dùng event_key theo dòng |
| production_records, production_lines, waste_records | Branch, period, batch/order nếu có, ingredient, lượng đo, output, nguồn đo và lý do. Waste liên kết source và movement nếu cần xuất riêng | index branch/period/ingredient, unique business event key. Theo dõi phần waste đã nằm trong actual |
| inventory_alerts | Branch, severity, entity, type, first/last seen, trạng thái, actionable text | unique dedupe key, index branch/state/severity |

Dùng DECIMAL(20,6) gợi ý cho lượng gốc và DECIMAL(24,10) cho giá vốn đơn vị. Lưu tiền chứng từ theo tiền tệ và biểu diễn Money; giá đơn vị siêu nhỏ dùng số thập phân chính xác, phân bổ phần dư làm tròn tại tổng dòng/chứng từ. Kiểm tra scale theo số liệu pilot. Quy đổi lưu tử/mẫu hoặc decimal chính xác, lưu snapshot để không đổi số cũ. Dùng FK restrict cho dữ liệu đã ghi sổ, deactivate thay xóa. Bảng thuộc branch áp dụng forUserScope và kiểm tra khóa ngoại cùng scope; movement có nguồn idempotent, không cascade delete dữ liệu lịch sử.

## Migration theo giai đoạn

Tạo bảng cộng thêm, giữ feature flag tắt. Thử migration và rollback schema trên SQLite và MySQL với tên index ngắn. Seed đơn vị chuẩn và mapping do chi nhánh duyệt. Đưa tồn đầu và giá đầu kỳ qua chứng từ đã ký duyệt tại cut-off. Giữ BOM/cost lịch sử ở trạng thái chưa có dữ liệu đối với các đơn trước thời điểm bật. Chạy đối chiếu shadow rồi bật theo branch. Khi rollback tính năng đang chạy, ngừng nhận đơn có giữ mới và giải quyết lượng giữ còn mở, lưu nguyên sổ để kiểm toán.
