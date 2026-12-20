# Cổng vận hành (Staff Operations Portal) & biên bản bàn giao điện tử

## Truy cập

| Vai trò | `/admin` | `/staff` |
|---|---|---|
| Quản trị hệ thống | ✔ | ✔ (chọn chi nhánh ở thanh trên) |
| Quản lý chi nhánh | ✔ | ✔ (chi nhánh được giao) |
| Nhân viên chi nhánh | ✘ (403) | ✔ |
| Khách hàng | ✘ | ✘ |

Đăng nhập tại `/login`: nhân viên tự vào `/staff/dashboard`, quản lý vào `/admin` (có liên kết *Cổng vận hành & POS*).
Middleware `staff` (`EnsureStaffPortalAccess`) + quyền riêng của từng màn + chi nhánh (`StaffBranch` → `BranchScope::resolve`).

## Màn hình

| URL | Route | Nội dung |
|---|---|---|
| `/staff/dashboard` | `staff.dashboard` | Khách đến/chờ nhận phòng/chờ trả phòng, đang lưu trú, đơn POS, biên bản, bất thường; việc hôm nay |
| `/staff/pos` | `staff.pos` | POS hiện có (`PosTerminal`, layout `staff-pos` thu gọn) |
| `/staff/orders` | `staff.orders` | Lịch sử/xử lý đơn (`PosOrders`) |
| `/staff/orders/{mã}/print` | `staff.orders.print` | In nhiệt 58/80 mm |
| `/staff/orders/{mã}/display` | `staff.orders.display` | **Hóa đơn cho khách xem** — toàn màn hình, không menu nhân viên, VietQR khi chờ chuyển khoản |
| `/staff/reservations` | `staff.reservations` | Sắp đến · Chờ nhận phòng · Đang lưu trú · Sắp trả phòng · Đã hoàn tất · Đã hủy; tìm mã/tên/SĐT |
| `/staff/check-in`, `/staff/check-out` | `staff.check-in`, `staff.check-out` | Cùng danh sách, mở sẵn nhóm tương ứng |
| `/staff/reservations/{mã}` | `staff.reservations.show` | Thông tin, folio, biên bản, bất thường, thao tác |
| `/staff/handovers/{uuid}` | `staff.handovers.show` | Kiểm kê, khóa, mời ký, nhân viên ký |
| `/staff/handovers/{uuid}/customer` | `staff.handovers.customer` | Khách ký trên máy của quầy (không menu) |
| `/handover/{uuid}/sign?token=…` | `handover.sign` | Khách ký trên điện thoại (QR, URL ký số + token dùng một lần, 30 phút) |
| `/staff/receipts` | `staff.receipts` | In lại phiếu, cho khách xem, hóa đơn PDF |
| `/staff/reports` | `staff.reports` | Báo cáo tác nghiệp; doanh thu POS chỉ với quyền `reports.branch` |
| `/staff/performance` | `staff.performance` | KPI tháng của chính mình (tạm tính / đã chốt) và link giới thiệu, khai báo, hoa hồng — xem `docs/STAFF_PERFORMANCE.md` |

**URL POS cũ:** `/pos` → `/staff/pos`, `/pos/orders` → `/staff/orders`, `/pos/orders/{mã}/print` → `/staff/orders/{mã}/print`
(301, chỉ GET, giữ query; trang đích vẫn kiểm tra đăng nhập/quyền/chi nhánh). POS chưa từng có endpoint POST riêng (dùng Livewire), webhook thanh toán không đổi.

## Menu

**Tổng quan** · **Lưu trú** → *Đặt chỗ* (gồm cả nhận/trả phòng; số trên menu = khách chờ nhận + chờ trả hôm nay) ·
**Đồ uống** → *Bán hàng (POS)*, *Đơn hàng* (số = đơn đang xử lý) · **Tổng hợp** → *Hóa đơn*, *Báo cáo*.
`/staff/check-in`, `/staff/check-out` vẫn hoạt động (mở sẵn tab tương ứng). Danh sách đặt chỗ có số trên tab và cột **Việc tiếp theo**.

## Quy trình một lượt lưu trú (trang đặt chỗ)

`StayWorkflowService` (chỉ đọc) tính 9 bước; bước đầu tiên chưa xong được tô cam “Việc cần làm” kèm hướng dẫn và nút thao tác:

1. Xác nhận đặt chỗ · 2. Kiểm tra & gán phòng (*Gán chỗ tự động*) · 3. Kiểm kê khi nhận phòng (biên bản; bỏ qua nếu chưa có mẫu) ·
4. Thu tiền phòng (nên thu khi nhận phòng) · 5. Giao phòng · 6. Trong thời gian lưu trú (đồ uống ghi lưu trú, phụ phí) ·
7. Kiểm tra trả phòng (so với biên bản đã ký; bất thường chờ quản lý) · 8. Thu tiền còn lại (bắt buộc trước khi trả phòng) · 9. Trả phòng.

Khối **Thanh toán**: tiền phòng, phụ phí, giảm giá, đồ uống ghi lưu trú, **tổng phải thu**, **đã thu**, **còn phải thu**, các khoản đã nhận và chuyển khoản đang chờ.
**Thu tiền** (quyền `payments.collect_desk` — nhân viên, quản lý), ba lựa chọn:
- **Tiền mặt**: số tiền thu (nút *Thu đủ*), *khách đưa* → tự tính **tiền thối**, ghi chú → *Xác nhận đã nhận tiền mặt*.
- **VietQR**: hiện mã số còn lại cho khách quét (tự xác nhận nếu có SePay); khi khách đã chuyển: **chụp/tải ảnh giao dịch** → *Xác nhận đã nhận chuyển khoản* — xác nhận đúng giao dịch QR đang chờ (không tạo giao dịch thứ hai).
- **Chuyển khoản** (khách tự chuyển vào tài khoản): số tiền + ảnh giao dịch bắt buộc + ghi chú.

Không thu vượt số còn phải thu. Mỗi khoản lưu người thu, thời gian, tiền khách đưa, ảnh (đĩa riêng tư, `/staff/payments/{mã}/proof`) và audit `payment.collected_at_desk` (SHA-256 của ảnh).
Quản lý xem ảnh trong Admin → Đặt chỗ → Giao dịch (*Xem ảnh giao dịch*). Thu đủ vẫn chỉ bắt buộc khi trả phòng.

## Biên bản bàn giao

1. **Mẫu kiểm kê** — Admin → Chi nhánh → *Mẫu kiểm kê tài sản* (quyền `inventory.manage`): theo loại chỗ ở hoặc một chỗ cụ thể (ưu tiên),
   mỗi mục có tên, danh mục, SL chuẩn, đơn vị, tình trạng chuẩn, bắt buộc, ghi chú; *điều khoản đã phê duyệt*. Không có danh sách cứng trong code.
2. **Nhận phòng** — Đặt chỗ → *Lập biên bản nhận phòng*: gán chỗ (như check-in hiện có), chụp **snapshot** từ mẫu.
   Nhân viên ghi SL thực tế, tình trạng (Tốt / Đã qua sử dụng / Hư hỏng nhẹ / Hư hỏng nặng / Thiếu / Không áp dụng), ghi chú, ảnh.
   *Khóa & mời khách ký* chỉ khi các mục bắt buộc đã kiểm → nội dung đóng băng (SHA-256, phiên bản).
   Khách ký (tại quầy: nhân viên xác nhận đã đối chiếu giấy tờ; hoặc QR trên điện thoại) → nhân viên ký **sau cùng** →
   PDF lưu riêng tư → `ReservationService::checkIn()`. Khách không đồng ý: ý kiến được lưu, nhân viên *Mở lại để sửa* (phiên bản mới, QR cũ vô hiệu).
3. **Trả phòng** — *Kiểm tra trả phòng*: copy từ **biên bản nhận phòng đã ký** (không từ mẫu). Mục khác lúc nhận được tô đỏ;
   khi khóa, mỗi khác biệt thành **bất thường** (thiếu / hư hỏng / lệch số lượng). Khách ký (xác nhận) hoặc **từ chối** (ghi ý kiến → *Khách không đồng ý*);
   *Khách vắng mặt* cần `handover.resolve`. Không bao giờ ký thay khách. Nhân viên ký → PDF → nếu không còn bất thường mở thì `ReservationService::checkOut()`
   (quy tắc folio hiện có vẫn áp dụng); nếu còn, quản lý xử lý rồi bấm *Trả phòng*.
4. **Xử lý bất thường** (Quản lý, `handover.resolve`): *Ghi phí* (qua `StayChargeService` → folio; chỉ khi khách còn lưu trú) hoặc *Không tính phí*, bắt buộc ghi chú, có audit.
   Sự cố phát hiện **sau** trả phòng: nhân viên ghi nhận trên trang đặt chỗ (chỉ để theo dõi, không tự thu phí).

Không có điều khoản bồi thường mặc định; chỉ dùng điều khoản được quản lý phê duyệt trong mẫu.

## Xem trong trang quản trị

Admin → Đặt chỗ → mở một đặt chỗ → khối **Biên bản bàn giao & kiểm kê**: từng biên bản (nhận/trả phòng), trạng thái, phiên bản,
danh sách tài sản (khi trả phòng: so với lúc nhận, dòng khác biệt tô đỏ), chữ ký khách/nhân viên và phương thức xác minh,
ý kiến của khách, kết quả kiểm tra mã băm, **Tải PDF** và **Mở ở Cổng vận hành**; bên dưới là các bất thường và cách đã xử lý.
Ghi phí/đóng bất thường thực hiện ở Cổng vận hành (quyền `handover.resolve`).

## Chữ ký & bằng chứng

Mỗi chữ ký lưu: ảnh PNG (đĩa riêng tư) + SHA-256, người ký, vai trò, phương thức (*tại quầy, đã đối chiếu giấy tờ* / *liên kết có thời hạn* / *tài khoản nhân viên*),
`document_hash` + phiên bản đã chấp nhận, IP, trình duyệt, thời điểm UTC; audit `handover.*`. Ảnh chữ ký không được coi là đủ để xác minh danh tính:
phương thức xác minh luôn đi kèm. Dòng biên bản/chữ ký bất biến ở tầng model; trang biên bản hiển thị *Toàn vẹn nội dung: Khớp mã băm*.

## Kiểm thử

`tests/Feature/Staff/HandoverTest.php` (snapshot, chữ ký, PDF, bất biến, link hết hạn/dùng lại/phiên bản cũ, so sánh với snapshot đã ký,
từ chối ký, phí cần quyền, vắng mặt, chéo chi nhánh, 123 mục), `StaffPortalTest.php` (phân quyền, đăng nhập, IDOR, luồng Livewire đầy đủ, báo cáo, mẫu),
`tests/Feature/Pos/PosOrderTest.php` (POS ở URL mới, URL cũ, hóa đơn cho khách).

## Hướng dẫn nhanh cho nhân viên

1. Đăng nhập → **Tổng quan**: xem khách cần nhận/trả phòng.
2. **Đặt chỗ** (tab *Chờ nhận phòng*) → **Xử lý** → làm theo bước đang tô cam. Ví dụ nhận phòng: chọn khách → *Lập biên bản nhận phòng* → kiểm từng mục (hoặc *Đánh dấu còn lại: đủ & tốt* rồi sửa mục khác) → chụp ảnh nếu có hư hỏng →
   *Khóa & mời khách ký* → đưa máy cho khách (*Khách ký trên máy này*, tích “đã đối chiếu giấy tờ”) hoặc cho khách quét QR → nhân viên ký → xong, khách đã nhận phòng.
3. **Trả phòng** → *Kiểm tra trả phòng* → kiểm lại → khóa → khách ký hoặc ghi ý kiến không đồng ý → nhân viên ký. Nếu có bất thường, báo quản lý xử lý trước khi bấm *Trả phòng*.
4. **Bán hàng (POS)** như trước; sau khi tạo đơn bấm **Hiển thị cho khách** để khách xem hóa đơn/quét VietQR.
5. **Hóa đơn**: in lại phiếu, cho khách xem, mở PDF. **Báo cáo**: số việc đã làm và còn lại.
