<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Enums\Inventory\MovementKind;
use App\Models\Branch;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Read models of the ingredient stock screen: stock rows with a business
 * status, the KPI strip, and the products whose sizes need a recipe. Reads
 * only; every write goes through FoodInventory.
 */
final class InventoryOverview
{
    public const STATUS_NEGATIVE = 'negative';

    public const STATUS_OUT = 'out';

    public const STATUS_LOW = 'low';

    public const STATUS_OK = 'ok';

    public function __construct(private readonly FoodInventory $inventory) {}

    /**
     * Every tracked ingredient with this branch's balance (zero when never
     * received), today's stocktake flag and a status.
     *
     * @return Collection<int, object>
     */
    public function stock(User $user, Branch $branch): Collection
    {
        $this->inventory->authorize($user, $branch);
        [$start, $end] = $branch->todayUtcRange();
        $checked = DB::table('food_movements')->where('branch_id', $branch->id)
            ->where('kind', MovementKind::Stocktake->value)->where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->distinct()->pluck('ingredient_id')->flip();

        return DB::table('food_ingredients as i')
            ->leftJoin('food_balances as b', fn ($join) => $join->on('b.ingredient_id', '=', 'i.id')->where('b.branch_id', $branch->id))
            ->where('i.tracked', true)->orderBy('i.name')
            ->get(['i.id as ingredient_id', 'i.code', 'i.name', 'i.unit', 'b.on_hand', 'b.reserved', 'b.value', 'b.avg_cost', 'b.min_level'])
            ->map(function (object $row) use ($checked): object {
                $row->on_hand = (string) ($row->on_hand ?? '0');
                $row->reserved = (string) ($row->reserved ?? '0');
                $row->value = (string) ($row->value ?? '0');
                $row->avg_cost = (string) ($row->avg_cost ?? '0');
                $available = BigDecimal::of($row->on_hand)->minus($row->reserved);
                $row->available = (string) $available;
                $row->checked = $checked->has($row->ingredient_id);
                $row->status = match (true) {
                    BigDecimal::of($row->on_hand)->isNegative() => self::STATUS_NEGATIVE,
                    ! $available->isPositive() => self::STATUS_OUT,
                    $row->min_level !== null && $available->isLessThanOrEqualTo((string) $row->min_level) => self::STATUS_LOW,
                    default => self::STATUS_OK,
                };

                return $row;
            });
    }

    /** @return array{tracked: int, low: int, out: int, negative: int, unchecked: int, value: string, missing: int} */
    public function kpis(Branch $branch, Collection $stock): array
    {
        return [
            'tracked' => $stock->count(),
            'low' => $stock->where('status', self::STATUS_LOW)->count(),
            'out' => $stock->whereIn('status', [self::STATUS_OUT, self::STATUS_NEGATIVE])->count(),
            'negative' => $stock->where('status', self::STATUS_NEGATIVE)->count(),
            'unchecked' => $stock->where('checked', false)->count(),
            'value' => (string) $stock->reduce(fn (BigDecimal $sum, object $row) => $sum->plus($row->value), BigDecimal::zero()),
            'missing' => $this->sellableSizes($branch)
                ->whereNotExists(fn (Builder $recipe) => $recipe->selectRaw('1')->from('food_recipe_versions as f')
                    ->where('f.branch_id', $branch->id)->whereColumn('f.variant_id', 'v.id')
                    ->where('f.enabled', true)->whereNull('f.archived_at'))
                ->count(),
        ];
    }

    /**
     * Products sold at the branch with each active size and whether it has
     * an applied recipe, for the recipe editor's list.
     *
     * @return Collection<int, array{id: int, name: string, sizes: Collection, covered: int, total: int}>
     */
    public function recipeCoverage(User $user, Branch $branch, string $search = '', bool $missingOnly = false): Collection
    {
        $this->inventory->authorize($user, $branch);
        $applied = DB::table('food_recipe_versions')->where('branch_id', $branch->id)->where('enabled', true)
            ->whereNull('archived_at')->distinct()->pluck('variant_id')->flip();

        return $this->sellableSizes($branch)
            ->when(trim($search) !== '', fn (Builder $query) => $query->where('p.name', 'like', '%'.trim($search).'%'))
            ->orderBy('p.name')->orderBy('v.sort_order')->orderBy('v.id')
            ->get(['p.id as product_id', 'p.name as product_name', 'v.id', 'v.name', 'v.sku', 'v.price'])
            ->groupBy('product_id')
            ->map(function (Collection $sizes) use ($applied): array {
                $sizes = $sizes->map(function (object $size) use ($applied): object {
                    $size->has_recipe = $applied->has($size->id);

                    return $size;
                })->values();

                return [
                    'id' => (int) $sizes->first()->product_id, 'name' => $sizes->first()->product_name, 'sizes' => $sizes,
                    'covered' => $sizes->where('has_recipe', true)->count(), 'total' => $sizes->count(),
                ];
            })
            ->when($missingOnly, fn (Collection $products) => $products->filter(fn (array $product) => $product['covered'] < $product['total']))
            ->values();
    }

    /** Average cost per base unit of each ingredient at the branch. @return array<int, string> */
    public function unitCosts(Branch $branch): array
    {
        return DB::table('food_balances')->where('branch_id', $branch->id)->pluck('avg_cost', 'ingredient_id')
            ->map(fn ($cost) => (string) $cost)->all();
    }

    /** @return array<int, string> ingredient id => "Name (unit)" */
    public function ingredientOptions(): array
    {
        return DB::table('food_ingredients')->orderBy('name')->get(['id', 'name', 'unit'])
            ->mapWithKeys(fn (object $row) => [(int) $row->id => $row->name.' ('.$row->unit.')'])->all();
    }

    /** @return array<int, object{id: int, name: string, unit: string, tracked: bool}> */
    public function ingredients(): array
    {
        return DB::table('food_ingredients')->get(['id', 'name', 'unit', 'tracked'])->keyBy('id')->all();
    }

    /** @return array<int, string> option id => "Group · Option" */
    public function productOptions(int $product): array
    {
        return DB::table('modifier_options as o')->join('modifier_groups as g', 'g.id', '=', 'o.modifier_group_id')
            ->where('g.product_id', $product)->orderBy('g.sort_order')->orderBy('o.sort_order')
            ->get(['o.id', 'o.name', 'g.name as group_name'])
            ->mapWithKeys(fn (object $row) => [(int) $row->id => $row->group_name.' · '.$row->name])->all();
    }

    /** Live recipe versions per size, newest first. @param list<int> $variants */
    public function versions(Branch $branch, array $variants): Collection
    {
        return DB::table('food_recipe_versions as f')->leftJoin('users as u', 'u.id', '=', 'f.published_by')
            ->where('f.branch_id', $branch->id)->whereIn('f.variant_id', $variants)->whereNull('f.archived_at')
            ->orderByDesc('f.version')->get(['f.id', 'f.variant_id', 'f.version', 'f.enabled', 'f.published_at', 'f.lines', 'u.name as author'])
            ->groupBy('variant_id');
    }

    /** Active sizes of active products currently on the branch menu. */
    private function sellableSizes(Branch $branch): Builder
    {
        return DB::table('branch_menu_items as m')
            ->join('products as p', 'p.id', '=', 'm.product_id')
            ->join('product_variants as v', 'v.product_id', '=', 'p.id')
            ->where('m.branch_id', $branch->id)->where('m.is_available', true)
            ->where('p.is_active', true)->where('v.is_active', true)
            ->where(fn (Builder $query) => $query->whereNull('p.branch_id')->orWhere('p.branch_id', $branch->id));
    }
}
