<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Staff\CommissionSource;
use App\Enums\Staff\CommissionStatus;
use App\Enums\Staff\ReferralChannel;
use App\Models\Concerns\BelongsToBranch;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Referral commission on one booking. Status and amounts change only through ReferralService. */
class Commission extends Model
{
    use BelongsToBranch;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'status' => CommissionStatus::class,
            'source' => CommissionSource::class,
            'channel' => ReferralChannel::class,
            'decided_at' => 'datetime',
            'paid_at' => 'datetime',
            'base_amount' => 'decimal:2',
            'rate' => 'decimal:2',
            'amount' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Reservation, $this> */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /** @return BelongsTo<ReferralLink, $this> */
    public function referralLink(): BelongsTo
    {
        return $this->belongsTo(ReferralLink::class);
    }

    public function amountMoney(): Money
    {
        return Money::of((string) $this->amount);
    }

    public function baseMoney(): Money
    {
        return Money::of((string) $this->base_amount);
    }
}
