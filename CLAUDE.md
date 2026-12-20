# CLAUDE.md — Campe architecture rules

Campe is a premium camping & coffee hospitality platform (public site, 3D
branch explorer, reservations, drink ordering, three-level admin). Read
`docs/ARCHITECTURE.md` and `docs/SECURITY_AND_PERMISSIONS.md` before
changing domain code. Implementation conventions for agents are in
`AGENTS.md`.

## Stack
Laravel 13 · PHP 8.3 · Livewire 4 · Filament 5 · Tailwind 4 · Vite 8 ·
Three.js · MapLibre · PHPUnit 12 · MySQL (SQLite in tests).

## Non-negotiable rules
1. **Layering:** Controller / Livewire / Filament → Service → Model → View.
   Business rules (pricing, availability, state transitions, multi-table
   writes, authorization of `branch_id` inputs) live in `app/Services`.
   Filament forms/actions call the same Services as the public site.
2. **Enums own status strings.** Never write `'confirmed'` etc. as literals;
   use `App\Enums\...`. Transition tables live on the enum
   (`canTransitionTo()`); Services enforce them and throw
   `App\Exceptions\Domain\InvalidStateTransition`.
3. **Server is the source of truth** for prices, totals, availability and
   payment status. Never trust browser-submitted amounts or a return URL.
   Payment gateway settings (VietQR account, SePay key) are stored encrypted
   in `payment_settings` and read through `PaymentGatewayManager`.
4. **Branch isolation:** any query over branch-owned data must be scoped with
   `forUserScope($user)` or an explicit accessible-branch check. Add a
   cross-branch test for every new branch-scoped feature.
5. **Money** uses `decimal(12,2)` + `App\Support\Money`; never floats.
6. **Dates:** reservations are half-open `[check_in, check_out)`. Timestamps
   are UTC; business dates use the branch timezone.
7. **Transactions + locks** for bookings (`lockForUpdate` on the
   accommodation type), orders and payment state changes. Idempotency keys
   on reservation/order creation; `(provider, event_id)` for webhooks.
8. **Audit** sensitive actions through `AuditLogger`. Customer emails and
   staff Telegram messages are triggered only by `App\Events\ActivityOccurred`
   (queued, deduplicated); what a stay owes comes only from `FolioService`;
   counter sales go only through `PosOrderService` (see `docs/POS.md`);
   room handovers only through `HandoverService`; staff KPI only from
   `KpiService` and referral commissions only through `ReferralService`
   (see `docs/STAFF_PERFORMANCE.md`); discounts and codes only through
   `PromotionService` (see `docs/PROMOTIONS.md`); articles only through
   `ArticleService` / `ArticleRenderer` (see `docs/ARTICLES.md`); Google
   sign-in only through `SocialLoginService`, customers only (see
   `docs/SOCIAL_LOGIN.md`); ingredient
   stock only through `FoodInventory` (see `docs/inventory/12-AUTO-DEDUCTION.md`). Branch Staff
   use `/staff`, never `/admin` (see `docs/STAFF_PORTAL.md`).
9. **No fake data presented as real:** demo seeders are guarded from
   production; the 3D demo scene is labeled as a demonstration; dashboards
   only show database-derived metrics; the sandbox payment gateway refuses
   to run in production.
10. Never claim tests pass without running `php artisan test`.

## Commands
```bash
composer install && npm install
php artisan migrate --seed          # demo data only outside production
composer dev                        # server + queue + vite
php artisan test                    # full suite (SQLite in-memory)
vendor/bin/pint                     # code style
npm run build
```

## Keep in sync
When an architectural decision changes, update this file, `AGENTS.md` and
the relevant `docs/*.md` in the same change.
