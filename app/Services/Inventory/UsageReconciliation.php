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

final class UsageReconciliation
{
    public function __construct(private readonly FoodInventory $inventory) {}

    public function record(User $user, Branch $branch, int $ingredient, string $date, string $quantity, string $source): void
    {
        $this->inventory->authorize($user, $branch);
        $day = $this->date($branch, $date);

        if ($day->format('Y-m-d') >= $branch->today()->format('Y-m-d')
            || ! preg_match('/^\d{1,12}(?:\.\d{1,6})?$/D', $quantity)
            || trim($source) === '' || mb_strlen($source) > 255
            || ! DB::table('food_ingredients')->where('id', $ingredient)->where('tracked', true)->exists()) {
            throw new InvalidOrder('Hãy nhập ngày đã qua, lượng đo và nguồn đo hợp lệ.');
        }

        if (! DB::table('food_usage_measurements')->insertOrIgnore([
            'branch_id' => $branch->id, 'ingredient_id' => $ingredient, 'business_date' => $date,
            'quantity' => $quantity, 'source' => $source, 'actor_id' => $user->id, 'created_at' => now(),
        ])) {
            throw new InvalidOrder('Ngày này đã có số đo cho nguyên liệu đó.');
        }
    }

    public function report(User $user, Branch $branch, string $date): Collection
    {
        $this->inventory->authorize($user, $branch);
        $start = $this->date($branch, $date);
        $expected = DB::table('food_movements')->where('branch_id', $branch->id)
            ->where('kind', MovementKind::Sale->value)->where('created_at', '>=', $start->utc())
            ->where('created_at', '<', $start->addDay()->utc())
            ->groupBy('ingredient_id')->selectRaw('ingredient_id, SUM(quantity) as issued')->pluck('issued', 'ingredient_id');
        $measured = DB::table('food_usage_measurements')->where('branch_id', $branch->id)->where('business_date', $date)
            ->get()->keyBy('ingredient_id');

        return DB::table('food_ingredients')->whereIn('id', $expected->keys()->merge($measured->keys())->unique()->all())
            ->orderBy('name')->get()->map(function (object $ingredient) use ($expected, $measured): array {
                $standard = BigDecimal::of($expected->get($ingredient->id, '0'))->negated();
                $measurement = $measured->get($ingredient->id);
                $actual = $measurement ? BigDecimal::of($measurement->quantity) : null;
                $delta = $actual?->minus($standard);

                return [
                    'ingredient_id' => (int) $ingredient->id, 'name' => $ingredient->name, 'unit' => $ingredient->unit,
                    'expected' => (string) $standard, 'actual' => $actual === null ? null : (string) $actual,
                    'variance' => $delta === null ? null : (string) $delta,
                    'percent' => $delta !== null && $standard->isPositive()
                        ? (string) $delta->multipliedBy(100)->dividedBy($standard, 2, RoundingMode::HalfUp) : null,
                    'source' => $measurement?->source,
                ];
            });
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
