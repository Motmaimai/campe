<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Enums\Inventory\MovementKind;
use App\Exceptions\Domain\InvalidOrder;
use App\Models\Branch;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Shrinkage per ingredient over a period of business days, from the ledger
 * alone: what recipes say was used (orders' net issues), the waste staff
 * reported, and what stocktakes found missing or extra. A stocktake already
 * corrects the book to the counted stock, so its adjustment *is* the
 * unexplained difference:
 *
 *   Thực tế dùng = Theo công thức + Hao hụt đã báo + Thiếu khi kiểm kê
 *   Thất thoát   = Thiếu khi kiểm kê (số lượng và ₫)
 *
 * Over a period that starts and ends with a count this equals
 * opening count + receipts − closing count.
 */
final class UsageReconciliation
{
    public const OK = 'ok';

    public const WATCH = 'watch';

    public const ALERT = 'alert';

    public const UNCOUNTED = 'uncounted';

    /** Shrinkage within this share of recipe usage is normal; above WATCH_PERCENT is abnormal. */
    public const OK_PERCENT = 3;

    public const WATCH_PERCENT = 10;

    public function __construct(private readonly FoodInventory $inventory) {}

    /** @return Collection<int, array<string, mixed>> */
    public function report(User $user, Branch $branch, string $from, string $to): Collection
    {
        $this->inventory->authorize($user, $branch);
        [$start, $end] = $this->range($branch, $from, $to);

        $sums = DB::table('food_movements')->where('branch_id', $branch->id)
            ->where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->groupBy('ingredient_id', 'kind')
            ->selectRaw('ingredient_id, kind, SUM(quantity) AS quantity, SUM(value) AS value, COUNT(*) AS entries, MAX(created_at) AS latest')
            ->get()->groupBy('ingredient_id');

        return DB::table('food_ingredients')->whereIn('id', $sums->keys())->orderBy('name')->get()
            ->map(function (object $ingredient) use ($sums, $branch): array {
                $kinds = $sums->get($ingredient->id)->keyBy('kind');
                $quantity = fn (MovementKind ...$of) => array_reduce($of,
                    fn (BigDecimal $sum, MovementKind $kind) => $sum->plus((string) ($kinds->get($kind->value)?->quantity ?? '0')), BigDecimal::zero());
                $count = $kinds->get(MovementKind::Stocktake->value);

                $recipe = $quantity(MovementKind::Sale, MovementKind::SaleReversal)->negated();
                $waste = $quantity(MovementKind::Waste)->negated();
                $shortage = $quantity(MovementKind::Stocktake)->negated();
                $expected = $recipe->plus($waste);
                $loss = BigDecimal::of((string) ($count?->value ?? '0'))->negated();
                $percent = $expected->isPositive()
                    ? $shortage->multipliedBy(100)->dividedBy($expected, 1, RoundingMode::HalfUp)
                    : null;

                return [
                    'ingredient_id' => (int) $ingredient->id, 'name' => $ingredient->name, 'unit' => $ingredient->unit,
                    'received' => $this->plain($quantity(MovementKind::Receipt)),
                    'recipe' => $this->plain($recipe), 'waste' => $this->plain($waste),
                    'actual' => $count ? $this->plain($expected->plus($shortage)) : null,
                    'shortage' => $count ? $this->plain($shortage) : null,
                    'percent' => $count && $percent !== null ? (string) $percent : null,
                    'loss' => (string) $loss->toScale(2, RoundingMode::HalfUp),
                    'counted_at' => $count ? CarbonImmutable::parse($count->latest, 'UTC')->setTimezone($branch->timezone) : null,
                    'status' => $this->status($count !== null, $shortage, $percent),
                ];
            })
            ->sortBy(fn (array $row) => [$row['status'] === self::UNCOUNTED ? 1 : 0, -(float) $row['loss']])
            ->values();
    }

    /** Movements of one ingredient in the period, newest first, for the row's detail. */
    public function detail(User $user, Branch $branch, int $ingredient, string $from, string $to): Collection
    {
        $this->inventory->authorize($user, $branch);
        [$start, $end] = $this->range($branch, $from, $to);

        return DB::table('food_movements as m')->leftJoin('orders as o', 'o.id', '=', 'm.order_id')
            ->where('m.branch_id', $branch->id)->where('m.ingredient_id', $ingredient)
            ->whereIn('m.kind', [MovementKind::Stocktake->value, MovementKind::Waste->value, MovementKind::Receipt->value])
            ->where('m.created_at', '>=', $start)->where('m.created_at', '<', $end)
            ->orderByDesc('m.id')->limit(50)
            ->get(['m.kind', 'm.quantity', 'm.value', 'm.reason', 'm.created_at', 'o.code as order_code']);
    }

    private function plain(BigDecimal $value): string
    {
        return (string) $value->toScale(6, RoundingMode::HalfUp)->strippedOfTrailingZeros();
    }

    private function status(bool $counted, BigDecimal $shortage, ?BigDecimal $percent): string
    {
        if (! $counted) {
            return self::UNCOUNTED;
        }
        if ($percent === null) {
            return $shortage->isZero() ? self::OK : self::ALERT;
        }
        $size = $percent->abs();

        return match (true) {
            $size->isLessThanOrEqualTo(self::OK_PERCENT) => self::OK,
            $size->isLessThanOrEqualTo(self::WATCH_PERCENT) => self::WATCH,
            default => self::ALERT,
        };
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} UTC bounds of the business days [from, to] */
    private function range(Branch $branch, string $from, string $to): array
    {
        $first = $this->date($branch, $from);
        $last = $this->date($branch, $to);
        if ($last->lessThan($first) || $first->diffInDays($last) > 92) {
            throw new InvalidOrder('Kỳ đối soát không hợp lệ (tối đa 3 tháng).');
        }

        return [$first->utc(), $last->addDay()->utc()];
    }

    private function date(Branch $branch, string $date): CarbonImmutable
    {
        try {
            $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $date, $branch->timezone);
        } catch (InvalidFormatException) {
            throw new InvalidOrder('Ngày đối soát không hợp lệ.');
        }
        if (! $parsed || $parsed->format('Y-m-d') !== $date) {
            throw new InvalidOrder('Ngày đối soát không hợp lệ.');
        }

        return $parsed;
    }
}
