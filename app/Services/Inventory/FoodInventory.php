<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Enums\Inventory\AllocationStatus;
use App\Enums\Inventory\MovementKind;
use App\Enums\Inventory\StockControlMode;
use App\Enums\Order\OrderStatus;
use App\Enums\User\Permission;
use App\Exceptions\Domain\InvalidOrder;
use App\Exceptions\Domain\MenuItemUnavailable;
use App\Models\Branch;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Ingredient stock of a branch: recipes (BOM) per size, holds and issues
 * driven by orders, receipts, waste and stocktakes. The only writer of the
 * food_* tables. See docs/inventory/05-STOCK-LEDGER.md.
 */
final class FoodInventory
{
    private const QUANTITY = '/^\d{1,12}(?:\.\d{1,6})?$/D';

    private const SIGNED_QUANTITY = '/^-?\d{1,14}(?:\.\d{1,6})?$/D';

    /** Orders that already used their ingredients: consume any hold left. */
    private const CONSUMING = [OrderStatus::Preparing, OrderStatus::Ready, OrderStatus::Completed];

    public function __construct(private readonly AuditLogger $audit) {}

    public function authorize(User $user, Branch $branch): void
    {
        if (! $user->hasPermission(Permission::FoodInventoryManage) || ! $user->canAccessBranch($branch->id)) {
            throw new AuthorizationException;
        }
    }

    public function mode(int $branch): StockControlMode
    {
        return StockControlMode::tryFrom((string) DB::table('food_inventory_settings')->where('branch_id', $branch)->value('mode'))
            ?? StockControlMode::Off;
    }

    /**
     * Switching from "off" to a deducting mode back-fills holds for orders
     * still open, from the recipe snapshot each order already carries, so
     * they are not silently left out of stock. Never blocks those orders.
     */
    public function setMode(User $user, Branch $branch, StockControlMode $mode): void
    {
        $this->authorize($user, $branch);
        DB::transaction(function () use ($user, $branch, $mode): void {
            $previous = $this->mode($branch->id);
            DB::table('food_inventory_settings')->upsert([
                ['branch_id' => $branch->id, 'mode' => $mode->value],
            ], ['branch_id'], ['mode']);

            $backfilled = 0;
            if (! $previous->deductsStock() && $mode->deductsStock()) {
                $open = Order::query()->where('branch_id', $branch->id)
                    ->whereIn('status', [OrderStatus::AwaitingPayment, OrderStatus::Pending, ...OrderStatus::openCases()])
                    ->whereNotExists(fn ($held) => $held->selectRaw('1')->from('food_order_allocations')->whereColumn('food_order_allocations.order_id', 'orders.id'))
                    ->orderBy('id')->lockForUpdate()->get();
                foreach ($open as $order) {
                    $this->hold($order, $this->snapshotRequirements($order), block: false);
                    if (in_array($order->status, self::CONSUMING, true)) {
                        $this->transition($order, $order->status, $user);
                    }
                    $backfilled++;
                }
            }

            $this->audit->log('food_inventory.mode_changed', $branch, [
                'from' => $previous->value, 'to' => $mode->value, 'backfilled_orders' => $backfilled,
            ], $user);
        });
    }

    public function createIngredient(User $user, string $code, string $name, string $unit, bool $tracked): void
    {
        $this->authorizeCatalog($user);
        if (! preg_match('/^[A-Z0-9_-]{1,40}$/D', $code)) {
            throw new InvalidOrder('Mã nguyên liệu chỉ gồm chữ in hoa, số, gạch ngang (tối đa 40 ký tự).');
        }
        $this->validateIngredient($name, $unit);

        if (! DB::table('food_ingredients')->insertOrIgnore(compact('code', 'name', 'unit', 'tracked'))) {
            throw new InvalidOrder('Mã nguyên liệu đã tồn tại.');
        }
    }

    /** The unit is the ledger's unit: it can only change before any movement. */
    public function updateIngredient(User $user, int $ingredient, string $name, string $unit, bool $tracked): void
    {
        $this->authorizeCatalog($user);
        $this->validateIngredient($name, $unit);
        DB::transaction(function () use ($user, $ingredient, $name, $unit, $tracked): void {
            $current = DB::table('food_ingredients')->where('id', $ingredient)->lockForUpdate()->first()
                ?? throw new InvalidOrder('Không tìm thấy nguyên liệu.');
            if ($current->unit !== $unit && DB::table('food_movements')->where('ingredient_id', $ingredient)->exists()) {
                throw new InvalidOrder('Nguyên liệu đã có biến động kho nên không đổi được đơn vị.');
            }
            DB::table('food_ingredients')->where('id', $ingredient)->update(compact('name', 'unit', 'tracked'));
            $this->audit->log('food_inventory.ingredient_updated', null, [
                'ingredient' => $ingredient, 'name' => $name, 'unit' => $unit, 'tracked' => $tracked,
            ], $user);
        });
    }

    public function setMinLevel(User $user, Branch $branch, int $ingredient, ?string $level): void
    {
        $this->authorize($user, $branch);
        $value = blank($level) ? null : (string) $this->positive((string) $level, allowZero: true);
        DB::transaction(function () use ($branch, $ingredient, $value): void {
            $balance = $this->balance($branch->id, $ingredient);
            DB::table('food_balances')->where('id', $balance->id)->update(['min_level' => $value]);
        });
    }

    /**
     * Saves the recipe of several sizes of one product at once. Only sizes
     * whose lines or notes changed get a new, applied version.
     *
     * @param  array<int, list<array{ingredient_id: int, net: string, yield: string, option_id?: ?int, replaces?: ?int}>>  $sizes  variant id => lines
     * @return list<int> new recipe version ids
     */
    public function publishProduct(User $user, Branch $branch, Product $product, array $sizes, ?string $notes = null): array
    {
        $this->authorize($user, $branch);

        return DB::transaction(function () use ($user, $branch, $product, $sizes, $notes): array {
            $published = [];
            foreach ($sizes as $variantId => $lines) {
                $variant = ProductVariant::query()->where('product_id', $product->id)->findOrFail($variantId);
                if ($lines === []) {
                    continue;
                }
                $current = $this->recipe($branch->id, $variant->id);
                if ($current && ($current->notes ?? null) === $notes
                    && $this->fingerprint(json_decode($current->lines, true, flags: JSON_THROW_ON_ERROR)) === $this->fingerprint($lines)) {
                    continue;
                }
                $published[] = $this->publish($user, $branch, $variant, $lines, $notes);
            }

            return $published;
        });
    }

    /** @param list<array{ingredient_id: int, net: string, yield: string, option_id?: ?int, replaces?: ?int}> $lines */
    public function publish(User $user, Branch $branch, ProductVariant $variant, array $lines, ?string $notes = null, bool $apply = true, ?int $replaces = null): int
    {
        $this->authorize($user, $branch);

        if (mb_strlen($notes ?? '') > 2000) {
            throw new InvalidOrder('Ghi chú công thức tối đa 2.000 ký tự.');
        }

        return DB::transaction(function () use ($user, $branch, $variant, $lines, $notes, $apply, $replaces): int {
            $variant = ProductVariant::query()->lockForUpdate()->findOrFail($variant->id);
            $product = $variant->product;
            $listed = DB::table('branch_menu_items')->where('branch_id', $branch->id)->where('product_id', $product->id)->exists();
            $sold = DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->where('orders.branch_id', $branch->id)->where('order_items.product_variant_id', $variant->id)->exists();
            if ((! $listed && ! $sold) || ($product->branch_id !== null && (int) $product->branch_id !== $branch->id)) {
                throw new AuthorizationException;
            }

            $optionIds = DB::table('modifier_options')->join('modifier_groups', 'modifier_groups.id', '=', 'modifier_options.modifier_group_id')
                ->where('modifier_groups.product_id', $product->id)->pluck('modifier_options.id')->map(fn ($id) => (int) $id)->all();
            $ingredients = DB::table('food_ingredients')->whereIn('id', array_column($lines, 'ingredient_id'))->get()->keyBy('id');
            $defaults = array_map('intval', array_column(array_filter($lines, fn (array $line) => ($line['option_id'] ?? null) === null), 'ingredient_id'));
            $snapshot = [];
            foreach ($lines as $line) {
                $ingredient = $ingredients->get($line['ingredient_id']);
                $option = $line['option_id'] ?? null;
                $swap = $line['replaces'] ?? null;
                $net = $this->positive((string) $line['net']);
                $yield = $this->positive((string) $line['yield']);
                if (! $ingredient || ($option !== null && ! in_array($option, $optionIds, true)) || $yield->isGreaterThan(1)) {
                    throw new InvalidOrder('Nguyên liệu, tùy chọn hoặc hao hụt khi pha không hợp lệ.');
                }
                if ($swap !== null && ($option === null || ! in_array($swap, $defaults, true))) {
                    throw new InvalidOrder('Dòng "thay thế" phải gắn với một tùy chọn và thay một nguyên liệu có trong công thức gốc.');
                }
                $snapshot[] = [
                    'ingredient_id' => (int) $ingredient->id, 'code' => $ingredient->code, 'name' => $ingredient->name, 'unit' => $ingredient->unit,
                    'tracked' => (bool) $ingredient->tracked, 'option_id' => $option, 'replaces' => $swap,
                    'net' => (string) $net, 'yield' => (string) $yield,
                    'gross' => (string) $net->dividedBy($yield, 6, RoundingMode::Ceiling),
                ];
            }
            if (! in_array(null, array_column($snapshot, 'option_id'), true)) {
                throw new InvalidOrder('Hãy nhập ít nhất một nguyên liệu dùng cho mọi ly (không gắn tùy chọn).');
            }

            $version = 1 + (int) DB::table('food_recipe_versions')->where('branch_id', $branch->id)->where('variant_id', $variant->id)->max('version');

            if ($replaces !== null) {
                $this->archiveWithinLock($branch, $variant->id, $replaces);
            }
            if ($apply) {
                $this->recipeVersions($branch->id, $variant->id)->update(['enabled' => false]);
            }

            $recipeId = (int) DB::table('food_recipe_versions')->insertGetId([
                'branch_id' => $branch->id, 'variant_id' => $variant->id, 'version' => $version,
                'lines' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'published_by' => $user->id, 'published_at' => now(),
                'notes' => $notes, 'enabled' => $apply,
            ]);
            $this->audit->log('food_inventory.recipe_published', $branch, [
                'variant' => $variant->id, 'recipe' => $recipeId, 'replaces' => $replaces, 'applied' => $apply,
            ], $user);

            return $recipeId;
        });
    }

    public function changeVersion(User $user, Branch $branch, int $variant, int $id, bool $archive): void
    {
        $this->authorize($user, $branch);
        DB::transaction(function () use ($user, $branch, $variant, $id, $archive): void {
            ProductVariant::query()->lockForUpdate()->findOrFail($variant);
            if ($archive) {
                $this->archiveWithinLock($branch, $variant, $id);
            } else {
                $versions = $this->recipeVersions($branch->id, $variant);
                abort_unless((clone $versions)->where('id', $id)->exists(), 404);
                (clone $versions)->update(['enabled' => false]);
                $versions->where('id', $id)->update(['enabled' => true]);
            }
            $this->audit->log($archive ? 'food_inventory.recipe_archived' : 'food_inventory.recipe_applied', $branch, [
                'variant' => $variant, 'recipe' => $id,
            ], $user);
        });
    }

    private function archiveWithinLock(Branch $branch, int $variant, int $id): void
    {
        if ((int) $this->recipe($branch->id, $variant)?->id === $id) {
            throw new InvalidOrder('Hãy áp dụng phiên bản khác trước khi xóa hoặc sửa phiên bản này.');
        }
        abort_unless($this->recipeVersions($branch->id, $variant)->where('id', $id)
            ->update(['enabled' => false, 'archived_at' => now()]), 404);
    }

    private function recipeVersions(int $branch, int $variant): Builder
    {
        return DB::table('food_recipe_versions')->where('branch_id', $branch)->where('variant_id', $variant)->whereNull('archived_at');
    }

    public function post(User $user, Branch $branch, int $ingredient, MovementKind $kind, string $quantity, string $value, string $reason, string $key): void
    {
        $this->authorize($user, $branch);
        if (! in_array($kind, [MovementKind::Receipt, MovementKind::Waste], true) || trim($reason) === ''
            || mb_strlen($reason) > 255 || ! preg_match('/^[a-zA-Z0-9-]{1,50}$/D', $key)
            || ! DB::table('food_ingredients')->where('id', $ingredient)->where('tracked', true)->exists()) {
            throw new InvalidOrder('Chứng từ kho không hợp lệ.');
        }
        $qty = $this->positive($quantity);
        $inputValue = $this->positive($value, allowZero: true);
        if ($kind === MovementKind::Waste && ! $inputValue->isZero()) {
            throw new InvalidOrder('Giá trị hao hụt lấy từ bình quân tồn kho.');
        }

        DB::transaction(function () use ($user, $branch, $ingredient, $kind, $qty, $inputValue, $reason, $key): void {
            $balance = $this->balance($branch->id, $ingredient);
            $event = 'manual:'.$branch->id.':'.$key;
            $receipt = $kind === MovementKind::Receipt;
            $signed = $receipt ? $qty : $qty->negated();
            if ($existing = DB::table('food_movements')->where('event_key', $event)->lockForUpdate()->first()) {
                if ((int) $existing->ingredient_id !== $ingredient || $existing->kind !== $kind->value
                    || ! $signed->isEqualTo((string) $existing->quantity) || $existing->reason !== $reason
                    || ($receipt && ! $inputValue->isEqualTo((string) $existing->value))) {
                    throw new InvalidOrder('Mã chứng từ đã được dùng cho nội dung khác.');
                }

                return;
            }
            $limit = $this->mode($branch->id)->blocksSale() ? $this->available($balance) : BigDecimal::of((string) $balance->on_hand);
            if (! $receipt && $limit->isLessThan($qty)) {
                throw new InvalidOrder('Tồn không đủ để ghi hao hụt.');
            }
            $delta = $receipt ? $inputValue : $this->issueCost($balance, $qty)->negated();
            $this->write($balance, $signed, $delta, $event, $kind, $user->id, $reason);
        });
    }

    /**
     * Called inside the order-creation transaction (web, QR and POS). Always
     * snapshots the applied recipe on each line; holds stock when the branch
     * deducts stock; refuses the sale only in enforce mode.
     */
    public function reserve(Order $order): void
    {
        $mode = $this->mode($order->branch_id);

        $order->loadMissing('items.modifiers');
        $recipes = $this->currentRecipes($order->branch_id, $order->items->pluck('product_variant_id')->unique()->all());
        $requirements = [];
        foreach ($order->items as $item) {
            $recipe = $recipes->get($item->product_variant_id);
            if (! $recipe) {
                if ($mode->blocksSale()) {
                    throw new MenuItemUnavailable('Một món trong giỏ chưa sẵn sàng phục vụ.');
                }

                continue;
            }
            $options = $item->modifiers->pluck('modifier_option_id')->map(fn ($id) => (int) $id)->all();
            $selected = $this->selectLines(json_decode($recipe->lines, true, flags: JSON_THROW_ON_ERROR), $options);
            foreach ($selected as $line) {
                $this->require($requirements, $line, (int) $item->quantity, ['recipe_id' => $recipe->id, 'item_id' => $item->id]);
            }
            DB::table('order_items')->where('id', $item->id)->update([
                'food_recipe_snapshot' => json_encode([
                    'recipe_id' => $recipe->id, 'version' => $recipe->version, 'lines' => $selected, 'notes' => $recipe->notes,
                ], JSON_THROW_ON_ERROR),
            ]);
        }

        if ($mode->deductsStock()) {
            $this->hold($order, $requirements, $mode->blocksSale());
        }
    }

    /**
     * Inventory side of an order status change, inside the order's
     * transaction. Preparing (or a later step reached without it) issues the
     * held stock; cancelling releases holds, and for an order already
     * prepared either returns the ingredients ($prepared = false) or records
     * them as waste ($prepared = true, the default when unknown).
     */
    public function transition(Order $order, OrderStatus $to, ?User $actor, ?bool $prepared = null): void
    {
        if (in_array($to, self::CONSUMING, true)) {
            foreach ($this->allocations($order, AllocationStatus::Held) as $hold) {
                $balance = $this->balance($order->branch_id, (int) $hold->ingredient_id);
                $qty = BigDecimal::of((string) $hold->quantity);
                $this->release($balance, $qty);
                $this->write($balance, $qty->negated(), $this->issueCost($balance, $qty)->negated(),
                    $this->saleKey($order, $hold), MovementKind::Sale, $actor?->id, null, $order->id);
                $this->mark($hold, AllocationStatus::Consumed);
            }

            return;
        }
        if (! in_array($to, [OrderStatus::Cancelled, OrderStatus::Rejected], true)) {
            return;
        }

        foreach ($this->allocations($order, AllocationStatus::Held) as $hold) {
            $this->release($this->balance($order->branch_id, (int) $hold->ingredient_id), BigDecimal::of((string) $hold->quantity));
            $this->mark($hold, AllocationStatus::Released);
        }

        $wasted = $prepared ?? true;
        $reversed = 0;
        foreach ($this->allocations($order, AllocationStatus::Consumed) as $issue) {
            $balance = $this->balance($order->branch_id, (int) $issue->ingredient_id);
            $qty = BigDecimal::of((string) $issue->quantity);
            $cost = BigDecimal::of((string) (DB::table('food_movements')->where('event_key', $this->saleKey($order, $issue))->value('value') ?? '0'))->negated();
            $this->write($balance, $qty, $cost, 'order-reversal:'.$order->id.':'.$issue->ingredient_id,
                MovementKind::SaleReversal, $actor?->id, 'Hủy đơn '.$order->code, $order->id);
            if ($wasted) {
                $this->write($balance, $qty->negated(), $cost->negated(), 'order-waste:'.$order->id.':'.$issue->ingredient_id,
                    MovementKind::Waste, $actor?->id, 'Đồ đã pha bị hủy · đơn '.$order->code, $order->id);
            }
            $this->mark($issue, $wasted ? AllocationStatus::Wasted : AllocationStatus::Returned);
            $reversed++;
        }
        if ($reversed > 0) {
            $this->audit->log('food_inventory.order_reversed', $order, ['prepared' => $wasted, 'ingredients' => $reversed], $actor);
        }
    }

    /** Whether the order already issued stock, so cancelling must ask what happened to the drink. */
    public function wasIssued(Order $order): bool
    {
        return DB::table('food_order_allocations')->where('order_id', $order->id)
            ->where('status', AllocationStatus::Consumed->value)->exists();
    }

    public function confirmCount(
        User $user,
        Branch $branch,
        int $ingredient,
        string $expected,
        int $watermark,
        string $counted,
        string $reason,
        string $key,
    ): void {
        $this->authorize($user, $branch);
        if (trim($reason) === '' || mb_strlen($reason) > 255 || ! preg_match('/^[a-zA-Z0-9-]{1,50}$/D', $key)
            || ! preg_match(self::SIGNED_QUANTITY, $expected)
            || ! DB::table('food_ingredients')->where('id', $ingredient)->where('tracked', true)->exists()) {
            throw new InvalidOrder('Phiếu kiểm kê không hợp lệ.');
        }
        $baseline = BigDecimal::of($expected);
        $actual = $this->positive($counted, allowZero: true);
        $delta = $actual->minus($baseline);
        $note = 'Tồn sổ '.$baseline->toScale(6).' → đếm được '.$actual->toScale(6).' · '.$reason;
        if (mb_strlen($note) > 255) {
            throw new InvalidOrder('Lý do kiểm kê quá dài.');
        }

        DB::transaction(function () use ($user, $branch, $ingredient, $baseline, $actual, $delta, $note, $key, $watermark): void {
            $balance = $this->balance($branch->id, $ingredient);
            $event = 'count:'.$branch->id.':'.$key;
            if ($existing = DB::table('food_movements')->where('event_key', $event)->lockForUpdate()->first()) {
                if ((int) $existing->ingredient_id !== $ingredient || $existing->reason !== $note) {
                    throw new InvalidOrder('Mã kiểm kê đã được dùng cho nội dung khác.');
                }

                return;
            }
            $lastMovement = DB::table('food_movements')->where('branch_id', $branch->id)->where('ingredient_id', $ingredient)
                ->orderByDesc('id')->lockForUpdate()->value('id');
            if (! $baseline->isEqualTo((string) $balance->on_hand) || (int) $lastMovement !== $watermark) {
                throw new InvalidOrder('Tồn sổ đã thay đổi. Hãy tải lại số tồn và đếm lại nguyên liệu.');
            }
            if ($this->mode($branch->id)->blocksSale() && $actual->isLessThan((string) $balance->reserved)) {
                throw new InvalidOrder('Số đếm thấp hơn lượng giữ cho các đơn đang mở.');
            }
            if ($delta->isPositive() && ! BigDecimal::of((string) $balance->on_hand)->isPositive() && BigDecimal::of((string) $balance->avg_cost)->isZero()) {
                throw new InvalidOrder('Hãy ghi chứng từ nhập có giá trị cho nguyên liệu chưa có tồn sổ.');
            }
            $value = $delta->isZero() ? BigDecimal::zero() : $this->issueCost($balance, $delta);
            $this->write($balance, $delta, $value, $event, MovementKind::Stocktake, $user->id, $note);
        }, 3);
    }

    /**
     * Sellable state per size for customer and POS menus. Only enforce mode
     * hides sizes; the other modes never block a sale.
     *
     * @param  list<int>  $variants
     * @return array<int, bool>
     */
    public function availability(int $branch, array $variants): array
    {
        if ($variants === [] || ! $this->mode($branch)->blocksSale()) {
            return [];
        }

        $recipes = $this->currentRecipes($branch, $variants);
        $balances = DB::table('food_balances')->where('branch_id', $branch)->get()->keyBy('ingredient_id');
        $available = array_fill_keys($variants, false);
        foreach ($recipes as $recipe) {
            $requirements = $this->requirements($recipe, []);
            $available[$recipe->variant_id] = true;
            foreach ($requirements as $id => $gross) {
                if (! isset($balances[$id]) || $this->available($balances[$id])->isLessThan($gross)) {
                    $available[$recipe->variant_id] = false;
                    break;
                }
            }
        }

        return $available;
    }

    /** @param list<int> $options @return array{capacity: ?string, limiting: list<string>, estimated_cost: ?string} */
    public function capacity(User $user, Branch $branch, ProductVariant $variant, array $options = []): array
    {
        $this->authorize($user, $branch);
        $recipe = $this->recipe($branch->id, $variant->id);
        if (! $recipe) {
            throw new InvalidOrder('Size này chưa có công thức tại chi nhánh.');
        }
        $requirements = $this->requirements($recipe, $options);
        $balances = DB::table('food_balances')->join('food_ingredients', 'food_ingredients.id', '=', 'food_balances.ingredient_id')
            ->where('branch_id', $branch->id)->whereIn('ingredient_id', array_keys($requirements))->get()->keyBy('ingredient_id');
        $capacity = null;
        $limiting = [];
        $cost = BigDecimal::zero();
        foreach ($requirements as $id => $gross) {
            $row = $balances->get($id);
            $cost = $row && $cost !== null && BigDecimal::of((string) $row->avg_cost)->isPositive()
                ? $cost->plus($this->issueCost($row, $gross))
                : null;
            $limit = BigDecimal::max(BigDecimal::zero(), ($row ? $this->available($row) : BigDecimal::zero())->dividedBy($gross, 0, RoundingMode::Floor));
            if ($capacity === null || $limit->isLessThan($capacity)) {
                $capacity = $limit;
                $limiting = [];
            }
            if ($limit->isEqualTo($capacity)) {
                $limiting[] = $row?->name ?? (string) $id;
            }
        }

        return [
            'capacity' => $capacity === null ? null : (string) $capacity,
            'limiting' => $limiting,
            'estimated_cost' => $cost === null ? null : (string) $cost->toScale(2, RoundingMode::HalfUp),
        ];
    }

    /**
     * Cost of one portion of each size's applied recipe (default options),
     * from the branch's average costs. Null when an ingredient has no cost.
     *
     * @param  list<int>  $variants
     * @return array<int, ?string>
     */
    public function portionCosts(int $branch, array $variants): array
    {
        $balances = DB::table('food_balances')->where('branch_id', $branch)->get()->keyBy('ingredient_id');
        $costs = [];
        foreach ($this->currentRecipes($branch, $variants) as $variant => $recipe) {
            $cost = BigDecimal::zero();
            foreach ($this->requirements($recipe, [], trackedOnly: false) as $id => $gross) {
                $avg = isset($balances[$id]) ? BigDecimal::of((string) $balances[$id]->avg_cost) : BigDecimal::zero();
                if ($avg->isZero()) {
                    $cost = null;
                    break;
                }
                $cost = $cost->plus($avg->multipliedBy($gross));
            }
            $costs[(int) $variant] = $cost === null ? null : (string) $cost->toScale(2, RoundingMode::HalfUp);
        }

        return $costs;
    }

    /**
     * Default lines plus the chosen options' lines; an option marked
     * "replaces" removes the default line of the ingredient it swaps out.
     *
     * @param  list<array<string, mixed>>  $lines
     * @param  list<int>  $options
     * @return list<array<string, mixed>>
     */
    public function selectLines(array $lines, array $options): array
    {
        $chosen = array_filter($lines, fn (array $line) => $line['option_id'] === null || in_array($line['option_id'], $options, true));
        $swapped = array_filter(array_map(fn (array $line) => $line['option_id'] !== null ? ($line['replaces'] ?? null) : null, $chosen));

        return array_values(array_filter($chosen,
            fn (array $line) => ! ($line['option_id'] === null && in_array($line['ingredient_id'], $swapped, true))));
    }

    public function recipe(int $branch, int $variant): ?stdClass
    {
        return $this->recipeVersions($branch, $variant)->where('enabled', true)->orderByDesc('version')->first();
    }

    /** @param list<int> $variants */
    public function currentRecipes(int $branch, array $variants): Collection
    {
        return DB::table('food_recipe_versions')->where('branch_id', $branch)
            ->whereIn('id', DB::table('food_recipe_versions')->selectRaw('MAX(id)')
                ->where('branch_id', $branch)->where('enabled', true)->whereNull('archived_at')->whereIn('variant_id', $variants)->groupBy('variant_id'))
            ->get()->keyBy('variant_id');
    }

    /** @param array<int, array{qty: BigDecimal, lines: list<array<string, mixed>>}> $requirements */
    private function hold(Order $order, array $requirements, bool $block): void
    {
        if (DB::table('food_order_allocations')->where('order_id', $order->id)->exists()) {
            return;
        }
        ksort($requirements, SORT_NUMERIC);
        foreach ($requirements as $id => $data) {
            $balance = $this->balance($order->branch_id, $id);
            if ($block && $this->available($balance)->isLessThan($data['qty'])) {
                throw new MenuItemUnavailable('Một món trong giỏ vừa hết nguyên liệu. Vui lòng đổi món hoặc giảm số lượng.');
            }
            DB::table('food_order_allocations')->insert([
                'order_id' => $order->id, 'branch_id' => $order->branch_id, 'ingredient_id' => $id,
                'quantity' => (string) $data['qty'], 'recipe_snapshot' => json_encode($data['lines'], JSON_THROW_ON_ERROR),
                'status' => AllocationStatus::Held->value,
            ]);
            DB::table('food_balances')->where('id', $balance->id)->update([
                'reserved' => (string) BigDecimal::of((string) $balance->reserved)->plus($data['qty']),
            ]);
        }
    }

    /** Requirements rebuilt from the recipe snapshot stored on each order line. */
    private function snapshotRequirements(Order $order): array
    {
        $requirements = [];
        foreach ($order->items()->get() as $item) {
            foreach ($item->food_recipe_snapshot['lines'] ?? [] as $line) {
                $this->require($requirements, $line, (int) $item->quantity, [
                    'recipe_id' => $item->food_recipe_snapshot['recipe_id'] ?? null, 'item_id' => $item->id,
                ]);
            }
        }

        return $requirements;
    }

    private function require(array &$requirements, array $line, int $count, array $source): void
    {
        if (! $line['tracked']) {
            return;
        }
        $id = (int) $line['ingredient_id'];
        $requirements[$id]['qty'] = ($requirements[$id]['qty'] ?? BigDecimal::zero())->plus(BigDecimal::of($line['gross'])->multipliedBy($count));
        $requirements[$id]['lines'][] = $line + $source + ['count' => $count];
    }

    /** @return Collection<int, stdClass> */
    private function allocations(Order $order, AllocationStatus $status): Collection
    {
        return DB::table('food_order_allocations')->where('order_id', $order->id)->where('branch_id', $order->branch_id)
            ->where('status', $status->value)->orderBy('ingredient_id')->lockForUpdate()->get();
    }

    private function mark(stdClass $allocation, AllocationStatus $status): void
    {
        DB::table('food_order_allocations')->where('id', $allocation->id)->update(['status' => $status->value]);
    }

    private function release(stdClass $balance, BigDecimal $qty): void
    {
        $balance->reserved = (string) BigDecimal::of((string) $balance->reserved)->minus($qty);
        DB::table('food_balances')->where('id', $balance->id)->update(['reserved' => $balance->reserved]);
    }

    private function saleKey(Order $order, stdClass $allocation): string
    {
        return 'order:'.$order->id.':'.$allocation->ingredient_id;
    }

    /** @return array<int, BigDecimal> */
    private function requirements(stdClass $recipe, array $options, bool $trackedOnly = true): array
    {
        $requirements = [];
        foreach ($this->selectLines(json_decode($recipe->lines, true, flags: JSON_THROW_ON_ERROR), $options) as $line) {
            if ($line['tracked'] || ! $trackedOnly) {
                $id = $line['ingredient_id'];
                $requirements[$id] = ($requirements[$id] ?? BigDecimal::zero())->plus($line['gross']);
            }
        }

        return $requirements;
    }

    private function fingerprint(array $lines): array
    {
        $rows = array_map(fn (array $line) => [
            (int) $line['ingredient_id'], (string) BigDecimal::of((string) $line['net'])->strippedOfTrailingZeros(),
            (string) BigDecimal::of((string) $line['yield'])->strippedOfTrailingZeros(),
            isset($line['option_id']) ? (int) $line['option_id'] : null, isset($line['replaces']) ? (int) $line['replaces'] : null,
        ], $lines);
        sort($rows);

        return $rows;
    }

    private function balance(int $branch, int $ingredient): stdClass
    {
        $key = ['branch_id' => $branch, 'ingredient_id' => $ingredient];
        DB::table('food_balances')->upsert([$key], ['branch_id', 'ingredient_id'], ['ingredient_id']);

        return DB::table('food_balances')->where($key)->lockForUpdate()->first();
    }

    private function available(stdClass $balance): BigDecimal
    {
        return BigDecimal::of((string) $balance->on_hand)->minus((string) $balance->reserved);
    }

    /**
     * Value of a quantity leaving (or, for a positive stocktake, joining)
     * stock: proportional to the stock value while stock covers it, at the
     * running average cost once stock runs out or is negative.
     */
    private function issueCost(stdClass $balance, BigDecimal $quantity): BigDecimal
    {
        $onHand = BigDecimal::of((string) $balance->on_hand);
        if ($onHand->isPositive() && $quantity->isLessThanOrEqualTo($onHand)) {
            return BigDecimal::of((string) $balance->value)->multipliedBy($quantity)->dividedBy($onHand, 8, RoundingMode::HalfUp);
        }

        return BigDecimal::of((string) $balance->avg_cost)->multipliedBy($quantity)->toScale(8, RoundingMode::HalfUp);
    }

    private function write(stdClass $balance, BigDecimal $qty, BigDecimal $value, string $key, MovementKind $kind, ?int $actor, ?string $reason, ?int $order = null): void
    {
        DB::table('food_movements')->insert([
            'branch_id' => $balance->branch_id, 'ingredient_id' => $balance->ingredient_id,
            'order_id' => $order, 'actor_id' => $actor, 'event_key' => $key, 'kind' => $kind->value,
            'quantity' => (string) $qty, 'value' => (string) $value, 'reason' => $reason, 'created_at' => now(),
        ]);
        $onHand = BigDecimal::of((string) $balance->on_hand)->plus($qty);
        $total = BigDecimal::of((string) $balance->value)->plus($value);
        $balance->on_hand = (string) $onHand;
        $balance->value = (string) $total;
        if ($onHand->isPositive()) {
            $balance->avg_cost = (string) $total->dividedBy($onHand, 8, RoundingMode::HalfUp);
        }
        DB::table('food_balances')->where('id', $balance->id)->update([
            'on_hand' => $balance->on_hand, 'value' => $balance->value, 'avg_cost' => (string) $balance->avg_cost,
        ]);
    }

    private function authorizeCatalog(User $user): void
    {
        if (! $user->hasPermission(Permission::FoodInventoryManage) || ! $user->isSuperAdmin()) {
            throw new AuthorizationException;
        }
    }

    private function validateIngredient(string $name, string $unit): void
    {
        if (trim($name) === '' || mb_strlen($name) > 255 || trim($unit) === '' || mb_strlen($unit) > 24) {
            throw new InvalidOrder('Tên hoặc đơn vị nguyên liệu không hợp lệ.');
        }
    }

    private function positive(string $value, bool $allowZero = false): BigDecimal
    {
        if (! preg_match(self::QUANTITY, $value)) {
            throw new InvalidOrder('Định lượng hoặc giá trị không đúng định dạng.');
        }
        $amount = BigDecimal::of($value);
        if (! $allowZero && $amount->isZero()) {
            throw new InvalidOrder('Định lượng phải lớn hơn 0.');
        }

        return $amount;
    }
}
