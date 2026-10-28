<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Experience\SceneEnvironment;
use App\Enums\Experience\SceneStatus;
use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

#[Fillable([
    'status', 'is_demonstration', 'environment', 'model_path', 'model_attribution',
    'camera_x', 'camera_y', 'camera_z',
])]
class BranchScene extends Model
{
    use BelongsToBranch;

    protected function casts(): array
    {
        return [
            'status' => SceneStatus::class,
            'environment' => SceneEnvironment::class,
            'is_demonstration' => 'boolean',
            'camera_x' => 'float',
            'camera_y' => 'float',
            'camera_z' => 'float',
        ];
    }

    /** @return HasMany<SceneHotspot, $this> */
    public function hotspots(): HasMany
    {
        return $this->hasMany(SceneHotspot::class)->orderBy('sort_order');
    }

    public function modelUrl(): ?string
    {
        return $this->model_path ? Storage::disk('public')->url($this->model_path) : null;
    }
}
