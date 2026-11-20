# POS bán hàng tại quầy

Màn hình bán hàng cho nhân viên quầy cà phê của từng chi nhánh, nằm trong **Staff Portal**:
`/staff/pos` (bán hàng), `/staff/orders` (lịch sử/xử lý đơn), `/staff/orders/{mã}/print` (in nhiệt 58/80 mm),
`/staff/orders/{mã}/display` (hóa đơn cho khách xem, toàn màn hình / màn hình thứ hai).
URL cũ `/pos`, `/pos/orders`, `/pos/orders/{mã}/print` chuyển hướng 301 (chỉ GET, giữ query) — xem `docs/STAFF_PORTAL.md`.

## Kiến trúc (tái sử dụng, không bảng/model trùng)

| Lớp | Thành phần |
|---|---|
| Livewire | `Pos\PosTerminal` (bán hàng), `Pos\PosOrders` (lịch sử/chi tiết) — mọi lệnh gọi `#[Renderless]` hoặc chỉ render danh sách |
| Controller | `Pos\PosPrintController` (hóa đơn / phiếu pha chế) |
| Service mới | `Pos\PosOrderService` (điều phối bán tại quầy), `Pos\PosMenuService` (menu đã định dạng + cache) |
| Service dùng lại | `OrderPricingService` (giá), `OrderService` (`createCounterOrder`, `releaseCounterOrder`, `transition`), `PaymentService` (`createFor`, `markSucceeded`, `recordOfflinePayment`), `RefundService`, `PaymentGatewayManager`, `AuditLogger`, `FolioService` |
| Enum | `OrderChannel` (online/pos), `OrderType::Takeaway/Counter` (+ `DineIn` = bàn/khu vực), `PaymentMethod::Cash`, `Permission::PosOperate/PosDiscount` |
| DTO | `PosSale` (dữ liệu quầy gửi lên — **không có giá**) |

Giỏ hàng nằm ở trình duyệt (Alpine, `resources/js/pos/terminal.js`): thêm món/đổi số lượng không gọi server.
Giá hiển thị chỉ để xem; khi thanh toán server **tính lại toàn bộ** và so tạm tính với số màn hình đã hiện —
lệch thì từ chối (`PosPriceChanged`) và trả menu mới để nhân viên xem lại.

## Luồng đơn

| Thanh toán | Trạng thái | Ghi chú |
|---|---|---|
| Tiền mặt | `AwaitingPayment` → thu tiền (`Desk`, `cash`, `tendered_amount`) → `Pending` → `Confirmed` | Khách đưa < tổng ⇒ từ chối (không có cơ chế ghi nợ). Audit `pos.cash_collected`. |
| VietQR | `AwaitingPayment` + giao dịch `pending` (hạn `orderPaymentWindowMinutes`) | Mở QR **không** đánh dấu đã trả. SePay tự xác nhận; hoặc nhân viên có `payments.collect_desk` **tải ảnh giao dịch** rồi xác nhận (`PaymentService::confirmTransferWithProof`, audit kèm SHA-256 ảnh) — trên màn POS (khung QR) hoặc màn Đơn hàng; quản lý có `payments.record_offline` có thể xác nhận không cần ảnh (đối soát tài khoản). Luôn xác nhận đúng giao dịch đang chờ, không tạo giao dịch mới. Quá hạn ⇒ lịch tự hủy như đơn online. |
| Ghi vào lưu trú | `Pending` → `Confirmed` | Chỉ khách **đã nhận phòng** tại chính chi nhánh; tiền vào folio. |

Sau đó: Xác nhận → Đang chuẩn bị → Sẵn sàng → Hoàn thành theo `OrderStatus::nextFulfilmentStep()`; không có ô chọn trạng thái tự do.
Hủy: cần lý do; đơn **đã thu tiền** chỉ người có `refunds.create` hủy được và hệ thống ghi hoàn tiền trước khi hủy.
Mỗi lần thanh toán có khóa idempotency (một khóa/giỏ; bấm đúp, mất mạng gửi lại đều trả về cùng một đơn) —
`UNIQUE(created_by, idempotency_key)`.

## Phân quyền

| Quyền | Super Admin | Quản lý chi nhánh | Nhân viên |
|---|---|---|---|
| `pos.operate` — bán hàng, thu tiền mặt, in, chuyển bước, hủy đơn chưa thu | ✔ | chi nhánh mình | chi nhánh mình |
| `pos.discount` — giảm giá (bắt buộc lý do, audit) | ✔ | ✔ | |
| `payments.record_offline` — xác nhận chuyển khoản thủ công | ✔ | ✔ | |
| `refunds.create` — hủy đơn đã thu tiền (hoàn tiền) | ✔ | ✔ | |

Chi nhánh lấy từ `BranchScope::resolve` (khóa trong component, kiểm tra lại ở mọi request); `branch_id` gửi lên bị bỏ qua.
Super Admin chọn chi nhánh trên thanh đầu.

## Hiệu năng

- Menu cache theo chi nhánh (mảng thuần, 30 phút) với khóa phiên bản; lưu/xóa `Product`, `ProductVariant`,
  `ModifierGroup`, `ModifierOption`, `MenuCategory`, `BranchMenuItem` làm mất hiệu lực (`AppServiceProvider`).
  Không cache đơn/thanh toán.
- Tìm món lọc phía trình duyệt (debounce 150 ms); ảnh `loading="lazy"`.
- Chỉ poll trạng thái khi đang hiện mã QR (4 s nếu SePay, 10 s nếu đối soát tay); lịch sử đơn phân trang 20, eager load.

## In

`/staff/orders/{mã}/print?kind=receipt|kitchen&paper=58|80` — `@page size: 58mm/80mm`, in bằng hộp thoại của trình duyệt
qua iframe ẩn. Hóa đơn tự in sau khi thanh toán xong; phiếu pha chế in bằng nút. Khổ giấy lưu theo máy (localStorage).
Phiếu là **phiếu thu nội bộ**, không phải hóa đơn GTGT.

## Chưa có (không giả lập)

Quản lý ca/két tiền, tồn kho nguyên liệu, máy in ESC/POS trực tiếp, thanh toán thẻ — chưa có module tương ứng.
Đơn POS phát `ActivityOccurred` như đơn online, nên kênh Telegram đăng ký "Đơn mới" cũng nhận đơn tại quầy.

## Hướng dẫn nhanh cho nhân viên

1. Đăng nhập → **Cổng vận hành** → **Bán hàng (POS)** (`/staff/pos`).
2. Chạm món: món không có tùy chọn bắt buộc được thêm ngay; món có size/topping mở bảng chọn. Nút **Tùy chỉnh** ở góc thẻ để thêm ghi chú/topping cho món thêm nhanh. Phím `/` để tìm.
3. Trong giỏ: +/− số lượng, bút chì để ghi chú, thùng rác để xóa.
4. Chọn **Mang đi / Dùng tại quầy / Dùng tại chỗ** (nhập số bàn/khu vực).
5. Chọn thanh toán: **Tiền mặt** (nhập hoặc bấm nhanh số tiền khách đưa → xem tiền thối), **VietQR** (khách quét; chờ xác nhận), **Ghi lưu trú** (chọn khách đang ở).
6. **Hoàn tất** → hóa đơn tự in; bấm **Phiếu pha chế** cho quầy bar; **Đơn mới** để bán tiếp.
7. **Lịch sử đơn**: tìm theo mã/SĐT, lọc ngày/nhân viên/kênh; chuyển bước pha chế, in lại, hủy (có lý do).
