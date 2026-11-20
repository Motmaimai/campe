# Kế hoạch: Dynamic Homepage (Auto / Single / Multi) — ✅ đã triển khai (xem `docs/HOMEPAGE.md`)

## 1. Kiến trúc hiện tại (audit 2026-11-20)

| Phần | Hiện trạng |
|---|---|
| Route `/` | `Public\HomeController` → `public.home` — luôn là trang **nhiều điểm đến** (banner, ô tìm kiếm, điểm đến nổi bật, vùng miền, chỗ ở, cà phê, đánh giá). |
| Tìm kiếm | Form GET → `SearchController` (`destination=p:slug|b:slug`, `check_in`, `check_out`, `guests`) → chuyển tới `branches.rooms` / `destinations.province` / `destinations.index`. Không tự tính availability. |
| Chi tiết cơ sở | `/branches/{slug}` (`BranchController@show`, `BranchService::loadForPublicPage`) — hero + khung đặt chỗ, tổng quan + gallery (lightbox Alpine `gallery`), chỗ ở, thực đơn, tiện nghi, vị trí (MapLibre `campeMap`), nội quy/hủy, đánh giá. |
| Booking engine | `Livewire\Booking\StaySearch` (`/branches/{slug}/rooms`) → `BranchAvailabilityService::search` (sức chứa, số chỗ cần, chỗ trống) + `AccommodationPricingService::quote` (giá theo ngày/bảng giá theo thứ) → `checkout.stay` (`StayCheckout`) → `ReservationService` (khóa `lockForUpdate`, idempotency, kiểm tra lại giá/chỗ) → `PaymentService`. |
| Hiển thị công khai | `Branch::scopePubliclyVisible()` = `BranchStatus::publicCases()` (Đang hoạt động, Tạm đóng cửa). `isBookable()` = Active + `accepts_reservations`. |
| Cấu hình | Không có bảng settings chung: chỉ `payment_settings` (chuyên cho thanh toán, mã hóa) và `hero_banners` (nhiều slide). Mạng xã hội trong `config('campe.brand.social')`. |
| Filament | Trang cấu hình mẫu `Pages\PaymentSettings` (quyền `settings.manage`), `HeroBannerResource` (upload ảnh disk `public`). |
| SEO | Layout `x-layouts.app` nhận `title`, `description`, `canonical`, `ogImage`; sitemap có trang chủ, tỉnh, cơ sở. |

## 2. Thành phần tái sử dụng

`BranchService` (`loadForPublicPage`, `featured`, `destinationOptions`), `HighlightService`, `HeroBannerService`,
`MenuService::menuFor`, **`StaySearch` + `BranchAvailabilityService` + `AccommodationPricingService` + `StayCheckout` + `ReservationService`** (booking engine duy nhất),
component `x-ui.date-range`, `x-ui.guest-picker`, `x-branch-card`, `x-stay-card`, `x-menu.category`, `x-empty-state`, `x-section-heading`,
Alpine `gallery`, `campeMap`, `AuditLogger`, `DomainAction` (Filament).

## 3. Kiến trúc đề xuất

```
HomeController ──► HomepageService::resolve() ──► HomepageSettingsService::current()   (cache, xóa khi lưu)
                         │                         Branch::publiclyVisible() ids          (cache, xóa khi Branch đổi)
                         ▼
                ResolvedHomepage { layout: Single | Multi | Empty, branch?, fellBack }
        Single ─► BranchService::loadForPublicPage + MenuService::menuFor ─► view public.home-single
                     └─ <livewire:booking.stay-search :branch> (booking engine hiện có)
        Multi  ─► dữ liệu trang chủ hiện tại ─► view public.home (+ cấu hình hero/section/SEO)
        Empty  ─► view public.home-empty
```

- `HomepageService` đóng vai *HomepageModeResolver* (một class, không tách thêm abstraction).
- Không có `HomepagePricingService`/`AvailabilityService` mới: giá và chỗ trống chỉ đến từ service đặt chỗ hiện có.

## 4. Thay đổi database / cấu hình

Bảng mới `homepage_settings` (một dòng, chỉ thêm; không đụng bảng cũ):
`mode` (`HomepageMode`: auto/single/multi), `featured_branch_id` (FK `nullOnDelete`), `hero_title`, `hero_subtitle`,
`hero_image_path`, `cta_label`, `cta_url`, `featured_amenity_ids` (json), `featured_accommodation_type_ids` (json),
`sections` (json: bật/tắt từng khối), `seo_title`, `seo_description`, `seo_image_path`, `updated_by`.
Không dùng lại `payment_settings` (mã hóa, chuyên thanh toán) và `hero_banners` (slide nhiều ảnh, vẫn dùng cho chế độ Multi).

## 5. UI/UX

- **Single:** Hero ảnh lớn (ảnh cấu hình → ảnh bìa cơ sở → ảnh thư viện → minh họa có nhãn), tên Campe + cơ sở, tagline, địa chỉ, 2 CTA →
  thanh đặt chỗ (ngày + số khách + loại chỗ, *không* chọn cơ sở) và kết quả phòng trống ngay trên trang →
  Giới thiệu/điểm nổi bật/tiện ích → Chỗ ở (giá **“Giá cơ bản từ … /đêm”**, ghi rõ giá theo ngày tính khi chọn ngày) →
  Cà phê & trải nghiệm (thực đơn nổi bật, link gọi món riêng) → Thư viện ảnh (lightbox, lazy) → Vị trí (bản đồ, chỉ đường) → FAQ (nội quy, hủy, giờ nhận/trả, liên hệ, mạng xã hội).
- **Multi:** giữ trang hiện tại (đã có tìm kiếm điểm đến chỉ gồm tỉnh có cơ sở công khai, danh sách cơ sở), thêm tiêu đề/CTA/SEO/bật-tắt khối từ cấu hình.
- **Empty:** trạng thái trống chuyên nghiệp, không dữ liệu giả.
- Không thêm trường “trẻ em/số phòng”: nghiệp vụ hiện tính **tổng số khách** và tự tính số chỗ cần (`unitsNeeded`).

## 6. Luồng đặt chỗ

- Single: Trang chủ → `StaySearch` (cơ sở cố định từ cấu hình, khóa `#[Locked]`) → chọn chỗ → `checkout.stay` → xác nhận/thanh toán (không đổi).
- Multi: Trang chủ → `SearchController` → tỉnh/cơ sở → `branches.rooms` (`StaySearch`) → `checkout.stay` → …
- Kiểm tra ngày, sức chứa, chỗ trống, chống đặt trùng, tính lại giá khi xác nhận: **giữ nguyên** trong `StayPeriod`, `BranchAvailabilityService`, `ReservationService`.

## 7. Các bước triển khai

1. Enum + migration + model + `HomepageSettingsService` (validate, audit, cache) + trang Filament “Cấu hình trang chủ”.
2. `HomepageService::resolve()` + invalidation theo `Branch` saved/deleted.
3. View Single (tách gallery/vị trí thành component dùng chung với trang chi tiết cơ sở).
4. Multi: nối cấu hình vào trang hiện có; Empty state.
5. SEO (title/description/canonical/OG/JSON-LD), sitemap giữ nguyên.
6. Test + kiểm tra trình duyệt desktop/mobile + tài liệu.

## 8. Rủi ro & tương thích

- Mặc định `auto`: hệ thống đang có ≥2 cơ sở → trang chủ **không đổi** sau khi deploy.
- Cơ sở nổi bật bị tắt/xóa: FK `nullOnDelete` + fallback về Auto (không lỗi 500), Filament báo cảnh báo.
- Trùng nội dung trang chủ ↔ trang cơ sở: trang chủ Single dùng bản tóm tắt, canonical `/` (bỏ tham số tìm kiếm), JSON-LD `LodgingBusiness` trỏ `@id`/`url` về URL cơ sở; trang cơ sở giữ canonical riêng.
- `StaySearch` ghi tham số `check_in/check_out/guests` lên URL trang chủ — canonical luôn là `/`.
- Không cache availability/giá.

## 9. Kế hoạch kiểm thử

Feature test cho 18 tình huống trong yêu cầu (0/1/2 cơ sở × Auto/Single/Multi, cơ sở nổi bật bị tắt/xóa, tìm phòng ở Single
qua Livewire, Multi qua `SearchController`, hết chỗ, ngày sai, giá ngày thường/cuối tuần qua bảng giá, cache cập nhật khi lưu
cấu hình và khi đổi trạng thái cơ sở, URL cơ sở trực tiếp, canonical/OG/JSON-LD, quyền vào trang cấu hình).
Đặt trùng/đồng thời: test hiện có (`ConcurrentBookingTest` — chỉ chạy được trên MySQL). Giao diện: Playwright 390/768/1366 px.
