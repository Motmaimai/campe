<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Promotion\PromotionChannel;
use App\Enums\Promotion\RedemptionStatus;
use App\Models\Concerns\BelongsToBranch;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** One use of a promotion by a reservation or an order. Written only by PromotionService. */
class PromotionRedemption extends Model
{
    use BelongsToBranch;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'status' => RedemptionStatus::class,
            'channel' => PromotionChannel::class,
            'subtotal' => 'decimal:2',
            'amount' => 'decimal:2',
            'released_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Promotion, $this> */
    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The reservation or order that used it. */
    public function redeemable(): MorphTo
    {
        return $this->morphTo();
    }

    public function amountMoney(): Money
    {
        return Money::of($this->amount);
    }
}
