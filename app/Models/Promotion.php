<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Promotion\DiscountType;
use App\Enums\Promotion\PromotionChannel;
use App\Enums\Promotion\PromotionState;
use App\Enums\Promotion\RedemptionStatus;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A promotion: automatic (no code) or a code typed by the customer. Platform-wide
 * when branch_id is NULL. Written only through PromotionService; `used_count`
 * changes only under a row lock there.
 */
class Promotion extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'discount_type' => DiscountType::class,
            'discount_value' => 'decimal:2',
            'max_discount' => 'decimal:2',
            'min_subtotal' => 'decimal:2',
            'channels' => 'array',
            'accommodation_type_ids' => 'array',
            'menu_category_ids' => 'array',
            'product_ids' => 'array',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'usage_limit' => 'integer',
            'per_customer_limit' => 'integer',
            'used_count' => 'integer',
            'is_stackable' => 'boolean',
            'priority' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return HasMany<PromotionRedemption, $this> */
    public function redemptions(): HasMany
    {
        return $this->hasMany(PromotionRedemption::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Branch users see their branches' promotions and the platform-wide ones
     * (read-only for them, see PromotionPolicy).
     */
    public function scopeForUserScope(Builder $query, User $user): void
    {
        if ($user->isSuperAdmin()) {
            return;
        }

        $query->where(fn (Builder $q) => $q->whereNull($q->qualifyColumn('branch_id'))
            ->orWhereIn($q->qualifyColumn('branch_id'), $user->accessibleBranchIds()));
    }

    /** Active, inside the window, for this branch (or platform-wide). Usage limits are checked under lock. */
    public function scopeCandidatesFor(Builder $query, int $branchId, CarbonInterface $at): void
    {
        $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('branch_id')->orWhere('branch_id', $branchId))
            ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $at))
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $at));
    }

    public function isAutomatic(): bool
    {
        return $this->code === null;
    }

    public function appliesToChannel(PromotionChannel $channel): bool
    {
        return in_array($channel->value, $this->channels ?? [], true);
    }

    public function hasItemTargets(): bool
    {
        return filled($this->accommodation_type_ids) || filled($this->menu_category_ids) || filled($this->product_ids);
    }

    public function state(?CarbonInterface $at = null): PromotionState
    {
        $at ??= now();

        return match (true) {
            ! $this->is_active => PromotionState::Paused,
            $this->ends_at !== null && $this->ends_at->lte($at) => PromotionState::Ended,
            $this->starts_at !== null && $this->starts_at->gt($at) => PromotionState::Scheduled,
            $this->usage_limit !== null && $this->used_count >= $this->usage_limit => PromotionState::Exhausted,
            default => PromotionState::Running,
        };
    }

    /** Short human description: "Giảm 10% (tối đa 200.000 ₫)" / "Giảm 50.000 ₫". */
    public function benefitLabel(): string
    {
        if ($this->discount_type === DiscountType::Percent) {
            $pct = rtrim(rtrim((string) $this->discount_value, '0'), '.');

            return $this->max_discount !== null
                ? "Giảm {$pct}% (tối đa ".Money::of($this->max_discount)->format().')'
                : "Giảm {$pct}%";
        }

        return 'Giảm '.Money::of($this->discount_value)->format();
    }

    public function appliedRedemptionsCount(): int
    {
        return $this->redemptions()->where('status', RedemptionStatus::Applied)->count();
    }
}
