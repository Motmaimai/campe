<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\User\SocialProvider;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A link between a customer and an external identity; written only by SocialLoginService. */
#[Fillable(['provider', 'provider_user_id', 'email', 'last_login_at'])]
class SocialAccount extends Model
{
    protected function casts(): array
    {
        return [
            'provider' => SocialProvider::class,
            'last_login_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
