<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Menu\ModifierSelection;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['product_id', 'name', 'selection', 'is_required', 'max_selections', 'sort_order'])]
class ModifierGroup extends Model
{
    protected function casts(): array
    {
        return [
            'selection' => ModifierSelection::class,
            'is_required' => 'boolean',
            'max_selections' => 'integer',
        ];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return HasMany<ModifierOption, $this> */
    public function options(): HasMany
    {
        return $this->hasMany(ModifierOption::class)->orderBy('sort_order');
    }
}
