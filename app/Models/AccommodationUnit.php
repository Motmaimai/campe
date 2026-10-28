<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Accommodation\AccommodationUnitStatus;
use Database\Factories\AccommodationUnitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['accommodation_type_id', 'code', 'name', 'status', 'notes'])]
class AccommodationUnit extends Model
{
    /** @use HasFactory<AccommodationUnitFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['status' => AccommodationUnitStatus::class];
    }

    /** @return BelongsTo<AccommodationType, $this> */
    public function accommodationType(): BelongsTo
    {
        return $this->belongsTo(AccommodationType::class);
    }

    /** @return BelongsToMany<Reservation, $this> */
    public function reservations(): BelongsToMany
    {
        return $this->belongsToMany(Reservation::class, 'reservation_units')->withTimestamps();
    }

    public function scopeForUserScope(Builder $query, User $user): void
    {
        if (! $user->isSuperAdmin()) {
            $query->whereHas('accommodationType', fn (Builder $q) => $q->whereIn('branch_id', $user->accessibleBranchIds()));
        }
    }
}
