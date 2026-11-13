# Development Roadmap

Status as of the end of the initial build. ✅ done and tested, 🟡 done with
known limits, ⬜ not started.

## Milestone 1: Foundation ✅
- Laravel 13 + Livewire 4 + Filament 5 + Tailwind 4 + Vite 8 initialized;
  compatibility verified (Pest 5 needs PHP 8.4, so PHPUnit 12 is used).
- Project docs, `CLAUDE.md`, `AGENTS.md`, CI workflow (Pint + tests + build).
- Design system: tokens, typography (self-hosted Fraunces + Inter),
  components, focus states, reduced motion, illustrated brand artwork.
- Session auth for customers (throttled login, registration, password reset);
  Filament login for the admin; one `users` table and guard.

**Acceptance:** `php artisan test` green; `npm run build` green.

## Milestone 2: Domain & database ✅
- Schema for geography, branches, memberships, audit, accommodation,
  reservations (+ nightly ledger), menu, orders, payments, scenes, reviews.
- Enums with transition tables; Services for every workflow; factories;
  idempotent master-data seeders; production-guarded demo seeder.

**Acceptance:** documented in `DATABASE_DESIGN.md`; seeders idempotent.

## Milestone 3: Multi-branch administration ✅
- Policies + permission matrix; branch scoping in every resource query.
- Resources for all aggregates; role-aware dashboard; Reports page.
- Tests: role access, URL tampering → 404, forged Livewire actions,
  privilege-escalation guards, page-render smoke tests for all roles.

## Milestone 4: Public brand website ✅
- Homepage, province discovery (URL-synced filters, map), branch pages with
  schema.org `Campground` data, policies, sitemap, robots.
- 🟡 English UI only. Vietnamese localization is not implemented yet (see
  next steps).

## Milestone 5: 3D destination experience 🟡
- Three.js explorer generated from hotspot configuration, or a custom GLB;
  hotspot list/markers, info panels with booking links, camera controls,
  touch support, reduced-motion handling, render pausing when hidden, 2D
  map/photo fallback when WebGL is unavailable. Demonstration scenes are
  labelled as such.
- Verified in headless Chromium (SwiftShader) on desktop and mobile
  viewports; not yet profiled on real low-end phones.
- No surveyed models of real branches exist yet. Upload GLBs in
  **3D experiences** and untick "Demonstration scene" once a model is faithful.

## Milestone 6: Accommodation & reservations ✅
- Half-open date intervals, per-night pricing (seasonal/special-date/weekday
  rates), type-level inventory with row locking, unit assignment with overlap
  checks, holds with expiry, cancellation, check-in/out, no-show.
- ✅ Concurrency: row lock first, then locking inventory reads. Proven by
  `ConcurrentBookingTest`, which races 8 PHP processes for the last unit on
  MySQL/MariaDB (CI MySQL job). The first real-database run exposed an
  overbooking bug under REPEATABLE READ (all requests succeeded); now fixed.

## Milestone 7: Beverage ordering ✅
- Shared catalog + branch-exclusive products, variants, modifier rules,
  session cart (ids only), server-side pricing, immutable item snapshots,
  idempotent placement, live queue for staff, customer tracking.

## Milestone 8: Payments & notifications 🟡
- ✅ **VietQR** (NAPAS EMVCo payload generated locally, verified against
  reference vectors) with automatic confirmation through a **SePay**
  bank-statement webhook (API-key auth, reference matching, exact amount);
  manual reconciliation when no webhook is configured.
- Gateway contract; offline, bank-transfer and **sandbox (development only)**
  adapters; HMAC-signed webhooks with timestamp tolerance; event ledger
  de-duplication; amount verification; late-payment handling; retries;
  refunds (recorded); queued after-commit emails.
- ⬜ **No production card/wallet gateway adapter** (VNPay, MoMo, OnePay,
  ZaloPay…). One must be implemented against the provider's documented
  signature scheme before enabling online payments in production.
- 🟡 Refunds are recorded; provider refund API calls belong in the future
  provider adapter.

## Milestone 9: Reporting & production readiness 🟡
- Dashboards and Reports from live queries with documented definitions.
- Security review of authorization paths (tests in `tests/Feature/Authorization`).
- ⬜ Static analysis (Larastan) not yet added.
- ⬜ Browser E2E tests exist only as an ad-hoc Playwright script and are not
  in CI.

## Recommended next steps (priority order)
1. Production payment provider adapter + webhook signature tests.
2. Vietnamese localization (`lang/vi`), with Vietnamese as the default locale.
3. Real photography and responsive image variants (e.g. a CDN image service).
4. Load test the order queue and booking endpoints.
5. Larastan at level 6+, and Playwright E2E tests in CI.
6. Staff notifications for new orders (Filament database notifications or
   broadcasting) to complement the 10-second polling queue.
7. Promotions/coupons (the `discount_total` columns are ready).
8. Legal review of `/policies` text.
