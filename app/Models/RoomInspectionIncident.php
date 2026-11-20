<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Handover\IncidentKind;
use App\Enums\Handover\IncidentStatus;
use App\Enums\Handover\ItemCondition;
use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Missing/damaged finding. Resolved by someone with handover.resolve; never charged automatically. */
class RoomInspectionIncident extends Model
{
    use BelongsToBranch;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'kind' => IncidentKind::class,
            'status' => IncidentStatus::class,
            'before_condition' => ItemCondition::class,
            'after_condition' => ItemCondition::class,
            'photo_paths' => 'array',
            'after_checkout' => 'boolean',
            'charge_amount' => 'decimal:2',
            'resolved_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Reservation, $this> */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /** @return BelongsTo<RoomHandover, $this> */
    public function handover(): BelongsTo
    {
        return $this->belongsTo(RoomHandover::class, 'room_handover_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reportedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }
}
