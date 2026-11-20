<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Handover\SignatureMethod;
use App\Enums\Handover\SignerRole;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Evidence of one signer accepting one exact document version (document_hash). Never updated. */
class RoomHandoverSignature extends Model
{
    protected $guarded = ['*'];

    protected $hidden = ['signature_path', 'ip_address', 'user_agent'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Signatures are immutable.'));
        static::deleting(fn () => throw new \LogicException('Signatures are immutable.'));
    }

    protected function casts(): array
    {
        return [
            'signer_role' => SignerRole::class,
            'method' => SignatureMethod::class,
            'signed_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<RoomHandover, $this> */
    public function handover(): BelongsTo
    {
        return $this->belongsTo(RoomHandover::class, 'room_handover_id');
    }
}
