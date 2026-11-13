# Campe — Project Overview

Campe ("Camping and Coffee") is a premium outdoor-hospitality brand operating
camping and coffee destinations across Vietnam. This platform is the brand's
single digital product: a public destination website with immersive 3D
branch exploration, room/tent reservations, online beverage ordering, and a
multi-branch administration back office.

## Applications inside one Laravel codebase

| Application | Entry point | Audience | Technology |
|---|---|---|---|
| Public website | `/` | Guests, customers | Blade + Livewire + Alpine, Three.js, MapLibre |
| Customer account | `/account`, `/reservations`, `/orders` | Signed-in customers | Livewire |
| Administration | `/admin` | Super Admin, Branch Admin, Branch Staff | Filament 5 panel |

All three share one authentication system (`users` table, `web` guard), one
set of domain Services, and one database.

## Actors

| Actor | Description |
|---|---|
| Visitor | Anonymous user browsing destinations, menus, 3D scenes and availability. |
| Customer | Registered user who books accommodation and orders drinks. |
| Branch Staff | Operational staff of exactly one branch: handles orders, check-in/out. |
| Branch Admin | Manager of exactly one branch: menu, inventory, staff, reports. |
| Super Admin | Platform owner: all branches, users, master data, global reports, audit. |

Role rules are defined in [SECURITY_AND_PERMISSIONS.md](SECURITY_AND_PERMISSIONS.md).

## Modules

| Module | Responsibility | Key services |
|---|---|---|
| Geography | Vietnam's 34 provincial-level units (post-1 July 2025 structure). | `ProvinceService` |
| Branches | Destinations, hours, amenities, gallery, policies. | `BranchService` |
| Experience | 3D scene configuration and hotspots per branch. | `BranchSceneService` |
| Accommodation | Accommodation types, physical units, nightly rates. | `RoomInventoryService`, `AccommodationPricingService` |
| Reservations | Availability, holds, booking state machine, check-in/out. | `BranchAvailabilityService`, `ReservationService` |
| Menu | Shared catalog, branch-exclusive items, variants, modifiers, branch menus. | `MenuService` |
| Ordering | Cart, server-side pricing, order lifecycle. | `CartService`, `OrderPricingService`, `OrderService` |
| Payments | Pluggable gateways, webhooks, refunds. | `PaymentService`, `PaymentGatewayManager`, `RefundService` |
| Staff | Branch membership and role assignment. | `BranchStaffService` |
| Reviews | Verified-stay reviews with moderation. | `ReviewService` |
| Reporting | Dashboards and branch comparisons from real data. | `DashboardService`, `BranchReportingService` |
| Audit | Append-only log of sensitive operations. | `AuditLogger` |

## Core workflows

### Destination discovery
1. Visitor opens `/destinations`, picks a province (or searches/filters).
2. Branch cards link to `/branches/{slug}`, which shows story, gallery,
   amenities, hours, accommodation, menu preview, policies and location map.
3. "Explore in 3D" opens `/branches/{slug}/experience`. The Three.js scene is
   lazy-loaded; a 2D map + gallery fallback is always available. Scenes
   without a surveyed model are labeled **Demonstration scene**.

### Reservation (see `ReservationStatus` for the state machine)
1. Customer selects dates `[check_in, check_out)`, guests and quantity on
   `/branches/{slug}/rooms`.
2. `BranchAvailabilityService` returns sellable inventory per accommodation type.
3. Customer signs in, enters guest details, reviews a server-computed
   nightly price breakdown, and chooses a payment method.
4. `ReservationService::book()` locks the accommodation type row, re-checks
   availability, snapshots nightly prices and creates the reservation:
   - *Pay at branch* → `confirmed` immediately; balance is due at check-in.
   - *Bank transfer* / *VietQR* / *online gateway* → `pending_payment` with an inventory
     hold that expires (`config/campe.php`).
5. Payment confirmation arrives only via verified gateway webhook or an
   authorized admin recording an offline payment — never from a return URL.
6. Staff check the guest in/out; unpaid holds expire automatically.

### Beverage order (see `OrderStatus`)
1. Customer builds a cart on `/branches/{slug}/menu` (variant + modifiers + note).
2. Checkout re-prices every line on the server from current catalog data and
   rejects unavailable items.
3. `OrderService::place()` creates the order and immutable item snapshots in
   one transaction guarded by an idempotency key.
4. Branch staff move it through `pending → confirmed → preparing → ready → completed`
   (or reject/cancel). Customer tracks status on `/orders/{code}`.

### Administration
- Super Admin manages branches, users, role/branch assignments, master data,
  sees consolidated reports and the audit log.
- Branch Admin lands on their branch dashboard; every resource is scoped to
  their branch on the server.
- Branch Staff see an operational subset (orders, arrivals, check-in/out).

## Data honesty rules
- Seeded data is demonstration data: it only seeds outside production and
  the site shows a "demo data" ribbon while `CAMPE_DEMO_MODE=true`.
- No fabricated reviews, statistics or payment results. Dashboards show
  only database-derived metrics.
- Imagery: until real photography is uploaded the UI uses illustrated
  brand artwork, not stock photos presented as real branches.
