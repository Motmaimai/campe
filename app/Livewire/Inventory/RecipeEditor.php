<?php

declare(strict_types=1);

namespace App\Livewire\Inventory;

use App\Exceptions\Domain\InvalidOrder;
use App\Filament\Support\DomainAction;
use App\Models\Branch;
use App\Models\Product;
use App\Services\Inventory\FoodInventory;
use App\Services\Inventory\InventoryOverview;
use App\Support\BranchScope;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Recipe (BOM) editor of one product for all its sizes at once: rows are
 * ingredients, columns are sizes. Saving publishes a new applied version for
 * each size that changed, through FoodInventory::publishProduct().
 */
final class RecipeEditor extends Component
{
    #[Locked]
    public int $branchId;

    #[Locked]
    public ?int $productId = null;

    public string $search = '';

    public bool $missingOnly = false;

    /** @var list<array{key: string, ingredient_id: ?string, option_id: ?string, replaces: ?string, waste: string, qty: array<int|string, string>}> */
    public array $rows = [];

    public string $notes = '';

    public ?string $copyFrom = null;

    public ?string $copyTo = null;

    public string $copyFactor = '1';

    public ?string $notice = null;

    public function mount(int $branchId, ?int $productId = null): void
    {
        $this->branchId = $branchId;
        $this->branch();
        if ($productId) {
            $this->open($productId);
        }
    }

    public function open(int $product): void
    {
        $this->notice = null;
        $sizes = $this->sizes($product);
        if ($sizes === []) {
            $this->productId = null;
            $this->notice = 'Món này chưa có trong thực đơn đang bán của chi nhánh. Thêm món vào thực đơn chi nhánh trước khi lập công thức.';

            return;
        }
        $this->productId = $product;
        $inventory = app(FoodInventory::class);
        $rows = [];
        $notes = null;
        foreach (array_keys($sizes) as $variant) {
            $recipe = $inventory->recipe($this->branchId, $variant);
            if (! $recipe) {
                continue;
            }
            $notes ??= $recipe->notes;
            foreach (json_decode($recipe->lines, true, flags: JSON_THROW_ON_ERROR) as $line) {
                $key = implode('|', [$line['ingredient_id'], $line['option_id'] ?? '', $line['replaces'] ?? '', $line['yield']]);
                $rows[$key] ??= $this->row((string) $line['ingredient_id'], $line['option_id'] ?? null, $line['replaces'] ?? null,
                    $this->trim(BigDecimal::one()->minus($line['yield'])->multipliedBy(100)));
                $rows[$key]['qty'][$variant] = $this->trim(BigDecimal::of($line['net']));
            }
        }
        $this->rows = array_values($rows) ?: [$this->row()];
        $this->notes = (string) $notes;
        $keys = array_keys($sizes);
        $this->copyFrom = (string) ($keys[0] ?? '');
        $this->copyTo = (string) ($keys[1] ?? $keys[0] ?? '');
    }

    public function close(): void
    {
        $this->reset('productId', 'rows', 'notes', 'notice');
    }

    public function addRow(bool $option = false): void
    {
        $this->rows[] = $this->row(option: $option ? '' : null);
    }

    public function removeRow(string $key): void
    {
        $this->rows = array_values(array_filter($this->rows, fn (array $row) => $row['key'] !== $key));
    }

    /** Fill one size's quantities from another, scaled (e.g. M = S × 1,3). */
    public function copySize(): void
    {
        $factor = str_replace(',', '.', trim($this->copyFactor));
        if (! preg_match('/^\d{1,3}(?:\.\d{1,3})?$/D', $factor) || BigDecimal::of($factor)->isZero()
            || ! isset($this->sizes((int) $this->productId)[(int) $this->copyFrom], $this->sizes((int) $this->productId)[(int) $this->copyTo])) {
            $this->addError('copyFactor', 'Chọn hai size và hệ số hợp lệ, ví dụ 1,3.');

            return;
        }
        foreach ($this->rows as $index => $row) {
            $source = $this->number($row['qty'][$this->copyFrom] ?? '');
            if ($source !== null) {
                $this->rows[$index]['qty'][$this->copyTo] = $this->trim($source->multipliedBy($factor)->toScale(2, RoundingMode::HalfUp));
            }
        }
    }

    public function save(): void
    {
        $this->resetErrorBag();
        $sizes = $this->sizes((int) $this->productId);
        abort_if($sizes === [], 404);
        try {
            $lines = $this->lines($sizes);
        } catch (InvalidOrder $e) {
            $this->addError('rows', $e->getMessage());

            return;
        }
        if ($lines === []) {
            $this->addError('rows', 'Hãy nhập lượng nguyên liệu cho ít nhất một size.');

            return;
        }
        DomainAction::run(function () use ($lines): void {
            $published = app(FoodInventory::class)->publishProduct(auth()->user(), $this->branch(),
                Product::query()->findOrFail($this->productId), $lines, filled(trim($this->notes)) ? trim($this->notes) : null);
            $this->notice = $published === [] ? 'Không có thay đổi nào cần lưu.' : 'Đã lưu và áp dụng công thức cho '.count($published).' size.';
        }, 'Đã lưu công thức');
    }

    public function applyVersion(int $variant, int $version): void
    {
        abort_unless(isset($this->sizes((int) $this->productId)[$variant]), 404);
        if (DomainAction::run(fn () => app(FoodInventory::class)->changeVersion(auth()->user(), $this->branch(), $variant, $version, archive: false),
            'Đã dùng lại phiên bản này')) {
            $this->open((int) $this->productId);
        }
    }

    public function render(InventoryOverview $overview): View
    {
        $branch = $this->branch();
        $sizes = $this->productId ? $this->sizes($this->productId) : [];
        $ingredients = $overview->ingredients();

        return view('filament.inventory.recipe-editor', [
            'products' => $overview->recipeCoverage(auth()->user(), $branch, $this->search, $this->missingOnly),
            'product' => $this->productId ? Product::query()->find($this->productId) : null,
            'sizes' => $sizes,
            'ingredientOptions' => $overview->ingredientOptions(),
            'ingredients' => $ingredients,
            'options' => $this->productId ? $overview->productOptions($this->productId) : [],
            'versions' => $sizes ? $overview->versions($branch, array_keys($sizes)) : collect(),
            'costs' => $this->costs($sizes, $overview->unitCosts($branch)),
        ]);
    }

    /**
     * Cost of one default portion per size from the rows on screen, and its
     * share of the size's price. Null cost when an ingredient has no price yet.
     *
     * @param  array<int, object>  $sizes
     * @param  array<int, string>  $unitCosts
     * @return array<int, array{cost: ?string, percent: ?string}>
     */
    private function costs(array $sizes, array $unitCosts): array
    {
        $result = [];
        foreach ($sizes as $variant => $size) {
            $cost = BigDecimal::zero();
            $any = false;
            foreach ($this->rows as $row) {
                $qty = $this->number($row['qty'][$variant] ?? '');
                if ($qty === null || $row['option_id'] !== null || blank($row['ingredient_id'])) {
                    continue;
                }
                $any = true;
                $unit = BigDecimal::of($unitCosts[(int) $row['ingredient_id']] ?? '0');
                $waste = $this->number($row['waste']) ?? BigDecimal::zero();
                if ($unit->isZero() || $waste->isGreaterThanOrEqualTo(100)) {
                    $cost = null;
                    break;
                }
                $cost = $cost->plus($unit->multipliedBy($qty)->multipliedBy(100)->dividedBy(BigDecimal::of(100)->minus($waste), 2, RoundingMode::HalfUp));
            }
            $price = BigDecimal::of((string) $size->price);
            $result[$variant] = [
                'empty' => ! $any,
                'cost' => $any && $cost !== null ? (string) $cost->toScale(0, RoundingMode::HalfUp) : null,
                'percent' => $any && $cost !== null && $price->isPositive()
                    ? (string) $cost->multipliedBy(100)->dividedBy($price, 0, RoundingMode::HalfUp) : null,
            ];
        }

        return $result;
    }

    /** @param array<int, object> $sizes @return array<int, list<array<string, mixed>>> */
    private function lines(array $sizes): array
    {
        $result = [];
        foreach ($this->rows as $row) {
            $filled = array_filter(array_map(fn ($value) => $this->number((string) $value), $row['qty']), fn ($qty) => $qty !== null && ! $qty->isZero());
            if ($filled === []) {
                continue;
            }
            if (blank($row['ingredient_id'])) {
                throw new InvalidOrder('Có dòng đã nhập lượng nhưng chưa chọn nguyên liệu.');
            }
            if ($row['option_id'] !== null && blank($row['option_id'])) {
                throw new InvalidOrder('Có dòng topping chưa chọn tùy chọn áp dụng.');
            }
            $waste = $this->number($row['waste'] === '' ? '0' : $row['waste']);
            if ($waste === null || $waste->isGreaterThanOrEqualTo(100)) {
                throw new InvalidOrder('Hao hụt khi pha phải từ 0 đến dưới 100%.');
            }
            foreach ($filled as $variant => $qty) {
                if (! isset($sizes[(int) $variant])) {
                    continue;
                }
                $result[(int) $variant][] = [
                    'ingredient_id' => (int) $row['ingredient_id'],
                    'net' => (string) $qty->toScale(6, RoundingMode::HalfUp)->strippedOfTrailingZeros(),
                    'yield' => (string) BigDecimal::of(100)->minus($waste)->dividedBy(100, 6, RoundingMode::HalfUp)->strippedOfTrailingZeros(),
                    'option_id' => blank($row['option_id']) ? null : (int) $row['option_id'],
                    'replaces' => blank($row['replaces']) ? null : (int) $row['replaces'],
                ];
            }
        }

        return $result;
    }

    /** Active sizes of a product sold at this branch, keyed by variant id. @return array<int, object> */
    private function sizes(int $product): array
    {
        $entry = app(InventoryOverview::class)->recipeCoverage(auth()->user(), $this->branch())->firstWhere('id', $product);

        return $entry ? $entry['sizes']->keyBy('id')->all() : [];
    }

    private function row(?string $ingredient = null, int|string|null $option = null, int|string|null $replaces = null, string $waste = '0'): array
    {
        return [
            'key' => Str::random(10), 'ingredient_id' => $ingredient,
            'option_id' => $option === null ? null : (string) $option, 'replaces' => $replaces === null ? null : (string) $replaces,
            'waste' => $waste, 'qty' => [],
        ];
    }

    private function number(?string $value): ?BigDecimal
    {
        $value = str_replace(',', '.', trim((string) $value));

        return preg_match('/^\d{1,9}(?:\.\d{1,6})?$/D', $value) ? BigDecimal::of($value) : null;
    }

    private function trim(BigDecimal $value): string
    {
        return str_replace('.', ',', (string) $value->strippedOfTrailingZeros());
    }

    private function branch(): Branch
    {
        $branch = BranchScope::resolve(auth()->user(), $this->branchId);
        app(FoodInventory::class)->authorize(auth()->user(), $branch);

        return $branch;
    }
}
