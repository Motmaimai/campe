# AGENTS.md — Implementation guidelines for coding agents

These conventions apply to every change in this repository. Architecture
rules are summarized in `CLAUDE.md`; rationale is in `docs/`.

## Context Mode & token-efficient agent workflow (permanent)

These rules apply to **every coding task**, not just tasks that mention Context
Mode. They supplement, and never override, the architecture, security, and test
requirements in this file and `CLAUDE.md`.

### Tool availability and fallback
- At task start, check whether the Context Mode MCP tools are actually exposed
  in the current Claude Code session. Use them for targeted search, extraction,
  and output reduction when available; do not invent tool names or claim the MCP
  is active without verification.
- If Context Mode is unavailable, continue with targeted local tools (`rg`,
  scoped file reads, Git diffs). Do not block the task or repeatedly attempt
  installation. Ask before installing or changing global tooling.

### Discover narrowly, then expand only when justified
- Read `CLAUDE.md` and the relevant sections of `AGENTS.md` first. Consult
  `docs/ARCHITECTURE.md`, `docs/SECURITY_AND_PERMISSIONS.md`, and other docs
  when the change touches their subject; use headings/search to locate the
  relevant sections rather than dumping long documents repeatedly.
- Start with filenames and symbols (`rg --files`, `rg -n` with directory and
  glob filters); inspect only the matching classes, functions, tests and
  immediate dependencies. Widen scope only when evidence requires it.
- Search existing Services, Enums, Models, components and tests before adding
  parallel implementations. Prefer diffs and focused line ranges over full
  file dumps; avoid broad recursive scans of vendor, node_modules, build
  output, caches, generated assets and unrelated modules.
- Keep a short working summary of discovered paths, decisions, assumptions,
  and open questions. Reuse it instead of rereading unchanged files. Recheck
  files when they may have changed or when exact source details matter.

### Keep tool output compact and useful
- For search, logs, database queries and tests, request bounded output and
  filter by relevant filenames, error patterns or test names. Preserve enough
  surrounding context to diagnose failures; never truncate away the actual
  error or hide failing test results.
- Run targeted tests during implementation; run the broader required checks
  before completion when feasible. Report commands executed, actual results,
  and anything not run. Never claim tests passed without running them.
- Avoid pasting huge generated files, lockfiles, stack traces or repeated
  command output into the conversation. Summarize findings and include exact
  paths and line numbers for actionable evidence.

### Task execution and reporting
1. **Discover:** Identify the task boundary, affected files, relevant docs,
   and existing implementation with minimal reads.
2. **Analyze:** Trace dependencies and assess security, branch isolation,
   state transitions, database impact and regression risks.
3. **Implement:** Make focused changes consistent with the project's Service
   architecture; avoid unrelated refactors and unnecessary rewrites.
4. **Verify:** Run appropriate tests, formatting and builds; inspect the final
   diff for unintended changes.
5. **Report:** Briefly state what changed, which files changed, test outcomes,
   and remaining risks or follow-ups.

**Priority:** Correctness, security, maintainability, and explicit project
requirements take precedence over token savings. Do not skip necessary
investigation, authorization, concurrency checks, migrations review or tests
solely to reduce context usage.

## Before editing
- Inspect existing code first: search `app/Services`, `app/Enums`, and
  `app/Models` for an existing concept before creating a new one.
- Check `docs/DATABASE_DESIGN.md` before adding a table or column.
- Never make destructive schema changes (dropping columns/tables, changing
  types with data loss) without documenting the impact and getting approval.
  Always add a new migration; never edit a migration that has shipped.

## PHP conventions
- `declare(strict_types=1);` at the top of every file in `app/`, `database/`,
  `tests/`.
- Final classes for Services, DTOs and Policies unless extension is intended.
- Constructor property promotion and readonly properties for DTOs
  (`app/Data`).
- Models: `#[Fillable]` / `#[Hidden]` attributes, `casts()` method, enum
  casts for every status column, typed relationship return types.
- Business errors extend `App\Exceptions\Domain\DomainException`; their
  messages are safe to show to end users.
- Run `vendor/bin/pint` before committing.

### Services
- Live in `app/Services/{Domain}/`. One responsibility per class
  (`ReservationService` creates/transitions reservations;
  `BranchAvailabilityService` only answers availability questions).
- Public methods receive models/DTOs/scalars, never `Request`.
- Methods that write more than one row wrap work in `DB::transaction()`.
- A Service method that acts on behalf of a staff user receives the acting
  `User` and authorizes branch scope itself (defence in depth).

### Livewire
- Components in `app/Livewire/{Area}/`; views in `resources/views/livewire/`.
- Lock server-controlled properties with `#[Locked]` (ids, branch).
- Validate with `#[Validate]` or `$this->validate()`; authorize with
  `$this->authorize()` before calling a Service.
- Catch `DomainException` and surface `$e->getMessage()` as a form error.

### Filament
- One shared resource per aggregate; roles differ by policy and query
  scope, not by duplicated resources.
- Override `getEloquentQuery()` with `->forUserScope(auth()->user())`.
- Status changes are Filament `Action`s that call Services — never
  `->toggleable()` edits of status columns or editable `status` selects.
- Branch selects use `BranchScope::options($user)` and are hidden/disabled
  for single-branch users; Services re-check the value.

### Language
- The public site **and the admin** are Vietnamese (`CAMPE_PUBLIC_LOCALE=vi`,
  `CAMPE_ADMIN_LOCALE=vi`). Enum `getLabel()` returns Vietnamese; public copy is
  `__('Vietnamese text')`; Filament labels are written in Vietnamese (auto
  labels go through `translateLabel()` + `lang/vi.json`). Resources use
  `SentenceCaseLabels` and set `$modelLabel`/`$pluralModelLabel`/`$navigationLabel`.
  See `docs/VIETNAMESE_LOCALIZATION.md`.
- Typography is Be Vietnam Pro. Keep heading line-height ≥ 1.2 so stacked
  diacritics (Ữ, Ặ, Ỗ) never clip, and avoid wide letter-spacing on
  uppercase Vietnamese.

### Blade / frontend
- Never use native `<input type="date">` on the public site (it renders in the
  browser's locale, e.g. mm/dd/yyyy): use `<x-ui.date-range>`. Never derive
  dates with `toISOString()` in JS — it shifts by the UTC offset.
- Grid items default to `min-width: auto`; add `min-w-0` to columns holding
  flexible content, or one wide row widens the whole page on mobile.
- Never use a native `<select>` on the public site: use `<x-ui.select>`
  (accessible combobox; `name` for forms, `wire:model` for Livewire) and
  `<x-ui.guest-picker>`.
- Use the components in `resources/views/components` (`x-button`,
  `x-badge`, `x-input`, `x-empty-state`, …) and tokens defined in
  `resources/css/app.css`. Do not hard-code hex colors in templates.
- Format dates for customers with `vn_date()` ("Thứ Năm, 12/11/2026"), not
  English `format('D d M')`. Checkout/confirmation pages use
  `<x-checkout.header>` (steps + breadcrumbs); pending payments render through
  `<livewire:payment.payment-panel>`, which polls only when the gateway
  confirms automatically.
- No queries in views. Eager-load in the entry point.
- Every interactive view needs loading (`wire:loading`), empty, error and
  success states.
- Heavy JS (Three.js, MapLibre) is loaded with dynamic `import()` only on
  pages that use it.
- Accessibility: semantic landmarks, labelled inputs, visible focus rings
  (`focus-visible:ring`), `alt` text, honour `prefers-reduced-motion`.

## Known pitfalls (learned the hard way in this codebase)
- **Filament injects closure parameters by name.** Use `$query`, `$record`,
  `$state`, `$get`, `$data` exactly. `fn (Builder $q)` silently receives a
  fresh, model-less builder from the container and fails at render time.
- **Blade ignores directives glued to a word character**: `units@endif` is
  left as text. Put a space or `{{ }}` before the directive.
- **Cache stores refuse to unserialize objects** (`cache.serializable_classes`
  is `false`). Cache arrays of attributes and hydrate models after reading
  (see `ProvinceService`).
- **The admin panel has its own Vite theme** (`resources/css/filament/admin/theme.css`,
  registered with `->viteTheme()`). It compiles Tailwind classes found in
  `app/Filament` and `resources/views/filament`, but not the public site's
  `forest-*`/`ivory-*` tokens: use Filament components, `primary-*`/`gray-*`
  utilities or the `.campe-*` classes in `resources/css/filament/admin/views.css`.
  Brand look (colours, sidebar, login, dashboard hero) lives in `brand.css`;
  palettes are in `App\Filament\Support\CampePalette`. Run `npm run build`
  (or `npm run dev`) after changing them. See `docs/ADMIN_UI.md`.
- **MapLibre's worker must be bundled explicitly** (`?worker&url` +
  `setWorkerUrl`, see `resources/js/map/branch-map.js`).
- **Map labels are Vietnamese.** Every vector style goes through
  `vietnameseStyle()` (`resources/js/map/vietnamese.js`): `name:vi` first, and
  Hoàng Sa / Trường Sa always labelled as Vietnamese archipelagos. Don't add a
  map that skips it, and don't switch to a raster style (labels baked in).
  See `docs/MAPS.md`.
- **MySQL/MariaDB identifiers max out at 64 characters.** Laravel's generated
  index/foreign-key names (`table_col1_col2_index`) can exceed that; SQLite
  doesn't care, so tests won't warn you. Name long composite indexes
  explicitly. CI's MySQL job runs every migration.
- **REPEATABLE READ snapshots**: under MySQL's default isolation a plain read
  sees the snapshot taken at the transaction's *first* read, even after you
  acquire a lock. Inventory checks inside a lock must use locking reads
  (`RoomInventoryService` `locking: true`) and the lock should be the first
  statement. `ConcurrentBookingTest` races real processes on MySQL to prove it.
- **Payment settings live in the database.** `payment_settings` rows (edited
  in *Admin → Payment settings*) override `config('campe.payments.*')`. Read
  gateway config and availability only through `PaymentGatewayManager`
  (`isAvailable`, `confirmsAutomatically`, `holdMinutes`), never straight from
  `config()`. In tests the migration imports the phpunit VietQR env into a row,
  so change settings via `PaymentSettingsService` and then
  `$this->app->forgetScopedInstances()`.
- **Customer and staff notifications go through `ActivityOccurred`.** Dispatch
  it from the Service (it fires after commit); email (`EmailService`) and
  Telegram (`TelegramService`) listeners queue deliveries with a unique dedupe
  key. Never call `Mail::` / Telegram directly from Services or Livewire.
- **Branch staff never use Filament.** Operational screens go in the Staff Portal (`/staff`,
  `routes/staff.php`, layouts `staff` / `staff-pos` / `display`) and resolve the branch with
  `StaffBranch::current()`. Handovers change only through `HandoverService` (frozen, hashed,
  immutable once sent for signature); never write handover rows directly.
- **The homepage layout is decided only by `HomepageService::resolve()`** (Auto/Single/Multi over
  public branches). Never hardcode a branch id; the single-branch homepage reuses `StaySearch`
  for booking — do not add a second availability/pricing path.
- **Counter (POS) sales go through `PosOrderService`**, which reuses `OrderPricingService`,
  `OrderService::createCounterOrder` and `PaymentService`; never write POS orders or payments
  directly. Screen amounts are whole đồng; `Money` keeps 2 decimals (`Money::of(45000)`), so
  never compare a screen amount with `->minor`.
- **Money owed on a stay comes from `FolioService`** (room + orders charged to
  the stay + surcharges − discounts − captured payments). Never sum payments
  ad hoc in views.
- **Staff KPI comes only from `KpiService`** (database facts + the manager rating; finalized
  months are frozen) and **referral commissions change only through `ReferralService`**
  (one per booking, never the staff member's own booking, approved only after check-out,
  never by the earner). See `docs/STAFF_PERFORMANCE.md`.
- **Ingredient stock changes only through `FoodInventory`** (recipes, receipts, waste,
  stocktakes, the branch `StockControlMode`, and order holds/issues via `reserve()` /
  `transition()` inside `OrderService`'s transactions). Cancelling an order that already issued
  stock must say whether the drink was made (`$prepared`: waste vs. back to stock). Screens read
  through `InventoryOverview`, `UsageReconciliation`, `InventoryHistory`. See
  `docs/inventory/12-AUTO-DEDUCTION.md`.
- **Promotions and discount codes go only through `PromotionService`** (`quote()` to preview,
  `apply()` + `record()` inside the sale's transaction, `release()` on cancel/expiry/reject).
  Never compute a promotion discount in a Livewire component, view or JS, and never take a
  discount amount from the browser; the POS sends the figure it showed only so the server can
  refuse a stale one. Promotion admin writes go through `PromotionManager`. Lock order in a
  booking: accommodation type → promotions → availability read. See `docs/PROMOTIONS.md`.
- **Articles are written only through `ArticleService`** and rendered only through
  `ArticleRenderer` (blocks sanitized on save and render; rich text is the one `{!! !!}`
  output). New block types need a Builder block, a `sanitizeBlocks` case and a view in
  `resources/views/public/articles/blocks/`. See `docs/ARTICLES.md`.
- **Google sign-in is customers only, through `SocialLoginService`** (link by Google `sub`,
  or by email only when Google says it is verified; staff/admin always refused and audited).
  The controller only drives Socialite and maps errors to Vietnamese messages; secrets stay in
  `.env`. See `docs/SOCIAL_LOGIN.md`.
- **Sticky bottom bars** use `bottom-(--bottom-nav-h)` so they sit above the
  mobile bottom navigation, and must not cover the form the user has to fill.
- **Business dates**: compare `Branch::today()` (timezone-free date) with
  `DateOnly` columns; never compare a timezone-shifted midnight.

## Tests
- PHPUnit feature tests under `tests/Feature/{Domain}`; unit tests for pure
  logic under `tests/Unit`.
- Use factories; never production data. Factory states for roles
  (`User::factory()->superAdmin()`, `->branchAdmin($branch)`, `->staff($branch)`).
- Required for any change: happy path, invalid input, authorization (incl.
  cross-branch), and state-transition rejection where relevant.
- Run `php artisan test` and report the real result.

## Commits
- Small, focused commits with descriptive messages. Do not commit `.env`,
  credentials or build output (`public/build`).
