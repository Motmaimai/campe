<?php

declare(strict_types=1);

namespace App\Services\Order;

use App\Data\CartLine;
use App\Data\PricedCart;
use App\Data\PricedLine;
use App\Enums\Menu\ModifierSelection;
use App\Models\Branch;
use App\Models\BranchMenuItem;
use App\Models\ModifierGroup;
use App\Models\ModifierOption;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * Prices a cart from current database values. Lines that reference anything
 * unavailable, inactive, foreign to the branch or invalid are reported as
 * problems instead of being priced.
 *
 * unit price = variant price + Σ selected option deltas; line = unit × quantity.
 * Menu prices are VAT-inclusive; includedTax only splits out the tax portion.
 */
final class OrderPricingService
{
    /** @param list<CartLine> $lines */
    public function price(Branch $branch, array $lines): PricedCart
    {
        $currency = (string) config('campe.currency');
        $menu = $this->loadMenu($branch, array_map(fn (CartLine $l): int => $l->productId, $lines));

        $priced = [];
        $problems = [];
        $subtotal = Money::zero($currency);

        foreach ($lines as $line) {
            $result = $this->priceLine($menu, $line, $currency);

            if (is_string($result)) {
                $problems[$line->id] = $result;

                continue;
            }

            $priced[] = $result;
            $subtotal = $subtotal->plus($result->lineTotal);
        }

        $discount = Money::zero($currency);
        $total = $subtotal->minus($discount);
        $pct = (int) config('campe.orders.included_tax_percent');
        $includedTax = Money::ofMinor($pct > 0 ? intdiv($total->minor * $pct, 100 + $pct) : 0, $currency);

        return new PricedCart($priced, $problems, $subtotal, $discount, $includedTax, $total);
    }

    /** @param Collection<int, BranchMenuItem> $menu keyed by product id */
    private function priceLine(Collection $menu, CartLine $line, string $currency): PricedLine|string
    {
        $item = $menu->get($line->productId);

        if ($item === null || ! $item->is_available || ! $item->product->is_active || ! $item->product->category?->is_active) {
            return 'This item is no longer available.';
        }

        $product = $item->product;
        $variant = $product->variants->firstWhere('id', $line->variantId);

        if ($variant === null || ! $variant->is_active) {
            return 'The selected size/option is no longer available.';
        }

        if ($line->quantity < 1 || $line->quantity > (int) config('campe.orders.max_line_quantity')) {
            return 'Invalid quantity.';
        }

        /** @var Collection<int, ModifierOption> $allOptions */
        $allOptions = $product->modifierGroups->flatMap(fn (ModifierGroup $g) => $g->options)->keyBy('id');
        $selected = collect($line->optionIds)->map(fn (int $id) => $allOptions->get($id));

        if ($selected->contains(null) || $selected->contains(fn (ModifierOption $o): bool => ! $o->is_active)) {
            return 'One of the selected extras is no longer available.';
        }

        foreach ($product->modifierGroups as $group) {
            $count = $selected->where('modifier_group_id', $group->id)->count();

            if ($group->is_required && $count === 0) {
                return "Please choose {$group->name}.";
            }

            if ($group->selection === ModifierSelection::Single && $count > 1) {
                return "Choose only one {$group->name}.";
            }

            if ($group->max_selections !== null && $count > $group->max_selections) {
                return "Choose at most {$group->max_selections} for {$group->name}.";
            }
        }

        $unit = $selected->reduce(
            fn (Money $carry, ModifierOption $o): Money => $carry->plus(Money::of($o->price_delta, $currency)),
            Money::of($variant->price, $currency),
        );

        if ($unit->isNegative()) {
            return 'This item cannot be priced. Please contact the branch.';
        }

        return new PricedLine($line, $product, $variant, $selected->values(), $unit, $unit->times($line->quantity));
    }

    /**
     * @param  list<int>  $productIds
     * @return Collection<int, BranchMenuItem>
     */
    private function loadMenu(Branch $branch, array $productIds): Collection
    {
        if ($productIds === []) {
            return collect();
        }

        return BranchMenuItem::query()
            ->where('branch_id', $branch->id)
            ->whereIn('product_id', array_unique($productIds))
            ->whereHas('product', fn ($q) => $q->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $branch->id)))
            ->with(['product.category', 'product.variants', 'product.modifierGroups.options'])
            ->get()
            ->keyBy('product_id');
    }
}
