<?php

declare(strict_types=1);

namespace App\Services\Menu;

use App\Enums\User\Permission;
use App\Exceptions\Domain\InvalidAssignment;
use App\Models\Branch;
use App\Models\BranchMenuItem;
use App\Models\MenuCategory;
use App\Models\Product;
use App\Models\User;
use App\Services\Inventory\FoodInventory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class MenuService
{
    public function __construct(private readonly FoodInventory $inventory) {}

    /**
     * Branch menu for customers: active categories → available items with active variants/options.
     *
     * @return Collection<int, array{category: MenuCategory, items: Collection<int, BranchMenuItem>}>
     */
    public function menuFor(Branch $branch, bool $inventoryAvailability = true): Collection
    {
        $items = BranchMenuItem::query()
            ->where('branch_id', $branch->id)
            ->whereHas('product', fn (Builder $q) => $q->where('is_active', true)
                ->where(fn (Builder $q) => $q->whereNull('branch_id')->orWhere('branch_id', $branch->id))
                ->whereHas('category', fn (Builder $c) => $c->where('is_active', true))
                ->whereHas('variants', fn (Builder $v) => $v->where('is_active', true)))
            ->with([
                'product.category',
                'product.variants' => fn ($q) => $q->where('is_active', true),
                'product.modifierGroups.options' => fn ($q) => $q->where('is_active', true),
            ])
            ->orderBy('sort_order')
            ->get();

        if ($inventoryAvailability) {
            $availability = $this->inventory->availability($branch->id, $items->flatMap(fn (BranchMenuItem $item) => $item->product->variants->modelKeys())->all());
            foreach ($items as $item) {
                $sellable = $item->product->variants->filter(fn ($variant) => $availability[$variant->id] ?? true)->values();
                if ($sellable->isEmpty()) {
                    $item->is_available = false;
                } else {
                    $item->product->setRelation('variants', $sellable);
                }
            }
        }

        return $items
            ->groupBy(fn (BranchMenuItem $i): int => $i->product->menu_category_id)
            ->map(fn (Collection $group) => [
                'category' => $group->first()->product->category,
                'items' => $group->sortBy(fn (BranchMenuItem $i) => [$i->sort_order, $i->product->sort_order])->values(),
            ])
            ->sortBy(fn (array $g) => [$g['category']->sort_order, $g['category']->name])
            ->values();
    }

    /**
     * Create a product. $exclusiveTo null = shared catalog (Super Admin);
     * otherwise a branch-exclusive product, added to that branch's menu.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function createProduct(User $actor, array $attributes, ?Branch $exclusiveTo): Product
    {
        $this->authorizeProductScope($actor, $exclusiveTo?->id);

        return DB::transaction(function () use ($attributes, $exclusiveTo): Product {
            $product = new Product;
            $product->fill($attributes);
            $product->branch_id = $exclusiveTo?->id;
            $product->slug = $this->uniqueSlug((string) ($attributes['slug'] ?? $attributes['name']));
            $product->save();

            if ($exclusiveTo !== null) {
                $this->attachToMenu($exclusiveTo, $product);
            }

            return $product;
        });
    }

    public function canManageProduct(User $actor, Product $product): bool
    {
        return $product->isShared()
            ? $actor->hasPermission(Permission::CatalogManage)
            : $actor->hasPermission(Permission::MenuManage) && $actor->canAccessBranch($product->branch_id);
    }

    public function addToMenu(User $actor, Branch $branch, Product $product): BranchMenuItem
    {
        $this->authorizeBranchMenu($actor, $branch);

        if ($product->branch_id !== null && $product->branch_id !== $branch->id) {
            throw new InvalidAssignment('This product is exclusive to another branch.');
        }

        return $this->attachToMenu($branch, $product);
    }

    public function setAvailability(User $actor, BranchMenuItem $item, bool $available): BranchMenuItem
    {
        $this->authorizeBranchMenu($actor, $item->branch);

        $item->is_available = $available;
        $item->save();

        return $item;
    }

    public function authorizeBranchMenu(User $actor, Branch|int|null $branch): void
    {
        if (! $actor->hasPermission(Permission::MenuManage) || ! $actor->canAccessBranch($branch)) {
            throw new AuthorizationException('You may not manage this branch menu.');
        }
    }

    private function attachToMenu(Branch $branch, Product $product): BranchMenuItem
    {
        $item = BranchMenuItem::query()->where('branch_id', $branch->id)->where('product_id', $product->id)->first();

        if ($item === null) {
            $item = new BranchMenuItem;
            $item->forceFill(['branch_id' => $branch->id, 'product_id' => $product->id, 'is_available' => true])->save();
        }

        return $item;
    }

    private function authorizeProductScope(User $actor, ?int $branchId): void
    {
        $allowed = $branchId === null
            ? $actor->hasPermission(Permission::CatalogManage)
            : $actor->hasPermission(Permission::MenuManage) && $actor->canAccessBranch($branchId);

        if (! $allowed) {
            throw new AuthorizationException('You may not create products here.');
        }
    }

    private function uniqueSlug(string $source): string
    {
        $base = Str::slug($source) ?: 'product';
        $slug = $base;
        $i = 2;

        while (Product::query()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$i}";
            $i++;
        }

        return $slug;
    }
}
