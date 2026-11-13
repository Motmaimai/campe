<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Notification\ActivityEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Written only by TelegramService. The bot token is encrypted and never serialized. */
class TelegramChannel extends Model
{
    protected $guarded = ['*'];

    protected $hidden = ['bot_token'];

    protected function casts(): array
    {
        return [
            'bot_token' => 'encrypted',
            'events' => 'array',
            'is_enabled' => 'boolean',
            'last_checked_at' => 'immutable_datetime',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(TelegramMessage::class);
    }

    public function listensTo(ActivityEvent $event): bool
    {
        return in_array($event->value, (array) $this->events, true);
    }

    /** "1234…wxyz" — enough to recognise a token, never enough to use it. */
    public function maskedToken(): string
    {
        $token = (string) $this->bot_token;

        return $token === '' ? '—' : substr($token, 0, 4).'…'.substr($token, -4);
    }

    public function scopeForUserScope(Builder $query, User $user): void
    {
        if (! $user->isSuperAdmin()) {
            $query->whereIn('branch_id', $user->accessibleBranchIds());
        }
    }
}
