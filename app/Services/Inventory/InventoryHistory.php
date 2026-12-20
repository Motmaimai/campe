<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Enums\Inventory\MovementKind;
use App\Enums\Order\OrderStatus;
use App\Models\Branch;
use App\Models\Order;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The branch's stock ledger, newest first. Movements of one order are grouped
 * into a single entry with the order's revenue, ingredient cost and margin;
 * receipts, waste and stocktakes stay one entry each. Every movement keeps
 * the balance after it.
 */
final class InventoryHistory
{
    public const PER_PAGE = 20;

    public function __construct(private readonly FoodInventory $inventory) {}

    /** @param array{kind?: ?string, ingredient?: ?int, from?: ?string, to?: ?string, search?: ?string} $filters */
    public function ledger(User $user, Branch $branch, array $filters = [], int $page = 1): LengthAwarePaginator
    {
        $this->inventory->authorize($user, $branch);
        $scope = $this->filtered($branch, $filters);

        $groups = (clone $scope)
            ->selectRaw('CASE WHEN m.order_id IS NULL THEN -m.id ELSE m.order_id END AS entry, MAX(m.id) AS latest')
            ->groupByRaw('CASE WHEN m.order_id IS NULL THEN -m.id ELSE m.order_id END')
            ->orderByDesc('latest')
            ->paginate(self::PER_PAGE, page: max(1, $page));

        $entries = collect($groups->items());
        $orderIds = $entries->pluck('entry')->filter(fn ($entry) => $entry > 0)->map(fn ($id) => (int) $id)->values();
        $manualIds = $entries->pluck('entry')->filter(fn ($entry) => $entry < 0)->map(fn ($id) => (int) -$id)->values();
        $movements = $this->movements($branch)
            ->where(fn (Builder $query) => $query->whereIn('m.order_id', $orderIds)->orWhereIn('m.id', $manualIds))
            ->orderBy('m.id')->get();
        $orders = Order::query()->where('branch_id', $branch->id)->whereIn('id', $orderIds)->with('items.modifiers')->get()->keyBy('id');

        return $groups->setCollection($entries->map(function (object $entry) use ($movements, $orders): array {
            $id = (int) $entry->entry;
            $rows = $id > 0 ? $movements->where('order_id', $id)->values() : $movements->where('id', -$id)->values();

            return $id > 0 ? $this->orderEntry($orders->get($id), $rows) : ['order' => null, 'movements' => $rows];
        }));
    }

    /**
     * Totals of the orders matching the filters (all pages): revenue before
     * tax of orders still sold, the net ingredient cost they issued, margin.
     *
     * @return array{orders: int, revenue: string, cost: string, profit: string, margin: ?string}
     */
    public function totals(User $user, Branch $branch, array $filters = []): array
    {
        $this->inventory->authorize($user, $branch);
        $scope = $this->filtered($branch, $filters)->whereNotNull('m.order_id');
        $ids = (clone $scope)->distinct()->pluck('m.order_id');
        $cost = BigDecimal::of((string) ((clone $scope)->sum('m.value') ?: '0'))->negated();
        $revenue = BigDecimal::zero();
        foreach (Order::query()->whereIn('id', $ids)->get(['id', 'status', 'total', 'tax_total']) as $order) {
            $revenue = $revenue->plus($this->revenue($order));
        }

        return [
            'orders' => $ids->count(),
            ...$this->money($revenue, $cost),
        ];
    }

    /** @param Collection<int, object> $rows */
    private function orderEntry(?Order $order, Collection $rows): array
    {
        $cost = $rows->reduce(fn (BigDecimal $sum, object $row) => $sum->minus((string) $row->value), BigDecimal::zero());
        $revenue = $order ? $this->revenue($order) : BigDecimal::zero();

        return [
            'order' => $order,
            'movements' => $rows,
            'ingredients' => $rows->groupBy('ingredient_id')->map(fn (Collection $lines) => [
                'name' => $lines->first()->name, 'unit' => $lines->first()->unit,
                'quantity' => (string) $lines->reduce(fn (BigDecimal $sum, object $row) => $sum->plus((string) $row->quantity), BigDecimal::zero()),
            ])->values(),
            'kinds' => $rows->pluck('kind')->unique()->map(fn (string $kind) => MovementKind::from($kind))->values(),
            'created_at' => $rows->max('created_at'),
            'actor' => $rows->pluck('actor')->filter()->last(),
            ...$this->money($revenue, $cost),
        ];
    }

    /** Revenue an order still brings: before tax, nothing once cancelled or rejected (refunded). */
    private function revenue(Order $order): BigDecimal
    {
        if (in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Rejected], true)) {
            return BigDecimal::zero();
        }

        return BigDecimal::of((string) $order->total)->minus((string) ($order->tax_total ?? '0'));
    }

    /** @return array{revenue: string, cost: string, profit: string, margin: ?string} */
    private function money(BigDecimal $revenue, BigDecimal $cost): array
    {
        $profit = $revenue->minus($cost);

        return [
            'revenue' => (string) $revenue->toScale(2, RoundingMode::HalfUp),
            'cost' => (string) $cost->toScale(2, RoundingMode::HalfUp),
            'profit' => (string) $profit->toScale(2, RoundingMode::HalfUp),
            'margin' => $revenue->isPositive() ? (string) $profit->multipliedBy(100)->dividedBy($revenue, 1, RoundingMode::HalfUp) : null,
        ];
    }

    private function filtered(Branch $branch, array $filters): Builder
    {
        $kind = MovementKind::tryFrom((string) ($filters['kind'] ?? ''));
        $day = fn (?string $date) => $date && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)
            ? CarbonImmutable::createFromFormat('!Y-m-d', $date, $branch->timezone) : null;
        $from = $day($filters['from'] ?? null);
        $to = $day($filters['to'] ?? null);
        $search = trim((string) ($filters['search'] ?? ''));

        return DB::table('food_movements as m')
            ->leftJoin('orders as o', 'o.id', '=', 'm.order_id')
            ->where('m.branch_id', $branch->id)
            ->when($kind, fn ($query) => $query->where('m.kind', $kind->value))
            ->when($filters['ingredient'] ?? null, fn ($query, $id) => $query->where('m.ingredient_id', (int) $id))
            ->when($from, fn ($query) => $query->where('m.created_at', '>=', $from->utc()))
            ->when($to, fn ($query) => $query->where('m.created_at', '<', $to->addDay()->utc()))
            ->when($search !== '', fn ($query) => $query->where(fn ($match) => $match
                ->where('o.code', 'like', '%'.$search.'%')->orWhere('m.reason', 'like', '%'.$search.'%')));
    }

    private function movements(Branch $branch): Builder
    {
        return DB::table('food_movements as m')
            ->join('food_ingredients as i', 'i.id', '=', 'm.ingredient_id')
            ->leftJoin('users as u', 'u.id', '=', 'm.actor_id')
            ->where('m.branch_id', $branch->id)
            ->select(['m.id', 'm.ingredient_id', 'm.kind', 'm.quantity', 'm.value', 'm.reason', 'm.created_at', 'm.order_id',
                'i.name', 'i.unit', 'u.name as actor'])
            ->selectSub(DB::table('food_movements as b')->selectRaw('SUM(b.quantity)')
                ->whereColumn('b.branch_id', 'm.branch_id')->whereColumn('b.ingredient_id', 'm.ingredient_id')
                ->whereColumn('b.id', '<=', 'm.id'), 'balance_after');
    }
}
