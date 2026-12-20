<?php

declare(strict_types=1);

namespace App\Services\Promotion;

use App\Data\AppliedPromotion;
use App\Data\PricedCart;
use App\Data\PricedLine;
use App\Data\PriceQuote;
use App\Data\PromotionContext;
use App\Data\PromotionLine;
use App\Data\PromotionQuote;
use App\Enums\Promotion\DiscountType;
use App\Enums\Promotion\PromotionChannel;
use App\Enums\Promotion\RedemptionStatus;
use App\Exceptions\Domain\PromotionUnavailable;
use App\Models\AccommodationType;
use App\Models\Order;
use App\Models\Promotion;
use App\Models\PromotionRedemption;
use App\Models\Reservation;
use App\Services\Audit\AuditLogger;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;

/**
 * Evaluates promotions against a server-priced sale and owns their usage
 * counters. Every sale type (stays, online orders, POS) goes through here.
 *
 * - quote():  read-only, for display while the customer is on the checkout.
 * - apply():  inside the sale's transaction; locks the candidate promotion rows
 *             (SELECT … FOR UPDATE, ordered by id) so usage limits can't be
 *             exceeded by concurrent checkouts. Throws when a typed code can no
 *             longer be used.
 * - record(): writes one redemption per applied promotion and bumps used_count
 *             (still under the same locks).
 * - release(): gives the uses back when the reservation/order is cancelled,
 *             rejected or expires.
 *
 * Stacking: a typed code always wins (plus any stackable automatic promotions if
 * the code itself is stackable). Without a code the customer gets whichever is
 * larger: the best non-stackable automatic promotion, or all stackable ones.
 * The total discount never exceeds the subtotal.
 *
 * @see docs/PROMOTIONS.md
 */
final class PromotionService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public static function normalizeCode(?string $code): ?string
    {
        $code = mb_strtoupper(preg_replace('/\s+/u', '', (string) $code) ?? '');

        return $code === '' ? null : mb_substr($code, 0, 32);
    }

    public function contextForStay(AccommodationType $type, PriceQuote $quote, ?int $userId): PromotionContext
    {
        return new PromotionContext(
            PromotionChannel::Stay,
            $type->branch_id,
            $quote->subtotal,
            [new PromotionLine($quote->subtotal, accommodationTypeId: $type->id)],
            $userId,
            $userId !== null ? PromotionContext::customerKeyForUser($userId) : null,
        );
    }

    public function contextForCart(PromotionChannel $channel, int $branchId, PricedCart $cart, ?int $userId, ?string $phone = null): PromotionContext
    {
        $key = $userId !== null ? PromotionContext::customerKeyForUser($userId) : PromotionContext::customerKeyForPhone($phone);

        return new PromotionContext(
            $channel,
            $branchId,
            $cart->subtotal,
            array_map(fn (PricedLine $l): PromotionLine => new PromotionLine(
                $l->lineTotal,
                productId: $l->product->id,
                menuCategoryId: $l->product->menu_category_id,
            ), $cart->lines),
            $userId,
            $key,
        );
    }

    /** Display only: nothing is locked or written. */
    public function quote(PromotionContext $context, ?string $code): PromotionQuote
    {
        return $this->evaluate($context, self::normalizeCode($code), locking: false);
    }

    /**
     * Must run inside the sale's DB transaction. Locks the candidate promotions
     * until commit; call record() before the transaction ends.
     */
    public function apply(PromotionContext $context, ?string $code): PromotionQuote
    {
        $quote = $this->evaluate($context, self::normalizeCode($code), locking: true);

        if ($quote->code !== null && $quote->codeError !== null) {
            throw new PromotionUnavailable($quote->codeError);
        }

        return $quote;
    }

    /** Persist the uses of an applied quote (same transaction as apply()). */
    public function record(PromotionQuote $quote, PromotionContext $context, Reservation|Order $redeemable): void
    {
        foreach ($quote->applied as $applied) {
            $promotion = $applied->promotion;

            $redemption = new PromotionRedemption;
            $redemption->forceFill([
                'promotion_id' => $promotion->id,
                'branch_id' => $context->branchId,
                'redeemable_type' => $redeemable->getMorphClass(),
                'redeemable_id' => $redeemable->getKey(),
                'channel' => $context->channel,
                'user_id' => $context->userId,
                'customer_key' => $context->customerKey,
                'code' => $promotion->code,
                'subtotal' => $context->subtotal->toDecimal(),
                'amount' => $applied->amount->toDecimal(),
                'status' => RedemptionStatus::Applied,
            ])->save();

            // The row is locked by apply(); increment in SQL so the counter is exact.
            Promotion::query()->whereKey($promotion->id)->increment('used_count');
        }
    }

    /** Give the uses back (cancelled / rejected / expired). Idempotent; runs in the caller's transaction. */
    public function release(Reservation|Order $redeemable, string $reason): void
    {
        $promotionIds = PromotionRedemption::query()
            ->where('redeemable_type', $redeemable->getMorphClass())
            ->where('redeemable_id', $redeemable->getKey())
            ->where('status', RedemptionStatus::Applied)
            ->orderBy('promotion_id')
            ->pluck('promotion_id')
            ->all();

        if ($promotionIds === []) {
            return;
        }

        // Same lock order as apply(): promotions first (by id), then their redemptions.
        Promotion::query()->whereKey($promotionIds)->orderBy('id')->lockForUpdate()->get(['id']);

        $redemptions = PromotionRedemption::query()
            ->where('redeemable_type', $redeemable->getMorphClass())
            ->where('redeemable_id', $redeemable->getKey())
            ->lockForUpdate()
            ->get();

        foreach ($redemptions as $redemption) {
            if (! $redemption->status->canTransitionTo(RedemptionStatus::Released)) {
                continue;
            }

            $redemption->forceFill(['status' => RedemptionStatus::Released, 'released_at' => now()])->save();
            Promotion::query()->whereKey($redemption->promotion_id)->where('used_count', '>', 0)->decrement('used_count');

            $this->audit->log('promotion.redemption_released', $redeemable, [
                'promotion_id' => $redemption->promotion_id,
                'code' => $redemption->code,
                'amount' => $redemption->amount,
                'reason' => $reason,
            ], branchId: $redemption->branch_id);
        }
    }

    private function evaluate(PromotionContext $context, ?string $code, bool $locking): PromotionQuote
    {
        $currency = $context->subtotal->currency;

        if (! $context->subtotal->greaterThan(Money::zero($currency))) {
            return PromotionQuote::none($currency, $code, $code !== null ? 'Đơn chưa có giá trị để áp dụng mã.' : null);
        }

        /** @var Collection<int, Promotion> $candidates */
        $candidates = Promotion::query()
            ->candidatesFor($context->branchId, now())
            ->where(fn ($q) => $code === null ? $q->whereNull('code') : $q->whereNull('code')->orWhere('code', $code))
            ->orderBy('id')
            ->get();

        if ($locking && $candidates->isNotEmpty()) {
            // Lock exactly these rows by primary key, in id order: a filtered FOR UPDATE scan
            // would also take next-key/gap locks over the secondary indexes and deadlock
            // concurrent checkouts. Re-read under the lock so used_count/is_active are current.
            $candidates = Promotion::query()
                ->whereKey($candidates->modelKeys())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->filter(fn (Promotion $p): bool => $p->is_active)
                ->values();
        }

        $codePromotion = $code !== null ? $candidates->firstWhere('code', $code) : null;
        $codeError = $code !== null && $codePromotion === null ? $this->whyCodeIsNotLive($code, $context) : null;

        /** @var list<AppliedPromotion> $eligible */
        $eligible = [];
        foreach ($candidates as $promotion) {
            $reason = $this->ineligibility($promotion, $context, $locking);
            $amount = $reason === null ? $this->discountFor($promotion, $context) : null;

            if ($reason === null && ($amount === null || $amount->isZero())) {
                $reason = 'Đơn của bạn chưa có hạng phòng hoặc món được áp dụng mã này.';
            }

            if ($reason !== null) {
                if ($promotion === $codePromotion) {
                    $codeError = $reason;
                }

                continue;
            }

            $eligible[] = new AppliedPromotion($promotion, $amount);
        }

        $chosen = $this->choose($eligible, $codeError === null ? $codePromotion : null);

        // Apply in order, never discounting more than what is left.
        $remaining = $context->subtotal;
        $applied = [];
        foreach ($chosen as $entry) {
            $amount = $entry->amount->greaterThan($remaining) ? $remaining : $entry->amount;
            if ($amount->isZero()) {
                continue;
            }
            $applied[] = new AppliedPromotion($entry->promotion, $amount);
            $remaining = $remaining->minus($amount);
        }

        $discount = array_reduce($applied, fn (Money $sum, AppliedPromotion $a): Money => $sum->plus($a->amount), Money::zero($currency));

        return new PromotionQuote($applied, $discount, $code, $codeError);
    }

    /**
     * @param  list<AppliedPromotion>  $eligible
     * @return list<AppliedPromotion>
     */
    private function choose(array $eligible, ?Promotion $codePromotion): array
    {
        $byPriority = function (AppliedPromotion $a, AppliedPromotion $b): int {
            return [$b->promotion->priority, $b->amount->minor, $a->promotion->id] <=> [$a->promotion->priority, $a->amount->minor, $b->promotion->id];
        };

        $automatic = array_values(array_filter($eligible, fn (AppliedPromotion $a): bool => $a->promotion->isAutomatic()));
        $stackable = array_values(array_filter($automatic, fn (AppliedPromotion $a): bool => $a->promotion->is_stackable));
        usort($stackable, $byPriority);

        if ($codePromotion !== null) {
            $code = array_values(array_filter($eligible, fn (AppliedPromotion $a): bool => $a->promotion->id === $codePromotion->id));

            return $codePromotion->is_stackable ? [...$code, ...$stackable] : $code;
        }

        $single = array_values(array_filter($automatic, fn (AppliedPromotion $a): bool => ! $a->promotion->is_stackable));
        usort($single, $byPriority);
        $best = $single[0] ?? null;

        $stackTotal = array_reduce($stackable, fn (int $sum, AppliedPromotion $a): int => $sum + $a->amount->minor, 0);

        if ($best !== null && $best->amount->minor >= $stackTotal) {
            return [$best];
        }

        return $stackable;
    }

    private function ineligibility(Promotion $promotion, PromotionContext $context, bool $locking): ?string
    {
        if (! $promotion->appliesToChannel($context->channel)) {
            return 'Mã này không áp dụng cho loại đơn này.';
        }

        if ($promotion->min_subtotal !== null && Money::of($promotion->min_subtotal, $context->subtotal->currency)->greaterThan($context->subtotal)) {
            return 'Đơn cần tối thiểu '.Money::of($promotion->min_subtotal)->format().' để dùng mã này.';
        }

        if ($promotion->usage_limit !== null && $promotion->used_count >= $promotion->usage_limit) {
            return 'Mã đã hết lượt sử dụng.';
        }

        if ($promotion->per_customer_limit !== null) {
            if ($context->customerKey === null) {
                return $context->channel === PromotionChannel::Pos
                    ? 'Nhập số điện thoại khách (hoặc chọn lưu trú) để dùng mã này.'
                    : 'Vui lòng đăng nhập hoặc nhập số điện thoại để dùng mã này.';
            }

            // A locking read: under REPEATABLE READ a plain read could miss a use committed while we waited for the lock.
            $used = PromotionRedemption::query()
                ->where('promotion_id', $promotion->id)
                ->where('customer_key', $context->customerKey)
                ->where('status', RedemptionStatus::Applied)
                ->when($locking, fn ($q) => $q->sharedLock())
                ->count();

            if ($used >= $promotion->per_customer_limit) {
                return 'Bạn đã dùng hết lượt cho mã này.';
            }
        }

        return null;
    }

    /** Discount before capping by what is left of the order. Null/zero when nothing in the order is targeted. */
    private function discountFor(Promotion $promotion, PromotionContext $context): ?Money
    {
        $currency = $context->subtotal->currency;
        $base = $context->subtotal;

        if ($promotion->hasItemTargets()) {
            $types = array_map('intval', $promotion->accommodation_type_ids ?? []);
            $categories = array_map('intval', $promotion->menu_category_ids ?? []);
            $products = array_map('intval', $promotion->product_ids ?? []);

            $base = Money::zero($currency);
            foreach ($context->lines as $line) {
                $matches = ($line->accommodationTypeId !== null && in_array($line->accommodationTypeId, $types, true))
                    || ($line->productId !== null && in_array($line->productId, $products, true))
                    || ($line->menuCategoryId !== null && in_array($line->menuCategoryId, $categories, true));

                if ($matches) {
                    $base = $base->plus($line->amount);
                }
            }
        }

        if ($base->isZero()) {
            return null;
        }

        if ($promotion->discount_type === DiscountType::Percent) {
            $hundredthsOfPercent = Money::of($promotion->discount_value)->minor; // 12.5% → 1250
            $minor = intdiv($base->minor * $hundredthsOfPercent, 10000);
            $amount = Money::ofMinor(intdiv($minor, 100) * 100, $currency); // whole đồng, rounded down

            if ($promotion->max_discount !== null) {
                $cap = Money::of($promotion->max_discount, $currency);
                $amount = $amount->greaterThan($cap) ? $cap : $amount;
            }
        } else {
            $amount = Money::of($promotion->discount_value, $currency);
        }

        return $amount->greaterThan($base) ? $base : $amount;
    }

    private function whyCodeIsNotLive(string $code, PromotionContext $context): string
    {
        $promotion = Promotion::query()->where('code', $code)->first();
        $now = now();

        return match (true) {
            $promotion === null => 'Mã giảm giá không tồn tại.',
            ! $promotion->is_active => 'Mã giảm giá không còn hiệu lực.',
            $promotion->branch_id !== null && $promotion->branch_id !== $context->branchId => 'Mã này không áp dụng tại điểm đến này.',
            $promotion->starts_at !== null && $promotion->starts_at->gt($now) => 'Mã có hiệu lực từ '.$promotion->starts_at->timezone(config('campe.display_timezone'))->format('H:i d/m/Y').'.',
            default => 'Mã giảm giá đã hết hạn.',
        };
    }
}
