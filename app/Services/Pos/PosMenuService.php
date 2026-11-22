<?php

declare(strict_types=1);

namespace App\Services\Pos;

use App\Enums\Menu\ModifierSelection;
use App\Models\Branch;
use App\Models\BranchMenuItem;
use App\Models\ModifierGroup;
use App\Models\ModifierOption;
use App\Models\ProductVariant;
use App\Services\Inventory\FoodInventory;
use App\Services\Menu\MenuService;
use App\Support\Money;
use Illuminate\Support\Facades\Cache;

/**
 * The branch menu shaped for the POS screen, cached per branch as plain
 * arrays. Any change to products, variants, options, categories or a
 * branch's menu bumps the version (see AppServiceProvider), so a cached menu
 * never outlives a price or availability change. Prices shown here are for
 * display only: checkout always reprices through OrderPricingService.
 */
final class PosMenuService
{
    private const VERSION_KEY = 'pos-menu-version';

    public function __construct(private readonly MenuService $menus, private readonly FoodInventory $inventory) {}

    /**
     * @return array{categories: list<array{id: int, name: string}>, products: list<array<string, mixed>>}
     */
    public function catalog(Branch $branch): array
    {
        $version = (int) Cache::get(self::VERSION_KEY, 1);

        $catalog = Cache::remember("pos-menu:{$branch->id}:v{$version}", now()->addMinutes(30), fn (): array => $this->build($branch));
        $variants = array_merge(...array_map(fn (array $product) => array_column($product['variants'], 'id'), $catalog['products']));
        $available = $this->inventory->availability($branch->id, $variants);
        foreach ($catalog['products'] as &$product) {
            $sellable = array_values(array_filter($product['variants'], fn (array $variant) => $available[$variant['id']] ?? true));
            if ($sellable === []) {
                $product['available'] = false;

                continue;
            }
            $product['variants'] = $sellable;
            $default = collect($sellable)->firstWhere('id', $product['default_variant_id']) ?? $sellable[0];
            $product['default_variant_id'] = $default['id'];
            $product['price'] = $default['price'];
        }

        return $catalog;
    }

    public static function flush(): void
    {
        Cache::forever(self::VERSION_KEY, (int) Cache::get(self::VERSION_KEY, 1) + 1);
    }

    /** Whole đồng for the screen (VND has no subunit in practice; Money keeps 2 decimals). */
    private static function dong(string $amount): int
    {
        return intdiv(Money::of($amount)->minor, 100);
    }

    /** @return array{categories: list<array{id: int, name: string}>, products: list<array<string, mixed>>} */
    private function build(Branch $branch): array
    {
        $categories = [];
        $products = [];

        foreach ($this->menus->menuFor($branch, inventoryAvailability: false) as $group) {
            $categories[] = ['id' => (int) $group['category']->id, 'name' => (string) $group['category']->name];

            /** @var BranchMenuItem $item */
            foreach ($group['items'] as $item) {
                $product = $item->product;
                $variants = $product->variants->sortBy('sort_order')->values();
                $default = $variants->firstWhere('is_default', true) ?? $variants->first();
                $groups = $product->modifierGroups->sortBy('sort_order')->filter(fn (ModifierGroup $g) => $g->options->isNotEmpty())->values();

                $products[] = [
                    'id' => (int) $product->id,
                    'category_id' => (int) $product->menu_category_id,
                    'name' => (string) $product->name,
                    'image' => $product->imageUrl(),
                    'available' => (bool) $item->is_available,
                    'price' => self::dong((string) $default->price),
                    'default_variant_id' => (int) $default->id,
                    'quick_add' => $variants->count() === 1 && $groups->every(fn (ModifierGroup $g) => ! $g->is_required),
                    'variants' => $variants->map(fn (ProductVariant $v) => [
                        'id' => (int) $v->id,
                        'name' => (string) $v->name,
                        'price' => self::dong((string) $v->price),
                    ])->all(),
                    'groups' => $groups->map(fn (ModifierGroup $g) => [
                        'id' => (int) $g->id,
                        'name' => (string) $g->name,
                        'required' => (bool) $g->is_required,
                        'single' => $g->selection === ModifierSelection::Single,
                        'max' => $g->selection === ModifierSelection::Single ? 1 : ($g->max_selections ?: null),
                        'options' => $g->options->sortBy('sort_order')->map(fn (ModifierOption $o) => [
                            'id' => (int) $o->id,
                            'name' => (string) $o->name,
                            'delta' => self::dong((string) $o->price_delta),
                        ])->values()->all(),
                    ])->all(),
                ];
            }
        }

        return ['categories' => $categories, 'products' => $products];
    }
}
