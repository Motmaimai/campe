# Security, Permissions and Tenant Isolation

## Roles

Every user has exactly one global role (`users.role`, enum `App\Enums\User\UserRole`):

| Role | Value | Branch scope |
|---|---|---|
| Super Admin | `super_admin` | All branches. |
| Branch Admin | `branch_admin` | Branches in `branch_user` (one by default). |
| Branch Staff | `branch_staff` | Branches in `branch_user` (one by default). |
| Customer | `customer` | None. Owns their own reservations/orders. |

Branch membership lives in the `branch_user` pivot. `BranchStaffService`
enforces the *single-branch* rule (config `campe.staff.single_branch`,
default `true`): assigning a branch admin/staff to a branch replaces any
previous membership, inside a transaction, and is audited.

## Admin vs Staff portal (2026-11-21)

| Area | Super Admin | Branch Admin | Branch Staff | Customer |
|---|:-:|:-:|:-:|:-:|
| `/admin` (Filament) — `UserRole::canAccessAdmin()` | ✔ | ✔ | **403** | 403 |
| `/staff` (Staff Operations Portal) — middleware `staff` (`canAccessStaff()`, active, has a branch) | ✔ | ✔ | ✔ | 403 |
| Customer area (`/account`, `/checkout/*`, `/reservations/*`, `/orders/*`, customer payment routes) — active customer with ownership checks | 403 | 403 | 403 | ✔ |

Public browsing remains open to every role. Shared invoices keep their existing owner or branch-operator authorization.
The one exception to a bare 403: a staff account following a public `checkout.stay` / `checkout.order` link is
redirected back with a `domain` error explaining that bookings and orders need a customer account
(`bootstrap/app.php`). Access is still denied; only the response differs.

Each `/staff` screen still checks its own permission and the branch (`StaffBranch` → `BranchScope::resolve`);
another branch's reservation/handover/order is a 404 (no IDOR). Login sends each role to its area.

## Permission matrix

Permissions are an enum (`App\Enums\User\Permission`). The mapping from role
to permissions is defined once in `UserRole::permissions()`. Policies call
`$user->hasPermission(...)` **and** check branch scope.

| Permission | Super Admin | Branch Admin | Branch Staff |
|---|:-:|:-:|:-:|
| `branches.manage` — create, (de)activate, delete branches | ✔ | | |
| `branches.update` — edit branch profile, hours, amenities, gallery | ✔ | own | |
| `scenes.manage` — 3D scene and hotspots | ✔ | own | |
| `users.manage` — all users and role assignment | ✔ | | |
| `staff.manage` — staff of a branch | ✔ | own (staff only) | |
| `staff_performance.manage` — rate/finalize KPI, KPI & commission settings, approve/pay referral commissions (never one's own) | ✔ | own | |
| `master_data.manage` — provinces, amenities, categories | ✔ | | |
| `catalog.manage` — shared (all-branch) products | ✔ | | |
| `menu.manage` — branch menu + branch-exclusive products | ✔ | own | |
| `accommodation.manage` — types, units, rates | ✔ | own | |
| `reservations.view` | ✔ | own | own |
| `reservations.manage` — cancel, assign units, no-show | ✔ | own | |
| `reservations.check_in` — check-in / check-out | ✔ | own | own |
| `orders.view` | ✔ | own | own |
| `orders.process` — confirm/reject/advance status | ✔ | own | own |
| `qr_locations.manage` — configure, print and rotate location QR codes | ✔ | own | |
| `payments.view` | ✔ | own | |
| `payments.record_offline` — record cash/bank transfer/VietQR transfer received | ✔ | own | |
| `pos.operate` — ring up counter sales at the POS, take cash for them, print, advance/cancel unpaid POS orders | ✔ | own | own |
| `payments.collect_desk` — collect a stay's payment at the desk: cash (tendered/change) or a transfer **with a screenshot**; never above the balance; a pending VietQR of the same amount is confirmed instead of adding a second payment; audited with the proof's SHA-256; also confirms a pending POS transfer **with its screenshot** | ✔ | own | own |
| `pos.discount` — discount a POS sale (reason required, audited) | ✔ | own | |
| `inventory.manage` — room inventory templates and their approved terms | ✔ | own | |
| `handover.resolve` — approve incident charges, close without charge, record a guest as absent | ✔ | own | |
| `promotions.manage` — promotions and discount codes; global ones are Super Admin only (read-only to Branch Admins); usage report | ✔ | own | |
| `refunds.create` | ✔ | own | |
| `reviews.moderate` | ✔ | own | |
| `reports.branch` | ✔ | own | |
| `booking_policies.manage` — global defaults and locks, or unlocked branch overrides and scoped history | ✔ | own | |
| `reports.global` — cross-branch revenue/comparison | ✔ | | |
| `audit.view` | ✔ | | |
| `articles.manage` — news articles and categories, preview of unpublished articles | ✔ | | |
| `settings.manage` — payment settings, email templates, Telegram channels, platform settings, homepage banners, destination layout | ✔ | | |

"own" = only records whose `branch_id` is in `User::accessibleBranchIds()`.
Staff see only the customer fields needed for fulfilment (name, phone,
order/reservation details); customer email and account data are hidden
from staff in the admin UI.

## Enforcement layers (defence in depth)

1. **Panel access** — `User::canAccessPanel()` allows only staff roles
   with a branch membership (or Super Admin).
2. **Policies** — every Filament resource and every public mutation is
   backed by a policy (`app/Policies`). Filament calls `viewAny`, `view`,
   `create`, `update`, `delete` automatically; custom actions call
   `Gate::authorize()` explicitly.
3. **Query scoping** — Filament resources override `getEloquentQuery()` to
   apply `->forUserScope($user)`; a Branch Admin who edits a URL id of
   another branch gets a 404, not a 403 leak.
4. **Service guards** — Services that accept a `branch_id` (e.g. creating
   a product, assigning staff) re-verify that the acting user may act on
   that branch. Form `branch_id` selects are limited to accessible branches
   *and* re-validated on the server.
5. **Privilege escalation** — Branch Admins can only create/edit users with
   role `branch_staff` on their own branch; role and branch fields are not
   writable by them for any other user. Nobody can change their own role.
6. **Customer ownership** — customers access reservations and orders by
   `code` scoped to `user_id = auth()->id()`.

## Application security checklist

| Area | Implementation |
|---|---|
| CSRF | Laravel `PreventRequestForgery` on `web`; webhooks are excluded and signature-verified instead. |
| Authentication | Session guard, bcrypt, session regeneration on login, `throttle:login` (5/min per email+IP). |
| Google sign-in | Customers only, through `SocialLoginService`: Socialite `state` checked on callback; links to an existing account or creates one only when Google reports the email verified; staff/admin accounts are always refused (so Google never opens `/admin` or `/staff`) and the refusal is audited. See `docs/SOCIAL_LOGIN.md`. |
| Rate limiting | `throttle:bookings`, `throttle:orders`, `throttle:webhooks` named limiters in `AppServiceProvider`. |
| Validation | Form Requests / Livewire `validate()` with explicit rules; enums validated with `Rule::enum`. |
| Mass assignment | `#[Fillable]` whitelists. Status, totals, role, and `branch_id` are never filled from request arrays directly. |
| Prices | Recomputed server-side at checkout; client totals are ignored. |
| IDOR | Route-model binding by public `code`/`slug`, policies, and scoped queries. |
| Uploads | Images only (`image`, `mimes:jpg,jpeg,png,webp`, max 5 MB), GLB/GLTF for scenes (max 30 MB, mime-checked), stored on the `public` disk under randomized names. Payment artifacts would go to the private `local` disk. |
| Output escaping | Blade `{{ }}` everywhere; no `{!! !!}` with user content, except article rich text, which `ArticleRenderer` sanitizes (`Str::sanitizeHtml`) on save and again on render. Scene config is passed through `@js()`/`Js::from`. |
| Webhooks | Gateway-specific verification with constant-time comparison: HMAC-SHA256 + timestamp tolerance (sandbox), `Authorization: Apikey` token (SePay/VietQR). Replays de-duplicated by `(gateway, event_id)`; a payment is only confirmed when the reference belongs to that gateway and the amount matches exactly. |
| Payment truth | Only `PaymentService::markSucceeded()` sets a payment to `succeeded`, called from a verified webhook or an authorized offline-recording action. Return URLs only display status. |
| SePay reconciliation | `sepay_transactions.view` enables the read-only ledger. Branch users only see events linked to payments in their branch scope. Unassigned events are visible to Super Admin only. |
| Concurrency | Transactions + `lockForUpdate()` on the accommodation type (bookings) and on the payment row (webhooks). Promotion usage limits: promotion rows locked by primary key + locking per-customer count inside the sale transaction (`ConcurrentPromotionTest`). |
| Promotions | Discount amounts are computed only on the server (`PromotionService`); a forged code/amount cannot lower a price. `branch_id` and target ids of a promotion are authorized in `PromotionManager`; a branch's code is refused at another branch. Code checks at the customer checkouts are rate-limited (12/min); the POS preview is staff-only (`pos.operate`). |
| Errors | `APP_DEBUG=false` in production; domain exceptions render user-safe messages. |
| Stay folio & desk payments | Recording money at the desk (`PaymentService::recordDeskPayment`) needs `payments.record_offline` + branch access (Branch Admin and above; **Staff cannot**). Check-out is refused while the folio has a balance; only a user who can record payments may override, and it is audit-logged. Surcharges/discounts need `reservations.manage`. |
| Online check-in/out | Customers only *request*; staff (`reservations.check_in`) complete check-in/out after verifying ID. Requests are owner-only and time-boxed (from the day before arrival). |
| Invoices | `/invoices/{stay|order}/{code}`: the owner, or staff with view permission for that branch; anyone else gets 404. PDFs are internal service invoices, not tax e-invoices. |
| Email templates | Data, not code: `{{var}}` substitution only, sanitized HTML, escaped values, unknown variables rejected. Password-reset links are never logged or queued. Super Admin edits; Branch Admins see/retry their branch's delivery log. |
| Telegram | Bot token encrypted, never shown again or serialized; errors scrub the token; messages contain a masked phone and no email/notes. Super Admin only. |
| Payment settings | VietQR account and SePay API key are stored encrypted (`encrypted:array`, APP_KEY) in `payment_settings`; only `settings.manage` (Super Admin) can view/change them; the key is never echoed back to the form or written to the audit log. |
| Secrets | `.env` only; `.env.example` contains no real values. Sandbox gateway refuses to run when `APP_ENV=production`. |
| Audit | Branch create/update/status, user role/branch changes, offline payments, refunds, reservation/order cancellations by staff, Google account link/registration and refused staff Google sign-ins. |

| POS (counter sales) | Branch from `BranchScope::resolve` (locked on the component, re-checked each request); submitted `branch_id` is ignored. Server reprices every line and refuses a total that changed since display. Cash below the total is refused (no debt mechanism). Opening a VietQR code never marks it paid; manual confirmation needs `payments.record_offline` and is audited. Cancelling a paid POS order needs `refunds.create` and records the refund first. See `docs/POS.md`. |

| Digital handover | Content frozen when sent for signature (SHA-256 `document_hash`, version); items/signatures immutable at model level. Guest signs either on the staff device (staff confirm ID document) or via an expiring (30 min), single-use, version-bound token in a signed URL; replays and old versions are refused. Staff sign last. No signature is ever recorded for a guest who refused or was absent (`handover.resolve`). Files (signatures, photos, PDF) on the private `local` disk, served only after branch/owner checks. Incidents are never charged automatically; charges go through `StayChargeService` with `handover.resolve`. |

## Testing obligations
Every new resource, policy or Service method that touches branch-scoped data
needs a test proving a user of branch A cannot read or mutate branch B data
via (a) the Filament page URL, (b) a forged Livewire/form parameter and
(c) the Service directly. See `tests/Feature/Authorization`.
