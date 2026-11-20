<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Checklist of items to inspect for an accommodation type, or one specific unit (which wins). */
class InventoryTemplate extends Model
{
    use BelongsToBranch;

    protected $fillable = ['branch_id', 'accommodation_type_id', 'accommodation_unit_id', 'name', 'terms', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return HasMany<InventoryTemplateItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(InventoryTemplateItem::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @return BelongsTo<AccommodationType, $this> */
    public function accommodationType(): BelongsTo
    {
        return $this->belongsTo(AccommodationType::class);
    }

    /** @return BelongsTo<AccommodationUnit, $this> */
    public function accommodationUnit(): BelongsTo
    {
        return $this->belongsTo(AccommodationUnit::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
