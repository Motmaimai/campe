# Tự trừ kho nguyên liệu theo đơn — hiện trạng đã triển khai

Tài liệu 01–11 là kế hoạch ban đầu. File này mô tả những gì **đang chạy** trong code (12/2026).

## Một nơi ghi duy nhất

Mọi thay đổi trên các bảng `food_*` đi qua `App\Services\Inventory\FoodInventory`:
công thức (`publish`, `publishProduct`, `changeVersion`), chứng từ (`post`: nhập / hao hụt),
kiểm kê (`confirmCount`), mức tối thiểu (`setMinLevel`), chế độ (`setMode`), và phía đơn hàng
(`reserve`, `transition`). Màn hình chỉ đọc qua `InventoryOverview`, `UsageReconciliation`,
`InventoryHistory`.

## Chế độ trừ kho theo chi nhánh — `StockControlMode`

| Chế độ | Lên đơn | Đang pha | Thiếu hàng / thiếu công thức |
|---|---|---|---|
| `off` — Tắt trừ kho | Chỉ lưu công thức vào dòng đơn | Không trừ | Bán bình thường |
| `track` — Tự trừ kho, vẫn cho bán | Giữ nguyên liệu (`reserved`) | Trừ tồn | Vẫn bán; tồn được phép **âm**, hiện cảnh báo |
| `enforce` — Trừ kho và chặn bán | Giữ nguyên liệu, **chặn** nếu thiếu | Trừ tồn | Size thiếu công thức hoặc không đủ hàng → tạm hết món |

`food_inventory_settings.mode` (thay cột boolean `enforced` cũ). Chuyển từ `off` sang chế độ có
trừ kho sẽ **bù giữ** cho các đơn đang mở theo công thức đã chụp trên dòng đơn; đơn đã ở
"Đang pha"/"Sẵn sàng" được trừ luôn.

## Vòng đời theo đơn (QR, web, POS)

```
lên đơn ─ reserve() ─► Held ── Đang pha / Sẵn sàng / Hoàn tất ─► Consumed (movement sale)
                         │                                        │
                         └─ hủy / từ chối / hết hạn ─► Released    └─ hủy sau khi pha:
                                                                       đã pha, đổ bỏ  → Wasted   (sale_reversal + waste)
                                                                       chưa dùng      → Returned (sale_reversal)
```

- Định mức = Σ (lượng/ly ÷ (1 − hao hụt khi pha)) × số lượng, theo size và tùy chọn đã chọn.
  Dòng tùy chọn kiểu "thay thế" (`replaces`) bỏ dòng nguyên liệu gốc tương ứng.
- Chạy trong transaction tạo đơn / đổi trạng thái của `OrderService` (POS đi qua
  `PosOrderService` → `OrderService`). `food_balances` khóa `lockForUpdate` theo
  `ingredient_id` tăng dần, sau khóa đơn.
- Idempotent: một lần giữ cho mỗi đơn (`UNIQUE(order_id, ingredient_id)`), movement có
  `event_key` duy nhất (`order:`, `order-reversal:`, `order-waste:`); chỉ xử lý allocation đúng trạng thái.
- Hủy sau khi pha: nhân viên chọn "Đồ đã pha chưa?" ở POS (`PosOrders`) và admin
  (`OrderActions::cancel`). Không chọn → coi như đã pha (hao hụt). Hoàn tiền và hoàn kho là
  hai việc độc lập. Ghi audit `food_inventory.order_reversed`.

## Giá vốn

`food_balances.avg_cost` là giá bình quân. Xuất trong phạm vi tồn dương dùng tỉ lệ giá trị
tồn; khi tồn hết hoặc âm, xuất theo `avg_cost`. Hoàn kho đơn hủy dùng đúng giá đã xuất.

## Thất thoát & đối soát

`UsageReconciliation::report(from, to)` (ngày kinh doanh theo múi giờ chi nhánh, tối đa 3 tháng):

- Theo công thức = −Σ(sale + sale_reversal)
- Hao hụt đã báo = −Σ waste
- Thất thoát = −Σ stocktake (lượng và ₫) — kiểm kê đã đưa sổ về số đếm, nên điều chỉnh
  chính là phần không giải thích được.
- Đánh giá: ≤ 3% bình thường, ≤ 10% cần xem, > 10% bất thường, không có kiểm kê trong kỳ → chưa đối soát được.

Bảng `food_usage_measurements` (số đo tay cũ) được giữ nguyên dữ liệu nhưng không còn dùng.

## Màn hình `/admin/food-inventory`

- **Tồn kho**: mọi nguyên liệu theo dõi (kể cả chưa nhập), lọc Hết/âm · Sắp hết · Chưa kiểm,
  thao tác từng dòng Nhập / Hao hụt / Kiểm kê / Mức tối thiểu, phiếu kiểm kê nhiều nguyên liệu.
- **Công thức món**: `App\Livewire\Inventory\RecipeEditor` — chọn món, bảng nguyên liệu × size,
  hao hụt khi pha (%), topping cộng thêm / thay thế, chép size theo hệ số, giá vốn và % giá bán,
  lưu một lần cho mọi size thay đổi, lịch sử và dùng lại phiên bản.
- **Thất thoát & đối soát**: kỳ Hôm qua / 7 ngày / Tháng này, sắp theo ₫ thất thoát, xem chi tiết.
- **Lịch sử kho**: mỗi đơn là một dòng (món đã bán, nguyên liệu đã xuất gộp theo nguyên liệu,
  chi tiết từng biến động và tồn sau), kèm **doanh thu trước thuế, giá vốn nguyên liệu, lãi gộp và %**.
  Nhập kho / hao hụt / kiểm kê là dòng riêng. Thẻ tổng phía trên tính trên toàn bộ kết quả lọc
  (`InventoryHistory::totals`). Đơn hủy không tính doanh thu; đồ đã pha bị đổ vẫn tính giá vốn.
  Giá vốn chỉ gồm nguyên liệu có theo dõi kho.

## Kiểm thử

`tests/Feature/Inventory/FoodInventoryTest.php`: enforce POS, track cho âm, off + bù giữ,
hủy sau pha (hao hụt / hoàn kho), topping thay thế, QR hết hạn, đối soát, kiểm kê, trang
admin và trình soạn công thức có test cách ly chi nhánh.
