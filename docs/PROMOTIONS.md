# Promotions & discount codes

One promotion engine serves every sale: stay bookings (`StayCheckout` →
`ReservationService::book`), online drink orders (`OrderCheckout` →
`OrderService::place`) and counter sales (`PosTerminal` →
`PosOrderService::checkout`). The browser never sends a discount amount the
server trusts: it sends a code, the server prices the sale and applies the
promotions itself.

## Model

`promotions` (see `DATABASE_DESIGN.md`):

| Field | Meaning |
|---|---|
| `branch_id` | `null` = global (all branches, Super Admin only); otherwise one branch. |
| `code` | `null` = **automatic** (applied without a code). Otherwise an upper-case code `^[A-Z0-9_-]{3,32}$`, unique. Input is normalized (trimmed, upper-cased). |
| `discount_type` / `discount_value` / `max_discount` | `App\Enums\Promotion\DiscountType`: `percent` (≤ 100, optional cap) or `fixed` (đồng). Percent discounts round **down** to whole đồng. |
| `channels` | `App\Enums\Promotion\PromotionChannel`: `stay`, `online_order`, `pos`. |
| `accommodation_type_ids` / `menu_category_ids` / `product_ids` | Optional targets. With targets the discount applies only to the matching lines' amount; ids must belong to the promotion's branch. |
| `min_subtotal` | Eligible amount (target lines, or the whole order) must reach it. |
| `starts_at` / `ends_at` | Validity window (UTC), half-open `[starts_at, ends_at)`. |
| `usage_limit` / `used_count` | Total uses. `used_count` is maintained only by `PromotionService` under the row lock. |
| `per_customer_limit` | Uses per customer key (`u:<user id>` or `p:<sha256 of phone>`). A code with this limit needs a signed-in customer or a phone number. |
| `is_stackable` / `priority` / `is_active` | Stacking and ordering; `is_active = false` pauses it. |

`promotion_redemptions` records each use (`applied` → `released`,
`App\Enums\Promotion\RedemptionStatus`) against a `reservation` or `order`
(morph map), with the amount, subtotal, customer key and channel.

## Choosing the discount

1. Candidates: active, in window, global or the sale's branch, matching
   channel and targets, conditions met.
2. A typed code always wins: its discount plus any **stackable** automatic
   promotions if the code itself is stackable.
3. Without a code: the larger of the best non-stackable automatic promotion
   and the sum of all stackable automatic ones.
4. The total discount never exceeds the subtotal.

`PromotionService::quote()` previews (no locks) for checkout screens and the
POS preview endpoint. `apply()` runs **inside the sale's transaction** and
locks the candidate rows; a typed code that is no longer usable throws
`PromotionUnavailable` with a Vietnamese message, which aborts the sale.

## Concurrency (usage limits)

- `apply()` reads the candidate ids, then locks exactly those rows by primary
  key in id order (`SELECT … FOR UPDATE`) and re-reads them, so `used_count`
  and `is_active` are current. A filtered `FOR UPDATE` scan would take
  gap locks over secondary indexes and deadlock.
- The per-customer count is a locking read (`LOCK IN SHARE MODE`): under
  REPEATABLE READ a plain read could miss a use committed while waiting.
- `record()` inserts redemptions and increments `used_count` before commit.
- Lock order is: (booking) accommodation type → promotions → availability
  read → redemptions. `release()` locks promotions then redemptions.
- Verified by `PromotionUsageLimitTest` (deterministic, SQLite) and
  `ConcurrentPromotionTest` (8 parallel PHP processes, MySQL/MariaDB only:
  `DB_CONNECTION=mysql DB_DATABASE=<scratch db> php artisan test tests/Feature/Promotion/ConcurrentPromotionTest.php`).

## Releasing a use

Cancelling or expiring a reservation, or cancelling/rejecting an order
(including a refunded POS order), calls `PromotionService::release()`: the
redemption becomes `released`, `used_count` is decremented and
`promotion.redemption_released` is audited.

## Where it shows

- **Stay / online order checkout:** the code box (`x-checkout.promo-code`)
  sits inside the order summary, so on mobile it is next to the total.
  Applying is rate-limited (12/min). An applied code that becomes invalid is
  removed with a message before the sale.
- **POS:** the cart has a code field; `PosTerminal::previewPromotion` returns
  the server's discount. At checkout the browser sends the code and the
  figure it showed; if the server computes a different discount, the sale is
  refused (`PosPriceChanged`) and the cashier sees the new figure. A manual
  POS discount (`pos.discount`) is applied on top.
- Reservations snapshot the applied promotions in
  `booking_policy_snapshot.promotions`; `discount_total` includes them, so
  `FolioService` and invoices need nothing extra.

## Admin

Filament **Khuyến mãi & mã giảm giá** (Finance group) (`PromotionResource`), permission
`promotions.manage`: Super Admin manages global and every branch's
promotions; Branch Admin only their branch's (global ones are read-only to
them). All writes go through `PromotionManager` (validation, authorization of
`branch_id` and target ids, audit `promotion.*`). A promotion that has been
used can only be paused, not deleted. The edit page lists its uses
(`RedemptionsRelationManager`) as the usage report; the table shows uses,
discount given and sales with the promotion.
