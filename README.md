# Campe — Camping & Coffee

A premium outdoor-hospitality platform for Campe destinations across Vietnam:
a public destination website with an immersive 3D branch explorer, room and
tent reservations, online drink ordering, and a three-level administration
back office (Super Admin, Branch Admin, Branch Staff).

| | |
|---|---|
| Stack | Laravel 13 · PHP 8.3+ · Livewire 4 · Filament 5 · Tailwind CSS 4 · Vite 8 · Three.js · MapLibre GL · PHPUnit 12 |
| Database | MySQL 8 / MariaDB 10.11+ (SQLite for tests and quick previews) |
| Docs | [Project overview](docs/PROJECT_OVERVIEW.md) · [Architecture](docs/ARCHITECTURE.md) · [Database](docs/DATABASE_DESIGN.md) · [Security & permissions](docs/SECURITY_AND_PERMISSIONS.md) · [Roadmap](docs/DEVELOPMENT_ROADMAP.md) |
| Agent rules | [CLAUDE.md](CLAUDE.md) · [AGENTS.md](AGENTS.md) |

## Requirements

- PHP 8.3+ with `intl`, `pdo_mysql` (or `pdo_sqlite`), `mbstring`, `zip`
- Composer 2, Node.js 22 + npm
- MySQL 8 / MariaDB 10.11+ for anything beyond local previews

## Local setup

```bash
git clone <repo> campe && cd campe
composer install
npm install
cp .env.example .env
php artisan key:generate
```

Configure the database in `.env`. For a quick SQLite preview:

```bash
touch database/database.sqlite
```

then set `DB_CONNECTION=sqlite` and remove the other `DB_*` lines.

Seed and run:

```bash
php artisan migrate --seed
php artisan storage:link
composer dev
```

`composer dev` runs the web server, queue worker, log tail and Vite together.
Open http://localhost:8000. The admin is at http://localhost:8000/admin.

If a migration ever stops halfway on MySQL (MySQL can't roll back DDL, so
the tables created before the failure remain), reset the local database with
`php artisan migrate:fresh --seed`. Never do this on production data.

### Demo data and accounts (non-production only)

`php artisan migrate --seed` always seeds master data (Vietnam's 34
provincial-level units, amenities, menu categories). Outside production it
also runs `DemoSeeder`: five **fictional** branches with stays, menus and 3D
scenes. Set `CAMPE_DEMO_MODE=true` to show the "demo environment" ribbon.

| Email | Role | Password |
|---|---|---|
| super@campe.test | Super Admin | password |
| admin.dalat@campe.test | Branch Admin (Đà Lạt) | password |
| staff.dalat@campe.test | Branch Staff (Đà Lạt) | password |
| admin.sapa@campe.test | Branch Admin (Sa Pa) | password |
| guest@campe.test | Customer | password |

`DemoSeeder` throws if run with `APP_ENV=production`.

### Trying payments locally

Pay-at-branch always works. To try the other methods, set in `.env`:

```dotenv
CAMPE_BANK_TRANSFER_ENABLED=true
CAMPE_BANK_NAME="Demo Bank"
CAMPE_BANK_ACCOUNT_NAME="CAMPE DEMO"
CAMPE_BANK_ACCOUNT_NUMBER=0000000000
CAMPE_ONLINE_PAYMENTS_ENABLED=true
CAMPE_ONLINE_GATEWAY=sandbox
CAMPE_SANDBOX_WEBHOOK_SECRET=<php -r "echo bin2hex(random_bytes(32));">
```

"Pay online" then redirects to the **sandbox gateway** page, a development
stand-in for a real provider. Approving sends a signed webhook through the
same verification and idempotency pipeline a real provider would use. The
sandbox refuses to run when `APP_ENV=production`. Bank transfers are confirmed
by an admin with **Payments → Record as received**.

### VietQR (scan-to-pay)

Customers scan a NAPAS **VietQR** code with any Vietnamese banking app; the
account, exact amount and the payment reference (as transfer content) are
pre-filled. The QR payload is built locally (`App\Support\VietQr`, EMVCo +
CRC-16) and rendered as inline SVG — no third-party QR service sees it.

**Configure it in the admin:** *Admin → Platform → Payment settings* (Super
Admins only). Pick the bank, enter the account number and holder, scan the
test QR with your banking app to check the account, then turn VietQR on. The
settings live in the `payment_settings` table (encrypted) and override `.env`.

The `CAMPE_VIETQR_*` / `CAMPE_SEPAY_WEBHOOK_TOKEN` variables in `.env.example`
are only a bootstrap: if they are set when the `payment_settings` migration
runs, they are copied into the database once. After that, change them in the
admin.

- **Automatic confirmation** (recommended): create a webhook in
  [SePay](https://sepay.vn) for the account, URL
  `https://<host>/payments/webhooks/vietqr`, authentication *API Key* with the
  same key (paste it in *Payment settings → SePay API key*, or generate one
  there). SePay posts every credited transaction; Campe verifies the
  `Authorization: Apikey …` header (constant time), finds the `CPAY…`
  reference in the transfer content, de-duplicates by SePay transaction id and
  confirms only when the amount matches exactly. Outgoing or unrelated
  transfers are acknowledged and ignored; underpayments and second transfers
  are audit-logged for staff. The customer's page polls and updates itself.
- **Without SePay**, staff reconcile the statement and use **Record as
  received** (tab *Transfers to reconcile*; drink orders also appear under
  *Orders → Awaiting payment*). Booking holds then last 12 hours instead of 30
  minutes, and VietQR drink orders wait 30 minutes for a Branch Admin to
  confirm the transfer before they are cancelled.

### Operations upgrade docs

Audit and plan: `docs/PROJECT_AUDIT.md`, `docs/IMPLEMENTATION_PLAN.md`.
Handover: `docs/DEPLOYMENT_GUIDE.md` (queue worker, scheduler, SMTP, SePay,
Telegram), `docs/PAYMENT_VIETQR.md` (VietQR, partial payments, invoices),
`docs/EMAIL_SYSTEM.md`, `docs/TELEGRAM_INTEGRATION.md`,
`docs/MOBILE_FIRST_UX.md`, `docs/VIETNAMESE_LOCALIZATION.md`, `docs/POS.md` (counter POS).

**Staff Operations Portal** (`/staff`, see `docs/STAFF_PORTAL.md`): branch staff work here — dashboard, the
existing POS (`/staff/pos`), orders, reservations, digital check-in/check-out handover with online signatures,
receipts and operational reports. `/admin` is for Branch Admins and Super Admins only.

**Homepage mode** (Admin → Hệ thống → *Cấu hình trang chủ*): *Tự động* (1 public branch → one-branch
homepage with booking, ≥2 → multi-branch listing, 0 → empty state), *Một cơ sở* (featured branch),
*Nhiều cơ sở*. Hero, CTA, featured stays/amenities, section visibility and SEO are set there.
See `docs/HOMEPAGE.md` and `docs/plans/dynamic-homepage.md`.

### Language

The public website is Vietnamese (`APP_LOCALE=vi`); strings and enum labels go
through `__()` with translations in `lang/vi.json`. The admin panel is
Vietnamese too (`CAMPE_ADMIN_LOCALE=vi`). Homepage banners are managed by Super
Admins under **Admin → Platform → Homepage banners**.

## Everyday commands

```bash
php artisan test              # full suite (SQLite in-memory)
vendor/bin/pint               # code style (CI runs pint --test)
npm run build                 # production assets
php artisan schedule:work     # local scheduler (hold/order expiry)
```

## Deployment

1. **Environment**: `APP_ENV=production`, `APP_DEBUG=false`, a fresh
   `APP_KEY`, `APP_URL`, `CAMPE_DEMO_MODE=false`. Use MySQL/MariaDB. Redis is
   recommended for `CACHE_STORE`, `SESSION_DRIVER` and `QUEUE_CONNECTION`.
2. **Build**:
   ```bash
   composer install --no-dev --optimize-autoloader
   npm ci && npm run build
   php artisan migrate --force
   php artisan db:seed --class=ProvinceSeeder --force
   php artisan db:seed --class=AmenitySeeder --force
   php artisan db:seed --class=MenuCategorySeeder --force
   php artisan storage:link
   php artisan optimize
   php artisan filament:optimize
   ```
3. **Processes**: a queue worker (`php artisan queue:work --tries=3`, under
   Supervisor/systemd) for confirmation emails, and a cron entry
   `* * * * * php /path/artisan schedule:run` for hold and order expiry.
4. **First Super Admin**: create one from `php artisan tinker`; `role` is not
   mass-assignable on purpose:
   ```php
   $u = new App\Models\User(['name' => 'Owner', 'email' => 'owner@example.com', 'password' => 'a-long-password']);
   $u->role = App\Enums\User\UserRole::SuperAdmin; $u->save();
   ```
5. **Maps**: set `CAMPE_MAP_STYLE_URL` (vector style) or `CAMPE_MAP_TILE_URL`
   to a commercial or self-hosted tile service (MapTiler, Stadia, Protomaps…).
   The OpenStreetMap default is for development only.
6. **Payments**: configure only real providers. VietQR with a SePay webhook
   is production-ready for bank transfers (see *VietQR* above). Online payment requires a
   production gateway adapter implementing
   `App\Services\Payment\Contracts\PaymentGateway`. The sandbox is
   development-only. Set the provider's webhook URL to
   `https://<host>/payments/webhooks/<gateway>`.
7. **Mail**: configure `MAIL_*` for reservation confirmations and order-ready
   emails.
8. **Before launch**: replace the illustrated artwork with real photography
   (branch cover, gallery, accommodation photos), have the policy text on
   `/policies` reviewed by counsel, and verify the province list against the
   official gazette (Decision 19/2025/QĐ-TTg).

## Maintenance

- **Backups**: daily database dumps plus `storage/app/public` (uploaded
  photos and GLB models). Test restores.
- **Logs**: `storage/logs`. Rejected webhooks log at `notice`, unknown payment
  references at `warning`. Ship logs to central storage in production.
- **Reconciliation**: watch the audit log for `payment.amount_mismatch`,
  `payment.late_capture_requires_review` and
  `reservation.paid_but_not_fulfillable`. Each needs a human (usually a refund).
- **Upgrades**: run `php artisan test` and `npm run build` after any
  dependency update. Filament and Livewire major versions move together.

## Project layout

```
app/Enums/           domain states with labels and transition tables
app/Services/        all business logic (booking, pricing, orders, payments…)
app/Policies/        authorization per aggregate
app/Filament/        admin resources, pages and widgets (they call Services)
app/Livewire/        interactive public components
resources/js/        Livewire/Alpine bootstrap, MapLibre and Three.js modules
resources/views/     Blade layouts, design-system components, pages
docs/                product, architecture, data model, security, roadmap
```
