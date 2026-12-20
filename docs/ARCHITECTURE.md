# Campe — Technical Architecture

## Stack (verified at initialization, October 2026)

| Layer | Choice | Version | Notes |
|---|---|---|---|
| Runtime | PHP | 8.3+ | `declare(strict_types=1)` in all app code. |
| Framework | Laravel | 13.x | Attribute-style model config (`#[Fillable]`). |
| Database | MySQL 8 / MariaDB 10.11+ | — | SQLite in-memory for the test suite only. |
| Admin | Filament | 5.x | Requires Livewire 4. One panel at `/admin`. |
| Interactivity | Livewire + Alpine.js | 4.x | Alpine ships with Livewire; not installed separately. |
| CSS | Tailwind CSS | 4.x | CSS-first tokens in `resources/css/app.css`. |
| Build | Vite | 8.x | Code-split entry points; 3D and map code is lazy-loaded. |
| 3D | Three.js | 0.186 | Vanilla Three.js, no React. |
| Maps | MapLibre GL JS | 6.x | BSD-3 licence, no vendor token required. |
| Tests | PHPUnit | 12.x | Pest 5 needs PHP 8.4, so PHPUnit is used. |

### Why Three.js + MapLibre (and not Mapbox / React Three Fiber)
- **Separation of concerns.** Geography (where is the branch, how to get
  there) is a map problem; the destination explorer (tents, cabins, paths,
  hotspots) is a custom scene problem. No map provider has surveyed 3D
  models of Campe campsites, so the explorer is a Three.js scene driven by
  per-branch configuration stored in the database.
- **MapLibre over Mapbox GL JS.** Mapbox GL JS v2+ is proprietary and needs
  a token billed per map load. MapLibre is open source and works with any
  vector/raster style. The tile source is configuration
  (`CAMPE_MAP_STYLE_URL`, `CAMPE_MAP_TILE_URL`). The default is the
  OpenFreeMap "liberty" vector style (free, keyless, OpenMapTiles schema),
  whose labels are rewritten to Vietnamese and which names the Hoàng Sa and
  Trường Sa archipelagos as Vietnamese — see `docs/MAPS.md`. The raster
  fallback (OpenStreetMap tiles, development only) cannot be relabelled.
- **No React.** The rest of the UI is server-rendered Blade/Livewire; adding
  a React runtime just for the scene would duplicate the frontend
  architecture. The scene is a self-contained ES module mounted by Alpine.

## Layering and dependency rule

```
HTTP Controller ─┐
Livewire component ├──► Services (app/Services/**) ──► Models / Query builders ──► DB
Filament resource / page / action ─┘          │
Console command / Job ─┘                      └──► Domain exceptions, DTOs, Events
                                   Views (Blade) ◄── data passed from the entry point
```

1. **Entry points** (controllers, Livewire, Filament, commands, jobs)
   validate input, authorize, call **one or more Services**, and render.
   They contain no pricing, availability, state-transition or multi-table
   write logic.
2. **Services** own business rules and transactions. Services may call
   other Services. Services never read the HTTP request or session directly,
   except `CartService` whose job is session storage.
3. **Models** hold relationships, casts, query scopes and tiny derived
   accessors. No workflows in models.
4. **Views** receive prepared data. No queries in Blade (relationships must
   be eager-loaded by the caller).
5. **Enums** (`app/Enums/{Domain}`) are the only place status strings are
   spelled. State-transition tables live on the enum (`canTransitionTo`),
   enforcement lives in the Service.

## Directory map

```
app/
  Enums/{Accommodation,Branch,Experience,Menu,Order,Payment,Reservation,Review,User}/
  Exceptions/Domain/          DomainException + specific subclasses
  Data/                       Readonly DTOs passed between layers
  Models/
  Policies/                   One policy per aggregate root
  Services/
    Audit/  Branch/  Content/  Experience/  Menu/  Order/  Payment/  Payment/Gateways/
    Promotion/  Reporting/  Reservation/  Review/  Staff/
  Http/Controllers/           Thin controllers (public pages, auth, webhooks)
  Http/Requests/              Form requests
  Livewire/                   Interactive public components
  Filament/                   Resources, pages, widgets (reuse Services)
  Console/Commands/           Scheduled maintenance (expire holds, …)
resources/
  css/app.css                 Design tokens + component classes
  js/app.js                   Base bundle (Livewire/Alpine loaded by Livewire)
  js/experience/              Three.js scene (lazy chunk)
  js/map/                     MapLibre wrapper (lazy chunk)
  views/components/           Blade design-system components
```

## Key cross-cutting decisions

| Concern | Decision |
|---|---|
| Money | `decimal(12,2)` columns, cast to string, arithmetic via `App\Support\Money` (integer minor units). Currency `VND`. |
| Time | Stored in UTC (`APP_TIMEZONE=UTC`). Each branch has `timezone` (default `Asia/Ho_Chi_Minh`); business dates (check-in, "today's orders") are computed in the branch timezone. Reservation dates are `DATE` columns (no time). |
| Date intervals | Stays are half-open `[check_in, check_out)`; nights = `check_out − check_in`. |
| Inventory | Per accommodation type: sellable units = units with status `active`. Occupancy = Σ `reservation_nights.quantity` for active reservations. Booking locks the `accommodation_types` row (`SELECT … FOR UPDATE`) as its first statement to serialize concurrent bookings of the same type, and re-reads inventory with locking reads (`LOCK IN SHARE MODE`) so REPEATABLE READ snapshots can't hide bookings committed while it waited. Verified by `ConcurrentBookingTest` (parallel processes, MySQL/MariaDB only). |
| Idempotency | Reservations and orders carry a client-generated `idempotency_key` unique per user; webhooks are de-duplicated by `(provider, event_id)`. |
| Authorization | Laravel Policies + a central permission matrix (`UserRole::permissions()`); branch scope via `User::accessibleBranchIds()` applied in Services and Filament queries. |
| Payments | `PaymentGateway` contract; gateways registered in `config/campe.php`. A `sandbox` gateway exists for development only and refuses to run in production. |
| Audit | `AuditLogger` writes `audit_logs` rows for financial, permission and branch-configuration changes. |
| Caching | Only anonymous, public, branch-agnostic reads (province list with counts) are cached, with explicit invalidation by `BranchService`. Nothing user-specific is cached. |
| Payments (cont.) | Gateway settings live in `payment_settings` (encrypted; default + per-branch VietQR accounts), merged over `config/campe.php` by `PaymentGatewayManager`. Every amount collected is its own `payments` row (`purpose` initial / balance / desk) with a dynamic VietQR. |
| Stay folio | `FolioService` derives what a stay owes (room + orders charged to the stay + `stay_charges` − discounts − captured payments). Check-out requires a settled folio. Invoices (`invoices`) are immutable snapshots re-issued when figures change; PDFs via dompdf. |
| Staff portal | `/staff` (routes/staff.php, middleware `staff`): Livewire screens over `StaffOperationsService` (read models), `ReservationService`, `HandoverService`, `IncidentService`; the existing POS (`PosTerminal`/`PosOrders`) lives at `/staff/pos`, `/staff/orders`. Filament `/admin` is management only. See `docs/STAFF_PORTAL.md`. |
| Staff KPI & commissions | `KpiService` scores a staff member's month from database facts (attendance, stays handled, POS sales, referrals, reviews) + the manager rating and freezes it when finalized; `ReferralService` owns referral links and one commission per booking (auto-rejected on cancel/expiry/no-show via `SyncReferralCommission`). Staff see `/staff/performance`; managers use Filament `StaffKpi` and `CommissionResource`. See `docs/STAFF_PERFORMANCE.md`. |
| Homepage | `HomeController` → `HomepageService::resolve()` (mode resolver over `HomepageSettingsService` config + cached public branch ids) → `public.home-single` / `public.home` / `public.home-empty`. The single-branch homepage embeds the same `StaySearch` booking engine as `/branches/{slug}/rooms`. See `docs/HOMEPAGE.md`. |
| Booking rules | `BookingPolicyService` resolves branch overrides and global locks and owns both validation and versioned audit writes. Availability and booking validate the effective rules, and `ReservationService` snapshots the rules, nightly quote and server-computed deposit. Staff uses the snapshot for scheduled check-in and check-out. |
| Destinations | `DestinationController` → `DestinationService::resolve()` using independent `DestinationSettingsService` config. The index supports Auto, Single, Multi and Empty. Single uses `StaySearch`. Province routes retain the province explorer. |
| Ingredient stock | `FoodInventory` owns recipes (BOM per size, add/replace toppings), receipts, waste, stocktakes and the branch `StockControlMode` (off / track — deduct but allow negative / enforce — block sale). `OrderService` calls `reserve()` at order creation and `transition()` on every status change in the same transaction: holds on create, issue at Preparing (or later), release or waste/return on cancel. Reads via `InventoryOverview`, `UsageReconciliation` (shrinkage from stocktakes), `InventoryHistory`. See `docs/inventory/12-AUTO-DEDUCTION.md`. |
| Counter sales (POS) | `PosOrderService` orchestrates existing services (pricing, `OrderService`, `PaymentService`, `RefundService`); the cart lives in the browser and the server reprices at checkout. Menu cached per branch via `PosMenuService` with model-event invalidation. See `docs/POS.md`. |
| Promotions | `PromotionService` is the single discount engine for stays, online orders and POS: automatic promotions and typed codes (% with cap or fixed), branch/global scope, channel and item targets, min subtotal, window, total and per-customer limits, stacking. `apply()` locks the promotion rows by primary key inside the sale's transaction and `record()` writes `promotion_redemptions` + `used_count`; cancellation releases the use. Admin via `PromotionManager` / Filament `PromotionResource`. See `docs/PROMOTIONS.md`. |
| Google sign-in | Customers only: `SocialLoginController` drives Socialite (`state` check, cancel/error messages) and hands a `SocialIdentity` to `SocialLoginService`, which signs in by link, links by verified email or creates a customer, refuses staff/admin, and audits. See `docs/SOCIAL_LOGIN.md`. |
| Articles | `/tin-tuc` news & guides: Filament `Builder` blocks saved through `ArticleService`, rendered by `ArticleRenderer` (TOC, reading time, JSON-LD Article/FAQ, sitemap). Draft/scheduled/published/archived; scheduled goes live when `published_at` passes. See `docs/ARTICLES.md`. |
| Notifications | Services dispatch `ActivityOccurred` (after commit). Listeners create `email_logs` / `telegram_messages` rows with unique dedupe keys and queue `SendTemplatedEmail` / `SendTelegramMessage` (retry with back-off; admin retry). Email content comes from editable `email_templates` (data-only rendering). |
| Queues | Email and Telegram deliveries are queued. Default connection `database`; run a worker in production. |
| Scheduler | `reservations:expire-holds` and `orders:expire-unpaid` run every minute; `campe:stay-reminders` hourly 7:00–20:00. Availability queries also ignore expired holds, so correctness does not depend on the scheduler. |
| Language | Public site and admin are Vietnamese (see `VIETNAMESE_LOCALIZATION.md`). |

## Frontend architecture
- Blade layouts: `layouts/app` (public), with component library under
  `resources/views/components` (`x-button`, `x-badge`, `x-section`, …).
- Livewire components only where interaction is needed: destination filter,
  availability search, booking checkout, menu + cart, order tracking.
- Three.js scene (`resources/js/experience/scene.js`) is imported with
  dynamic `import()` only on the experience page. Assets (GLB) are optional;
  when absent the scene is procedurally composed from hotspot data and the
  UI states **Demonstration scene**.
- `prefers-reduced-motion` disables camera auto-rotation and transitions.

## Environments
- `local`: SQLite or MySQL, demo seeders, sandbox payments, demo ribbon.
- `testing`: SQLite in-memory, array cache/session, sync queue.
- `production`: MySQL, Redis recommended for cache/session/queue,
  `APP_DEBUG=false`, sandbox gateway disabled by guard, real tile provider.
