# KPI nhân viên & hoa hồng giới thiệu

Hai module dùng chung bảng cấu hình theo chi nhánh (`staff_incentive_policies`).
Nhân viên xem ở `/staff/performance` ("Hiệu suất & hoa hồng"). Quản lý chấm,
chốt, duyệt và chi trong `/admin` ("KPI nhân viên", "Hoa hồng giới thiệu").
Quyền quản lý: `staff_performance.manage` (Super Admin, Branch Admin chi nhánh mình).

## KPI tháng

`App\Services\Performance\KpiService`. Tháng tính theo múi giờ chi nhánh
(`YYYY-MM`). Mỗi hạng mục chấm 0–100 chỉ từ dữ liệu trong database
(`App\Enums\Staff\KpiMetric`):

| Hạng mục | Trọng số mặc định | Cách tính |
|---|---:|---|
| Chuyên cần & đúng giờ | 30% | Ca đã công bố và đã bắt đầu, trừ ca nghỉ đã duyệt: 70 × (ca đã nhận / ca phải làm) + 30 × (ca đúng giờ / ca đã nhận). Trễ = nhận ca sau giờ bắt đầu + thời gian ân hạn của mẫu ca. |
| Vận hành lưu trú | 20% | Lượt nhận phòng (`checked_in_by`) + trả phòng (`checked_out_by`) + biên bản bàn giao hoàn tất do nhân viên lập, so với chỉ tiêu (mặc định 30/tháng). |
| Doanh số & giới thiệu | 20% | Doanh thu đơn POS hoàn thành do nhân viên bán + giá trị đặt chỗ nhân viên giới thiệu (hoa hồng chưa bị từ chối), so với chỉ tiêu (mặc định 20.000.000 ₫). |
| Đánh giá của quản lý | 20% | 1–5 sao × 20. |
| Hài lòng của khách | 10% | Điểm trung bình đánh giá đã xuất bản của chi nhánh trong tháng × 20 (điểm chung cả đội). |

Hạng mục không có dữ liệu (chưa có ca, chưa chấm, chưa có đánh giá) **không
tính**; trọng số còn lại được quy đổi về 100% để không phạt nhân viên vì điều
không đo được. Xếp loại (`KpiGrade`): A ≥ 90 Xuất sắc · B ≥ 75 Tốt · C ≥ 60 Đạt · D < 60 Cần cải thiện.

Vòng đời (`KpiScorecardStatus`): `draft` (tạm tính, cập nhật liên tục) →
`finalized`. Quản lý chỉ chốt khi tháng đã kết thúc; chốt lưu ảnh chụp các
hạng mục, điểm, xếp loại vào `kpi_scorecards` và không chấm lại được. Không ai
tự chấm điểm cho mình. Trọng số (tổng 100%) và chỉ tiêu đổi trong "Cấu hình KPI
& hoa hồng" (có ghi audit).

## Hoa hồng giới thiệu

`App\Services\Performance\ReferralService` — mọi thay đổi trạng thái đi qua
service này (audit `commission.*`).

1. Nhân viên (Branch Staff/Branch Admin của chi nhánh) tạo link theo kênh
   (`ReferralChannel`: Facebook, TikTok, Zalo…). Link `/gioi-thieu/{code}` đếm
   lượt mở, ghi mã vào **session** (không đặt cookie riêng) và mở trang chỗ nghỉ
   của chi nhánh. Khách cũng có thể tự nhập mã ở bước xác nhận đặt chỗ.
2. Khi đặt chỗ, `StayCheckout` gọi `attributeBooking()`: chỉ ghi nhận nếu link
   còn hoạt động, cùng chi nhánh với đặt chỗ, người giới thiệu còn làm ở chi
   nhánh, và **không phải đặt chỗ của chính nhân viên** (trùng tài khoản hoặc
   email). Mã sai không bao giờ làm hỏng đặt chỗ.
3. Khách đặt mà quên mã: nhân viên "khai báo" (`claim`) trong
   `attribution_days` ngày (mặc định 30) kèm mô tả; quản lý cũng có thể "ghi
   nhận thủ công" (`assign`) kèm lý do.
4. Mỗi đặt chỗ chỉ một người được ghi nhận (`commissions.reservation_id` unique).
   Cơ sở = tổng tiền đặt chỗ do server tính; tỷ lệ = cấu hình chi nhánh lúc ghi
   nhận (mặc định 5%, tối đa 30%); số tiền làm tròn đến đồng.

Vòng đời (`CommissionStatus`): `pending → approved → paid`, `pending/approved →
rejected`. Hủy/hết hạn/không đến → tự động `rejected` (listener
`SyncReferralCommission` trên `ActivityOccurred`, và `reconcile()` khi mở danh
sách). Quản lý chỉ duyệt khi khách **đã trả phòng**, không tự duyệt/chi hoa
hồng của mình; "Đã chi" cần mã chứng từ (kỳ lương, phiếu chi).

## Kiểm thử

`tests/Feature/Staff/StaffPerformanceTest.php`: đặt chỗ qua link, chặn tự
giới thiệu và chéo chi nhánh, khai báo, duyệt/chi, cách ly chi nhánh, công thức
KPI, chốt tháng, trọng số, trang nhân viên và trang quản trị.
