<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Branch;
use App\Models\Order;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class InventoryHistory
{
    public function __construct(private readonly FoodInventory $inventory, private readonly OrderRecipeDetails $recipes) {}

    public function recent(User $user, Branch $branch): Collection
    {
        $this->inventory->authorize($user, $branch);
        $scope = DB::table('food_movements')->where('food_movements.branch_id', $branch->id);
        $groups = (clone $scope)->selectRaw('order_id, MAX(id) AS latest_id')
            ->groupBy('order_id')->groupByRaw('CASE WHEN order_id IS NULL THEN id ELSE NULL END')
            ->orderByDesc('latest_id')->limit(25)->get();

        $orders = Order::query()->where('branch_id', $branch->id)->whereIn('id', $groups->pluck('order_id')->filter())
            ->with('items.modifiers')->get()->keyBy('id');
        $rows = $scope->where(function ($query) use ($groups): void {
            $query->whereIn('food_movements.id', $groups->pluck('latest_id'))
                ->orWhereIn('food_movements.order_id', $groups->pluck('order_id')->filter());
        })->join('food_ingredients', 'food_ingredients.id', '=', 'food_movements.ingredient_id')
            ->get(['food_movements.*', 'food_ingredients.name', 'food_ingredients.unit']);

        $byOrder = $rows->whereNotNull('order_id')->groupBy('order_id');
        $byId = $rows->keyBy('id');

        return $groups->map(function (object $group) use ($byOrder, $byId, $orders): array {
            $movements = $group->order_id === null ? collect([$byId[$group->latest_id]]) : $byOrder[$group->order_id];

            $order = $orders->get($group->order_id);

            return [
                'order' => $order,
                'items' => $order ? $this->recipes->for($order) : collect(),
                'movements' => $movements,
                'value' => (string) $movements->reduce(fn (BigDecimal $sum, object $row) => $sum->plus((string) $row->value), BigDecimal::zero()),
            ];
        });
    }
}
