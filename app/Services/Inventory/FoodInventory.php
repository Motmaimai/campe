<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Enums\Inventory\AllocationStatus;
use App\Enums\Inventory\MovementKind;
use App\Enums\Order\OrderStatus;
use App\Enums\User\Permission;
use App\Exceptions\Domain\InvalidOrder;
use App\Exceptions\Domain\MenuItemUnavailable;
use App\Models\Branch;
use App\Models\Order;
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

final class FoodInventory
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function authorize(User $user, Branch $branch): void
    {
        if (! $user->hasPermission(Permission::FoodInventoryManage) || ! $user->canAccessBranch($branch->id)) {
            throw new AuthorizationException;
        }
    }

    public function setEnforced(User $user, Branch $branch, bool $enforced): void
    {
        $this->authorize($user, $branch);
        DB::transaction(function () use ($user, $branch, $enforced): void {
            DB::table('food_inventory_settings')->upsert([
                ['branch_id' => $branch->id, 'enforced' => $enforced],
            ], ['branch_id'], ['enforced']);
            $this->audit->log('food_inventory.enforcement_changed', $branch, ['enforced' => $enforced], $user);
        });
    }

    public function createIngredient(User $user, string $code, string $name, string $unit, bool $tracked): void
    {
        if (! $user->hasPermission(Permission::FoodInventoryManage) || ! $user->isSuperAdmin()) {
            throw new AuthorizationException;
        }

        if (! preg_match('/^[A-Z0-9_-]{1,40}$/D', $code) || trim($name) === '' || mb_strlen($name) > 255
            || trim($unit) === '' || mb_strlen($unit) > 24) {
            throw new InvalidOrder('Mã, tên hoặc đơn vị nguyên liệu không hợp lệ.');
        }

        if (! DB::table('food_ingredients')->insertOrIgnore(compact('code', 'name', 'unit', 'tracked'))) {
            throw new InvalidOrder('Mã nguyên liệu đã tồn tại.');
        }
    }

    /** @param list<array{ingredient_id: int, net: string, yield: string, option_id?: ?int}> $lines */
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
            $snapshot = [];
            foreach ($lines as $line) {
                $ingredient = $ingredients->get($line['ingredient_id']);
                $option = $line['option_id'] ?? null;
                $net = $this->positive($line['net']);
                $yield = $this->positive($line['yield']);
                if (! $ingredient || ($option !== null && ! in_array($option, $optionIds, true)) || $yield->isGreaterThan(1)) {
                    throw new InvalidOrder('Nguyên liệu, tùy chọn hoặc hiệu suất công thức không hợp lệ.');
                }
                $snapshot[] = [
                    'ingredient_id' => $ingredient->id, 'code' => $ingredient->code, 'name' => $ingredient->name, 'unit' => $ingredient->unit,
                    'tracked' => (bool) $ingredient->tracked, 'option_id' => $option,
                    'net' => (string) $net, 'yield' => (string) $yield,
                    'gross' => (string) $net->dividedBy($yield, 6, RoundingMode::Ceiling),
                ];
            }
            if (! in_array(null, array_column($snapshot, 'option_id'), true)) {
                throw new InvalidOrder('Hãy nhập ít nhất một dòng định mức mặc định.');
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
            if (! $receipt && $this->available($balance)->isLessThan($qty)) {
                throw new InvalidOrder('Tồn khả dụng không đủ để xuất.');
            }
            $delta = $receipt ? $inputValue : $this->issueCost($balance, $qty)->negated();
            $this->write($balance, $signed, $delta, $event, $kind, $user->id, $reason);
        });
    }

    public function reserve(Order $order): void
    {
        $enforced = $this->enforced($order->branch_id);

        $order->loadMissing('items.modifiers');
        $recipes = $this->currentRecipes($order->branch_id, $order->items->pluck('product_variant_id')->unique()->all());
        $requirements = [];
        foreach ($order->items as $item) {
            $recipe = $recipes->get($item->product_variant_id);
            if (! $recipe) {
                if ($enforced) {
                    throw new MenuItemUnavailable('Một món trong giỏ chưa sẵn sàng phục vụ.');
                }

                continue;
            }
            $options = $item->modifiers->pluck('modifier_option_id')->map(fn ($id) => (int) $id)->all();
            $selected = [];
            foreach (json_decode($recipe->lines, true, flags: JSON_THROW_ON_ERROR) as $line) {
                if ($line['option_id'] !== null && ! in_array($line['option_id'], $options, true)) {
                    continue;
                }
                $selected[] = $line;
                if (! $enforced || ! $line['tracked']) {
                    continue;
                }
                $id = $line['ingredient_id'];
                $quantity = BigDecimal::of($line['gross'])->multipliedBy($item->quantity);
                $requirements[$id]['qty'] = ($requirements[$id]['qty'] ?? BigDecimal::zero())->plus($quantity);
                $requirements[$id]['lines'][] = $line + [
                    'recipe_id' => $recipe->id, 'item_id' => $item->id, 'count' => $item->quantity,
                ];
            }
            DB::table('order_items')->where('id', $item->id)->update([
                'food_recipe_snapshot' => json_encode([
                    'recipe_id' => $recipe->id, 'version' => $recipe->version, 'lines' => $selected, 'notes' => $recipe->notes,
                ], JSON_THROW_ON_ERROR),
            ]);
        }

        ksort($requirements, SORT_NUMERIC);
        foreach ($requirements as $id => $data) {
            $balance = $this->balance($order->branch_id, $id);
            if ($this->available($balance)->isLessThan($data['qty'])) {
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
            || ! DB::table('food_ingredients')->where('id', $ingredient)->where('tracked', true)->exists()) {
            throw new InvalidOrder('Phiếu kiểm kê không hợp lệ.');
        }
        $baseline = $this->positive($expected, allowZero: true);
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
            if ($actual->isLessThan((string) $balance->reserved)) {
                throw new InvalidOrder('Số đếm thấp hơn lượng giữ cho các đơn đang mở.');
            }
            if ($baseline->isZero() && ! $delta->isZero()) {
                throw new InvalidOrder('Hãy ghi chứng từ nhập có giá trị cho nguyên liệu chưa có tồn sổ.');
            }
            $value = $delta->isZero() ? BigDecimal::zero() : $this->issueCost($balance, $delta);
            $this->write($balance, $delta, $value, $event, MovementKind::Stocktake, $user->id, $note);
        }, 3);
    }

    public function enforced(int $branch): bool
    {
        return DB::table('food_inventory_settings')->where('branch_id', $branch)->where('enforced', true)->exists();
    }

    /** @param list<int> $variants @return array<int, bool> */
    public function availability(int $branch, array $variants): array
    {
        if ($variants === [] || ! $this->enforced($branch)) {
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

    public function transition(Order $order, OrderStatus $to, ?User $actor): void
    {
        $consume = $to === OrderStatus::Preparing;
        if (! $consume && ! in_array($to, [OrderStatus::Cancelled, OrderStatus::Rejected], true)) {
            return;
        }
        foreach (DB::table('food_order_allocations')->where('order_id', $order->id)->where('branch_id', $order->branch_id)
            ->where('status', AllocationStatus::Held->value)->orderBy('ingredient_id')->lockForUpdate()->get() as $hold) {
            $balance = $this->balance($order->branch_id, $hold->ingredient_id);
            $qty = BigDecimal::of((string) $hold->quantity);
            DB::table('food_balances')->where('id', $balance->id)->update([
                'reserved' => (string) BigDecimal::of((string) $balance->reserved)->minus($qty),
            ]);
            if ($consume) {
                $this->write($balance, $qty->negated(), $this->issueCost($balance, $qty)->negated(),
                    'order:'.$order->id.':'.$hold->ingredient_id, MovementKind::Sale, $actor?->id, null, $order->id);
            }
            DB::table('food_order_allocations')->where('id', $hold->id)->update([
                'status' => ($consume ? AllocationStatus::Consumed : AllocationStatus::Released)->value,
            ]);
        }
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
            $cost = $row && $cost !== null && BigDecimal::of((string) $row->on_hand)->isPositive()
                ? $cost->plus($this->issueCost($row, $gross))
                : null;
            $limit = ($row ? $this->available($row) : BigDecimal::zero())->dividedBy($gross, 0, RoundingMode::Floor);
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

    private function recipe(int $branch, int $variant): ?stdClass
    {
        return $this->recipeVersions($branch, $variant)->where('enabled', true)->orderByDesc('version')->first();
    }

    private function currentRecipes(int $branch, array $variants): Collection
    {
        return DB::table('food_recipe_versions')->where('branch_id', $branch)
            ->whereIn('id', DB::table('food_recipe_versions')->selectRaw('MAX(id)')
                ->where('branch_id', $branch)->where('enabled', true)->whereNull('archived_at')->whereIn('variant_id', $variants)->groupBy('variant_id'))
            ->get()->keyBy('variant_id');
    }

    /** @return array<int, BigDecimal> */
    private function requirements(stdClass $recipe, array $options): array
    {
        $requirements = [];
        foreach (json_decode($recipe->lines, true, flags: JSON_THROW_ON_ERROR) as $line) {
            if ($line['tracked'] && ($line['option_id'] === null || in_array($line['option_id'], $options, true))) {
                $id = $line['ingredient_id'];
                $requirements[$id] = ($requirements[$id] ?? BigDecimal::zero())->plus($line['gross']);
            }
        }

        return $requirements;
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

    private function issueCost(stdClass $balance, BigDecimal $quantity): BigDecimal
    {
        return BigDecimal::of((string) $balance->value)->multipliedBy($quantity)->dividedBy((string) $balance->on_hand, 8, RoundingMode::HalfUp);
    }

    private function write(stdClass $balance, BigDecimal $qty, BigDecimal $value, string $key, MovementKind $kind, ?int $actor, ?string $reason, ?int $order = null): void
    {
        DB::table('food_movements')->insert([
            'branch_id' => $balance->branch_id, 'ingredient_id' => $balance->ingredient_id,
            'order_id' => $order, 'actor_id' => $actor, 'event_key' => $key, 'kind' => $kind->value,
            'quantity' => (string) $qty, 'value' => (string) $value, 'reason' => $reason, 'created_at' => now(),
        ]);
        DB::table('food_balances')->where('id', $balance->id)->update([
            'on_hand' => (string) BigDecimal::of((string) $balance->on_hand)->plus($qty),
            'value' => (string) BigDecimal::of((string) $balance->value)->plus($value),
        ]);
    }

    private function positive(string $value, bool $allowZero = false): BigDecimal
    {
        if (! preg_match('/^\d{1,12}(?:\.\d{1,6})?$/D', $value)) {
            throw new InvalidOrder('Định lượng hoặc giá trị không đúng định dạng.');
        }
        $amount = BigDecimal::of($value);
        if (! $allowZero && $amount->isZero()) {
            throw new InvalidOrder('Định lượng phải lớn hơn 0.');
        }

        return $amount;
    }
}
