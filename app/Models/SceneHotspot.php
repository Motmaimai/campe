<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Experience\HotspotKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'kind', 'label', 'description', 'position_x', 'position_y', 'position_z',
    'accommodation_type_id', 'accommodation_unit_id', 'sort_order',
])]
class SceneHotspot extends Model
{
    protected function casts(): array
    {
        return [
            'kind' => HotspotKind::class,
            'position_x' => 'float',
            'position_y' => 'float',
            'position_z' => 'float',
        ];
    }

    /** @return BelongsTo<BranchScene, $this> */
    public function scene(): BelongsTo
    {
        return $this->belongsTo(BranchScene::class, 'branch_scene_id');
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
}
