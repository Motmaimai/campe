<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Branch\AmenityScope;
use Database\Factories\AmenityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['name', 'slug', 'icon', 'scope'])]
class Amenity extends Model
{
    /** @use HasFactory<AmenityFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['scope' => AmenityScope::class];
    }

    /** @return BelongsToMany<Branch, $this> */
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class);
    }

    public function scopeForBranches(Builder $query): void
    {
        $query->whereIn('scope', AmenityScope::forBranch());
    }

    public function scopeForAccommodation(Builder $query): void
    {
        $query->whereIn('scope', AmenityScope::forAccommodation());
    }
}
