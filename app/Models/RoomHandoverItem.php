<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Handover\HandoverStatus;
use App\Enums\Handover\ItemCondition;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoomHandoverItem extends Model
{
    protected $guarded = ['*'];

    /** Defence in depth: items of a frozen (sent/signed) handover can never change. */
    protected static function booted(): void
    {
        $guard = function (self $item): void {
            if (RoomHandover::query()->whereKey($item->room_handover_id)->where('status', '!=', HandoverStatus::Draft)->exists()) {
                throw new \LogicException('Room handover items are immutable once the document is locked.');
            }
        };

        static::updating($guard);
        static::deleting($guard);
    }

    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'expected_quantity' => 'integer',
            'actual_quantity' => 'integer',
            'expected_condition' => ItemCondition::class,
            'condition' => ItemCondition::class,
            'photo_paths' => 'array',
            'checked_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<RoomHandover, $this> */
    public function handover(): BelongsTo
    {
        return $this->belongsTo(RoomHandover::class, 'room_handover_id');
    }

    public function isChecked(): bool
    {
        return $this->condition !== null && ($this->actual_quantity !== null || $this->condition === ItemCondition::NotApplicable);
    }

    /** Check-out only: compared with the signed check-in values. */
    public function differs(): bool
    {
        if (! $this->isChecked() || $this->condition === ItemCondition::NotApplicable) {
            return false;
        }

        return $this->actual_quantity < $this->expected_quantity
            || ($this->condition->isProblem() && ! ($this->expected_condition?->isProblem() ?? false))
            || ($this->condition !== $this->expected_condition && $this->condition === ItemCondition::MajorDamage);
    }
}
