<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Handover\HandoverStatus;
use App\Enums\Handover\HandoverType;
use App\Enums\Handover\SignerRole;
use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A room handover document (check-in or check-out). Created and changed only
 * by HandoverService; frozen (document_hash) once sent for signature.
 */
class RoomHandover extends Model
{
    use BelongsToBranch;

    protected $guarded = ['*'];

    protected $hidden = ['signing_token_hash'];

    protected function casts(): array
    {
        return [
            'type' => HandoverType::class,
            'status' => HandoverStatus::class,
            'customer_refused' => 'boolean',
            'customer_absent' => 'boolean',
            'signing_expires_at' => 'immutable_datetime',
            'locked_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /** @return BelongsTo<Reservation, $this> */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /** @return HasMany<RoomHandoverItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(RoomHandoverItem::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @return HasMany<RoomHandoverSignature, $this> */
    public function signatures(): HasMany
    {
        return $this->hasMany(RoomHandoverSignature::class);
    }

    /** @return HasMany<RoomInspectionIncident, $this> */
    public function incidents(): HasMany
    {
        return $this->hasMany(RoomInspectionIncident::class);
    }

    /** @return BelongsTo<RoomHandover, $this> */
    public function checkInHandover(): BelongsTo
    {
        return $this->belongsTo(self::class, 'check_in_handover_id');
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function signatureFor(SignerRole $role): ?RoomHandoverSignature
    {
        return $this->signatures->firstWhere('signer_role', $role);
    }

    public function isEditable(): bool
    {
        return $this->status === HandoverStatus::Draft;
    }
}
