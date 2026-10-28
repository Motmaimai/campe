<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Accommodation\AccommodationKind;
use App\Enums\Accommodation\AccommodationStatus;
use App\Enums\Accommodation\AccommodationUnitStatus;
use App\Models\Concerns\BelongsToBranch;
use Database\Factories\AccommodationTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'branch_id', 'name', 'slug', 'kind', 'status', 'description', 'max_guests',
    'bed_configuration', 'size_sqm', 'base_price', 'cover_image_path', 'sort_order',
])]
class AccommodationType extends Model
{
    use BelongsToBranch;

    /** @use HasFactory<AccommodationTypeFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'kind' => AccommodationKind::class,
            'status' => AccommodationStatus::class,
            'base_price' => 'decimal:2',
            'max_guests' => 'integer',
        ];
    }

    /** @return HasMany<AccommodationUnit, $this> */
    public function units(): HasMany
    {
        return $this->hasMany(AccommodationUnit::class)->orderBy('code');
    }

    /** @return HasMany<AccommodationUnit, $this> */
    public function sellableUnits(): HasMany
    {
        return $this->hasMany(AccommodationUnit::class)->where('status', AccommodationUnitStatus::Active);
    }

    /** @return HasMany<AccommodationRate, $this> */
    public function rates(): HasMany
    {
        return $this->hasMany(AccommodationRate::class);
    }

    /** @return BelongsToMany<Amenity, $this> */
    public function amenities(): BelongsToMany
    {
        return $this->belongsToMany(Amenity::class)->orderBy('name');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('status', AccommodationStatus::Active);
    }
}
