<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Handover\ItemCondition;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryTemplateItem extends Model
{
    protected $fillable = ['name', 'category', 'standard_quantity', 'unit', 'expected_condition', 'is_required', 'notes', 'reference_image_path', 'sort_order'];

    protected function casts(): array
    {
        return ['is_required' => 'boolean', 'standard_quantity' => 'integer', 'expected_condition' => ItemCondition::class];
    }

    /** @return BelongsTo<InventoryTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(InventoryTemplate::class, 'inventory_template_id');
    }
}
