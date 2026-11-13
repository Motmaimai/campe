<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Email\EmailStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** One Telegram delivery. Status values are shared with email deliveries. */
class TelegramMessage extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'status' => EmailStatus::class,
            'attempts' => 'integer',
            'sent_at' => 'immutable_datetime',
        ];
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(TelegramChannel::class, 'telegram_channel_id');
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function scopeForUserScope(Builder $query, User $user): void
    {
        if (! $user->isSuperAdmin()) {
            $query->whereIn('branch_id', $user->accessibleBranchIds());
        }
    }
}
