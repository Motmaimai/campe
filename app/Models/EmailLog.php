<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Email\EmailStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** One email delivery (queued → sent / failed). Written only by EmailService and its job. */
class EmailLog extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'status' => EmailStatus::class,
            'context' => 'array',
            'is_test' => 'boolean',
            'attempts' => 'integer',
            'sent_at' => 'immutable_datetime',
        ];
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** Super Admins see every log; Branch Admins only their branches'. */
    public function scopeForUserScope(Builder $query, User $user): void
    {
        if (! $user->isSuperAdmin()) {
            $query->whereIn('branch_id', $user->accessibleBranchIds());
        }
    }
}
