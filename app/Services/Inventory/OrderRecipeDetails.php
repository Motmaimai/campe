<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Order;
use App\Models\OrderItem;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class OrderRecipeDetails
{
    public function for(Order $order): Collection
    {
        $order->loadMissing('items.modifiers');
        $ids = $order->items->flatMap(fn (OrderItem $item) => collect($item->food_recipe_snapshot['lines'] ?? [])
            ->whereNull('name')->pluck('ingredient_id'))->unique();
        $names = $ids->isEmpty() ? collect() : DB::table('food_ingredients')->whereIn('id', $ids)->pluck('name', 'id');

        return $order->items->map(function (OrderItem $item) use ($names): array {
            $snapshot = $item->food_recipe_snapshot;
            $options = $item->modifiers->pluck('option_name', 'modifier_option_id');

            return [
                'item' => $item,
                'version' => $snapshot['version'] ?? null,
                'notes' => $snapshot['notes'] ?? null,
                'lines' => collect($snapshot['lines'] ?? [])->map(fn (array $line): array => [
                    'name' => $line['name'] ?? $names->get($line['ingredient_id'], $line['code']),
                    'unit' => $line['unit'],
                    'net' => $this->decimal(BigDecimal::of($line['net'])),
                    'total' => $this->decimal(BigDecimal::of($line['net'])->multipliedBy($item->quantity)),
                    'gross_total' => $this->decimal(BigDecimal::of($line['gross'])->multipliedBy($item->quantity)),
                    'tracked' => $line['tracked'],
                    'option' => $line['option_id'] === null ? null : $options->get($line['option_id']),
                ]),
            ];
        });
    }

    private function decimal(BigDecimal $value): string
    {
        $text = (string) $value;

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }
}
