# Trang chủ động

Admin → Hệ thống → **Cấu hình trang chủ** (`/admin/homepage-settings`, chỉ Quản trị hệ thống — quyền `settings.manage`).

## Chế độ

| Chế độ | 0 cơ sở công khai | 1 cơ sở | ≥ 2 cơ sở |
|---|---|---|---|
| Tự động (mặc định) | Trang trống | Trang một cơ sở | Trang danh sách |
| Một cơ sở | Trang trống | Cơ sở nổi bật¹ | Cơ sở nổi bật¹ |
| Nhiều cơ sở | Trang trống | Trang danh sách | Trang danh sách |

"Công khai" = `Branch::publiclyVisible()` (Đang hoạt động, Tạm đóng cửa). ¹ Nếu cơ sở nổi bật bị tắt hoặc xóa
(FK `nullOnDelete`), trang chủ tự xử lý như *Tự động* và trang cấu hình hiện cảnh báo — không lỗi 500.

## Thành phần

| Lớp | File |
|---|---|
| Cấu hình | `homepage_settings` · `HomepageSetting` · `HomepageSettingsService` (validate, audit `homepage.settings_updated`, cache `rememberForever`, xóa khi lưu) · `App\Data\HomepageConfig` |
| Resolver | `HomepageService::resolve()` → `ResolvedHomepage { layout: HomepageLayout, branch, fellBack }`; danh sách id cơ sở công khai cache 1 giờ, xóa khi `Branch` saved/deleted |
| Controller | `Public\HomeController` (một route `/`) |
| View | `public/home-single.blade.php`, `public/home.blade.php` (nhiều cơ sở), `public/home-empty.blade.php` |
| Component dùng chung | `x-branch.gallery`, `x-branch.map` (cũng dùng ở trang chi tiết cơ sở), `x-branch-card :actions` |

## Đặt chỗ

Một booking engine duy nhất: trang chủ một cơ sở nhúng `<livewire:booking.stay-search>` (giống `/branches/{slug}/rooms`):
ngày, số khách, loại chỗ ở → `BranchAvailabilityService` + `AccommodationPricingService` (giá theo ngày/cuối tuần) →
`checkout.stay` → `ReservationService` (khóa, kiểm tra lại chỗ và giá) → thanh toán hiện có.
Trang nhiều cơ sở: ô tìm kiếm → `SearchController` → tỉnh / cơ sở → `branches.rooms` → như trên.
Hệ thống tính **tổng số khách** và tự tính số chỗ cần, nên không có ô "trẻ em" / "số phòng".
Giá trên thẻ chỗ ở khi chưa chọn ngày ghi rõ **"Giá cơ bản từ … / đêm"**; giá thật hiện sau khi chọn ngày.

## SEO

- Tiêu đề/mô tả/ảnh OG lấy từ cấu hình, mặc định theo cơ sở (một cơ sở) hoặc mặc định Campe.
- Canonical trang chủ luôn là `/` (bỏ tham số tìm kiếm `check_in`, `check_out`…).
- JSON-LD trang chủ một cơ sở: `WebSite` + `Campground` với `@id`/`url` là URL trang cơ sở, nên trang cơ sở vẫn là bản chính;
  trang chi tiết cơ sở giữ canonical và URL riêng ở mọi chế độ. Sitemap không đổi.

## Kiểm thử

`tests/Feature/Public/DynamicHomepageTest.php` (15 test: các tổ hợp chế độ × số cơ sở, cơ sở nổi bật bị tắt/xóa,
tìm phòng ở trang một cơ sở với giá ngày thường/cuối tuần, hết chỗ, ngày sai, tìm kiếm nhiều cơ sở, cache,
phân quyền, trang admin, canonical/meta/JSON-LD, URL cơ sở trực tiếp). Đặt trùng đồng thời: `ConcurrentBookingTest` (cần MySQL).
