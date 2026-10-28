<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Branch\BranchStatus;
use App\Enums\Geography\ProvinceType;
use App\Enums\Geography\Region;
use Database\Factories\ProvinceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name', 'slug', 'type', 'region', 'sort_order'])]
class Province extends Model
{
    /** @use HasFactory<ProvinceFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'type' => ProvinceType::class,
            'region' => Region::class,
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** @return HasMany<Branch, $this> */
    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    /** @return HasMany<Branch, $this> */
    public function publicBranches(): HasMany
    {
        return $this->branches()->whereIn('status', BranchStatus::publicCases());
    }
}
