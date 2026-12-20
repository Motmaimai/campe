<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Staff\ReferralChannel;
use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A staff member's tracked link/code for one branch and one channel. Written only by ReferralService. */
class ReferralLink extends Model
{
    use BelongsToBranch;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'channel' => ReferralChannel::class,
            'archived_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Commission, $this> */
    public function commissions(): HasMany
    {
        return $this->hasMany(Commission::class);
    }

    public function url(): string
    {
        return route('referral.visit', $this->code);
    }

    public function isActive(): bool
    {
        return $this->archived_at === null;
    }
}
