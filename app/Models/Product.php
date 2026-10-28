<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * branch_id = null → shared catalog product (Super Admin only).
 * branch_id set    → exclusive to that branch (its Branch Admin may manage it).
 * branch_id is not fillable; MenuService assigns it after authorization.
 */
#[Fillable(['menu_category_id', 'name', 'slug', 'description', 'image_path', 'is_active', 'sort_order'])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return BelongsTo<MenuCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(MenuCategory::class, 'menu_category_id');
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return HasMany<ProductVariant, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('sort_order');
    }

    /** @return HasMany<ModifierGroup, $this> */
    public function modifierGroups(): HasMany
    {
        return $this->hasMany(ModifierGroup::class)->orderBy('sort_order');
    }

    /** @return HasMany<BranchMenuItem, $this> */
    public function menuItems(): HasMany
    {
        return $this->hasMany(BranchMenuItem::class);
    }

    public function isShared(): bool
    {
        return $this->branch_id === null;
    }

    public function imageUrl(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }

    /**
     * Shared products are visible to every admin; exclusive products only within branch scope.
     */
    public function scopeForUserScope(Builder $query, User $user): void
    {
        if (! $user->isSuperAdmin()) {
            $query->where(fn (Builder $q) => $q->whereNull('branch_id')->orWhereIn('branch_id', $user->accessibleBranchIds()));
        }
    }
}
