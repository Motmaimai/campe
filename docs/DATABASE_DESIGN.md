# Database Design

MySQL 8 / MariaDB in production (InnoDB, `utf8mb4`). Migrations live in
`database/migrations`. Conventions:

- Money: `decimal(12,2)`, currency `char(3)` on financial records (`VND`).
- Timestamps: UTC. Calendar dates (stays, rate ranges): `DATE`, written as
  `Y-m-d` through `App\Casts\DateOnly`.
- Status columns: `varchar` holding an `App\Enums\*` backed value (no DB
  `ENUM`, so adding a state is a code change, not a table rebuild).
- Public identifiers: `slug` (branches, provinces) or `code` (reservations,
  orders, payments `reference`). Numeric ids never appear in public URLs.
- Index and constraint names must fit MySQL's 64-character limit; long
  composite indexes get explicit names (e.g. `accommodation_rates_type_dates_index`).
- Deletion policy is explicit per foreign key (see tables). Anything with
  financial history uses `RESTRICT`; branches are deactivated, not deleted.

## Entity overview

```
provinces 1─* branches 1─* branch_opening_hours
                  │  *─* amenities (amenity_branch)
                  │  1─* branch_images
                  │  *─* users (branch_user)        ← branch membership / tenant scope
                  │  1─1 branch_scenes 1─* scene_hotspots ─? accommodation_types / units
                  │  1─* accommodation_types 1─* accommodation_units
                  │            │  1─* accommodation_rates
                  │            │  *─* amenities (accommodation_type_amenity)
                  │  1─* reservations 1─* reservation_nights
                  │            │  *─* accommodation_units (reservation_units)
                  │  1─* branch_menu_items *─1 products 1─* product_variants
                  │                               │  1─* modifier_groups 1─* modifier_options
                  │  1─* orders 1─* order_items 1─* order_item_modifiers
                  │  1─* reviews (1─1 reservation)
payments (morph: reservation | order) 1─* refunds
payment_events (webhook ledger)        audit_logs
```

## Geography & branches

| Table | Purpose / key constraints |
|---|---|
| `provinces` | The 34 provincial-level units effective 1 July 2025. `code char(2) UNIQUE` is the official stable identifier (Decision 19/2025/QĐ-TTg); `slug UNIQUE`; `type` (`ProvinceType`), `region` (`Region`). Seeded idempotently by code. Wards are stored as free text on branches because ward-level data changes frequently and is not used for logic. |
| `branches` | `slug UNIQUE`, `province_id → provinces RESTRICT`, `status` (`BranchStatus`), `type` (`BranchType`), coordinates `decimal(10,7)`, `timezone`, check-in/out times, policies, capability flags (`accepts_reservations`, `accepts_orders`, `offers_site_delivery`). Indexes `(status, province_id)`, `(status, is_featured)` serve discovery. |
| `branch_opening_hours` | One row per weekday, `UNIQUE(branch_id, day_of_week)`, `CASCADE`. |

An optional `branches.google_maps_url` stores an official Google Maps link and
takes precedence over coordinate-based directions. Latitude and longitude remain
the source for the map marker.
| `amenities` / `amenity_branch` | Master list with `scope` (`AmenityScope`); composite PK pivot, `CASCADE`. |
| `branch_images` | Gallery, ordered by `sort_order`, `CASCADE`. Files on the `public` disk. |
| `branch_user` | Membership of Branch Admin/Staff. `UNIQUE(branch_id, user_id)`, `assigned_by → users NULL ON DELETE`. Single-branch rule enforced by `BranchStaffService`. |
| `audit_logs` | Append-only (`created_at` only). `action`, nullable morph subject, actor, branch, JSON `properties` (descriptive only, never a source of truth). |

## Accommodation & reservations

Booking policy defaults and lock keys are stored in the singleton `booking_policies`
row with a shared revision. `branches.booking_policy_overrides` stores only local overrides.
New reservations snapshot the resolved rules, timezone, nightly prices and deposit
in `reservations.booking_policy_snapshot`. Existing snapshots remain null.
The opt-in `accommodation_rates.uses_policy_weekend` flag uses the branch's effective
weekend calendar. Existing rates retain their original weekday filters and priority.

| Table | Purpose / key constraints |
|---|---|
| `accommodation_types` | Sellable product per branch: `kind`, `max_guests`, `base_price` (per unit per night), `status`, public-disk cover and ordered gallery paths (`gallery_image_paths` JSON). `UNIQUE(branch_id, slug)`; `branch_id RESTRICT`. |
| `accommodation_units` | Physical units. `UNIQUE(accommodation_type_id, code)`. Only `status = active` units count as sellable inventory. `RESTRICT` delete (retire instead). |
| `accommodation_rates` | Seasonal/special-date prices: `[starts_on, ends_on]` inclusive, optional `weekdays` JSON filter (pricing configuration, not financial record), `priority` (highest wins). Index `(type, starts_on, ends_on)`. |
| `reservations` | One booking of `quantity` units of one type for `[check_in, check_out)`. Snapshot of guest details and totals. `code UNIQUE`, `UNIQUE(user_id, idempotency_key)`. Indexes `(branch_id, status, check_in)` for arrivals, `(accommodation_type_id, status)`, `(status, hold_expires_at)` for the hold expiry job. All FKs `RESTRICT`. |
| `reservation_nights` | One row per occupied night: `quantity` and `unit_price` snapshot. Doubles as the inventory ledger: occupancy(type, date) = Σ quantity of nights whose reservation is *occupying*. `UNIQUE(reservation_id, date)`, index `(accommodation_type_id, date)`. Rows are written once with the reservation and never edited (date changes = cancel + rebook), so they cannot drift from the parent. |
| `reservation_units` | Physical unit assignment (at check-in or by an admin). Overlap with other occupying reservations is checked by `RoomInventoryService::freeUnits()` under a type-row lock. |
| `qr_service_locations` | Branch-scoped QR positions, either tables grouped by area name or a unique reference to an existing accommodation unit. Random token, active flag and unique branch/code. `orders.qr_service_location_id` optionally records the source; `delivery_location` snapshots the name at checkout. |

**Occupying** = status `confirmed` or `checked_in`, or `pending_payment`
with `hold_expires_at > now()`. Expired holds stop occupying immediately,
whether or not the expiry command has run yet.

**Concurrency:** `ReservationService::book()` runs in a transaction and
takes `SELECT … FOR UPDATE` on the `accommodation_types` row before
re-computing availability and inserting. Concurrent bookings for the same
type are serialized; different types proceed in parallel.

## Menu & orders

| Table | Purpose / key constraints |
|---|---|
| `menu_categories` | Global categories. |
| `products` | `branch_id NULL` = shared catalog item (Super Admin); set = exclusive to that branch (`CASCADE` with the branch). `slug UNIQUE`. |
| `product_variants` | Size etc. with an absolute `price`; `sku UNIQUE`. |
| `modifier_groups` / `modifier_options` | Per-product option groups (`selection` single/multiple, `is_required`, `max_selections`) and options with `price_delta`. |
| `branch_menu_items` | What a branch sells and current availability. `UNIQUE(branch_id, product_id)`. A branch may list shared products and its own exclusives only (enforced in `MenuService` and re-checked in pricing). |
| `orders` | `code UNIQUE`, `UNIQUE(user_id, idempotency_key)`, `status` (`OrderStatus`), `type` (`OrderType`), totals snapshot. Index `(branch_id, status, created_at)` serves the live queue and daily reports. |
| `order_items` | Immutable snapshot: product name, variant name, SKU, unit price, quantity, line total, note. Product/variant FKs are informational (`NULL ON DELETE`). |
| `order_item_modifiers` | Snapshot of group/option names and price deltas. |

## Payments

| Table | Purpose / key constraints |
|---|---|
| `payments` | One row per payment *attempt* for a morph `payable` (`reservation` / `order`, enforced morph map). `reference UNIQUE` (shown to customers for transfers), `UNIQUE(gateway, provider_reference)`, `branch_id` for scoping/reporting. Payment status lives **only** here; reservations/orders never store a copy. |
| `payment_settings` | Admin-editable gateway settings, one row per gateway and optional branch (`UNIQUE(gateway, branch_id)`; `branch_id` null = default account, a branch row = that branch's own VietQR receiving account and transfer prefix): `enabled` and an **encrypted** `config` JSON (VietQR bank BIN, account number, holder, SePay API key). A row overrides the gateway's `.env` values; without one `.env` applies. Written only by `PaymentSettingsService` (Super Admins, audit-logged without the key). The creating migration imports existing `CAMPE_VIETQR_*` values once. |
| `payment_events` | Webhook ledger, `UNIQUE(gateway, event_id)` → each provider event is applied at most once. Raw payload kept for reconciliation. SePay rows store normalized incoming VND and reconciliation result. |
| `refunds` | Refund records against a payment (`RESTRICT`). Refunded amount is always `Σ succeeded refunds` — no denormalized counter. |

## Stay folio, invoices & notifications

| Table / column | Purpose |
|---|---|
| `inventory_templates`, `inventory_template_items` | Checklist per accommodation type (`accommodation_unit_id` = unit-specific override). `terms` = approved wording shown in the document. |
| `room_handovers` | One per reservation and `type` (`check_in`/`check_out`, `UNIQUE`). `status` (`HandoverStatus`), `version`, `document_hash` (SHA-256 of the frozen content), `check_in_handover_id` (check-out compares with the signed check-in snapshot), signing token hash/version/expiry, private `pdf_path` + `pdf_hash`. |
| `room_handover_items` | Snapshot rows (name, unit, expected/actual quantity, `ItemCondition`, notes, private photo paths, `source_item_id` for check-out). Immutable once the handover leaves Draft. |
| `room_handover_signatures` | `UNIQUE(room_handover_id, signer_role)`; signer, `SignatureMethod`, accepted `document_hash`/`version`, PNG sha256, IP, user agent, `signed_at` (UTC). Never updated. |
| `room_inspection_incidents` | Missing/damaged/quantity findings or post-check-out reports; `IncidentStatus`; optional `stay_charge_id` once a manager approves a charge. |
| `homepage_settings` | One row, written only by `HomepageSettingsService`: `mode` (`HomepageMode` auto/single/multi), `featured_branch_id → branches` **nullOnDelete**, hero texts/image, CTA, `featured_amenity_ids` / `featured_accommodation_type_ids` / `sections` (json), SEO title/description/image, `updated_by`. |
| `destination_settings` | One row seeded in the migration and updated through `DestinationSettingsService`. Stores `mode` (`DestinationMode` auto/single/multi/empty), optional `featured_branch_id` and `updated_by` with **nullOnDelete** foreign keys. |
| `orders.channel`, `orders.created_by`, `orders.guest_checkout_hash` | Website and QR use `online`, counter uses `pos`. POS retries use `UNIQUE(created_by, idempotency_key)`. Guest QR retries use a unique HMAC of the session secret, location token and checkout key. Guest QR and walk-in POS may have null `user_id`. Index `(branch_id, channel, created_at)`. |
| `payments.proof_path` | Private-disk photo/screenshot of money received at the desk (transfers require it). |
| `payments.tendered_amount` | Cash handed over at the POS; change = `tendered_amount − amount`. Null for every other payment. |
| `orders.reservation_id` | The stay an order belongs to. With `payment_method = charge_to_stay` the order has no payment of its own and is settled through the stay folio. |
| `reservations.checkin_requested_at`, `checkin_details` (json), `checkout_requested_at`, `checked_in_by`, `checked_out_by` | Online check-in/check-out requests and the staff who completed them. |
| `payments.purpose` | `initial` (at booking/order), `balance` (remaining or partial amount), `desk` (recorded by staff). |
| `stay_charges` | Extra services, surcharges (`kind = charge`) and discounts (`discount`) on a stay; voided rows kept (`voided_at`, `voided_by`, `void_reason`). |
| `invoices` | Immutable invoice snapshots (`code` HD-YYMM-#####, `type` booking/checkout/order, morph `invoiceable`, lines json, totals, paid, balance, `issued_by`). A new version is issued only when amounts change. |
| `email_templates` | Editable templates keyed by event (`key` unique), group, subject, HTML, text, enabled. |
| `email_logs` | Each delivery: template, `dedupe_key` (unique → never sent twice), recipient, subject morph, branch, status, attempts, error, sent_at. Password-reset links are never stored. |
| `telegram_channels` | Bot token (**encrypted**), chat ID, branch (null = all), subscribed events, enabled, last connection check. |
| `telegram_messages` | Each Telegram delivery: channel, event, `dedupe_key` (unique), text, status, attempts, token-free error. |

The folio (what a stay owes) is computed by `FolioService`, never stored.

## Experience & reviews

| Table | Purpose / key constraints |
|---|---|
| `branch_scenes` | One per branch (`UNIQUE branch_id`). `is_demonstration` (true until a surveyed model exists; displayed to visitors), `environment` preset, optional `model_path` (GLB), default camera. |
| `scene_hotspots` | Positioned points of interest (`kind`), optionally linked to an accommodation type/unit (`NULL ON DELETE`). |
| `reviews` | One per reservation (`UNIQUE reservation_id`) so every review is from a verified, checked-out stay; published only after moderation. |

## Content

| Table | Purpose / key constraints |
|---|---|
| `hero_banners` | Homepage carousel slides managed by Super Admins: image (public disk), alt text, title/subtitle/eyebrow, optional CTA (only `/path` or `https://` links, enforced by `HeroBannerService`), `is_active` plus optional `starts_at`/`ends_at` window, `sort_order`. Up to 6 live banners rotate; with none, an illustrated slide is shown. |
| `article_categories` | News categories: name, `slug UNIQUE`, description, `sort_order`. |
| `articles` | News/guide articles: `slug UNIQUE`, optional category and branch, `blocks` JSON (sanitized `{type, data}` list), `tags` + `tag_slugs` JSON, `status` (`ArticleStatus`), `published_at` (scheduled goes live when it passes), SEO fields (`meta_title`, `meta_description`, `og_image_path`, `canonical_url`, `noindex`), `reading_minutes`, `author_id`. Written only by `ArticleService`. See `ARTICLES.md`. |

## Promotions

| Table | Purpose / key constraints |
|---|---|
| `promotions` | Automatic promotions (`code` null) and discount codes (`code UNIQUE`). `branch_id` null = global. `discount_type` percent/fixed, `discount_value`, `max_discount`, `min_subtotal` (all `decimal(12,2)`), `channels` + item target id lists (JSON), `starts_at`/`ends_at`, `usage_limit`, `per_customer_limit`, `used_count` (only `PromotionService`, under row lock), `is_stackable`, `priority`, `is_active`. See `PROMOTIONS.md`. |
| `promotion_redemptions` | One row per promotion used on a sale (morph `redeemable`: `reservation` / `order`), `UNIQUE(promotion_id, redeemable_type, redeemable_id)`, `customer_key` (user or hashed phone), channel, code, subtotal, `amount`, `status` applied/released, `released_at`. |

## Workforce

Lịch ca, chấm công, duyệt thay đổi và xác minh QR được mô tả trong [thiết kế dữ liệu Workforce](workforce/DATABASE_DESIGN.md).

## Staff performance

- `staff_incentive_policies` (PK `branch_id`): KPI weights (json, total 100), service/sales targets, commission on/off, rate `decimal(5,2)`, attribution days.
- `referral_links`: staff member × branch × channel, unique `code`, `clicks`, `archived_at`.
- `commissions`: one per reservation (unique `reservation_id`), staff `user_id`, `source`, `channel`, `status` (`CommissionStatus`), `base_amount`/`amount` `decimal(12,2)`, `rate`, decision and payout columns.
- `kpi_scorecards`: unique (`branch_id`, `user_id`, `period` YYYY-MM), manager rating/note, `status` (`KpiScorecardStatus`); finalized rows hold the frozen `metrics` json, `score`, `grade`.

See `docs/STAFF_PERFORMANCE.md`.

## Framework tables
`users` (+ `phone`, `role`, `is_active`), `password_reset_tokens`,
`sessions`, `cache`, `jobs`, `failed_jobs`, `job_batches` from the Laravel
skeleton.

`social_accounts` — a customer's Google link: `user_id → users CASCADE`,
`provider`, `provider_user_id` (Google `sub`), last seen `email`,
`last_login_at`; `UNIQUE(provider, provider_user_id)`, `UNIQUE(user_id,
provider)`. No OAuth tokens stored. See `docs/SOCIAL_LOGIN.md`.

## Intentionally not modeled (yet)
- **Coupons/promotions** — `discount_total` columns exist and are always 0;
  a promotions module would compute them inside the pricing services.
- **Customer profile table** — `users` carries name/email/phone; separate
  profiles are not justified yet.
- **Settings table** — deployment settings are in `config/campe.php`;
  editable business data already lives in domain tables.
- **Per-staff permission overrides** — role-based matrix only (see
  SECURITY_AND_PERMISSIONS.md).
