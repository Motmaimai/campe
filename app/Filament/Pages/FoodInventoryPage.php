<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\Inventory\MovementKind;
use App\Enums\User\Permission;
use App\Filament\NavigationGroup;
use App\Filament\Support\DomainAction;
use App\Filament\Support\GenerateSku;
use App\Models\Branch;
use App\Models\ProductVariant;
use App\Services\Inventory\FoodInventory;
use App\Services\Inventory\InventoryHistory;
use App\Services\Inventory\UsageReconciliation;
use App\Support\BranchScope;
use App\Support\InventoryNumber;
use BackedEnum;
use Brick\Math\BigDecimal;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Page;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use UnitEnum;

final class FoodInventoryPage extends Page
{
    protected static ?string $slug = 'food-inventory';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Menu;

    protected static ?string $navigationLabel = 'Kho nguyên liệu';

    protected static ?string $title = 'Kho nguyên liệu';

    protected string $view = 'filament.pages.food-inventory';

    public ?string $branchId = null;

    public ?string $variantId = null;

    #[Locked]
    public ?int $productId = null;

    public ?string $reportDate = null;

    #[Locked]
    public string $workArea = 'stock';

    public function openWorkArea(string $area): void
    {
        if (in_array($area, ['stock', 'recipe', 'usage', 'history'], true)) {
            $this->workArea = $area;
            if ($area === 'usage' && filled($this->branchId) && blank($this->reportDate)) {
                $this->reportDate = $this->branch()->today()->subDay()->toDateString();
            }
        }
    }

    public function inspectRecipe(int $variant): void
    {
        $this->actionVariant(['variant' => $variant]);
        $this->variantId = (string) $variant;
    }

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission(Permission::FoodInventoryManage);
    }

    public function mount(): void
    {
        $this->branchId = (string) (BranchScope::defaultBranchId(auth()->user()) ?? '');
        if (request()->filled('branch')) {
            $this->branchId = (string) BranchScope::resolve(auth()->user(), request()->integer('branch'))->id;
        }
        $this->productId = request()->integer('product') ?: null;
        $this->workArea = $this->productId ? 'recipe' : 'stock';
        $this->updatedBranchId();
    }

    public function updatedBranchId(): void
    {
        $this->reportDate = $this->workArea === 'usage' && filled($this->branchId)
            ? $this->branch()->today()->subDay()->toDateString()
            : null;
        $first = $this->branchId && $this->productId ? array_key_first($this->variants($this->branch())) : null;
        $this->variantId = $first === null ? null : (string) $first;
    }

    protected function getViewData(): array
    {
        $branches = BranchScope::options(auth()->user());
        $branch = $this->branchId ? $this->branch() : null;
        $variants = $branch ? $this->variants($branch) : [];
        $balances = collect();
        $missingRecipes = 0;
        if ($branch) {
            [$start, $end] = $branch->todayUtcRange();
            $checked = DB::table('food_movements')->where('branch_id', $branch->id)
                ->where('kind', MovementKind::Stocktake->value)->where('created_at', '>=', $start)->where('created_at', '<', $end)
                ->distinct()->pluck('ingredient_id')->flip();
            $balances = DB::table('food_balances')->join('food_ingredients', 'food_ingredients.id', '=', 'food_balances.ingredient_id')
                ->where('branch_id', $branch->id)->orderBy('food_ingredients.name')->get()
                ->map(function (object $row) use ($checked): object {
                    $row->available = (string) BigDecimal::of((string) $row->on_hand)->minus((string) $row->reserved);
                    $row->depleted = BigDecimal::of($row->available)->isZero();
                    $row->checked = $checked->has($row->ingredient_id);

                    return $row;
                })->sortBy(fn (object $row) => [$row->checked, ! $row->depleted]);
            $missingRecipes = ProductVariant::query()->whereIn('id', array_keys($variants))->where('is_active', true)
                ->whereNotIn('id', DB::table('food_recipe_versions')->select('variant_id')->where('branch_id', $branch->id)->where('enabled', true)->whereNull('archived_at'))->count();
        }
        $recipe = null;
        $capacity = null;
        $versions = $branch && $this->workArea === 'recipe' ? DB::table('food_recipe_versions')
            ->where('branch_id', $branch->id)->whereIn('variant_id', array_keys($variants))->whereNull('archived_at')
            ->orderByDesc('version')->get()->groupBy('variant_id') : collect();
        if ($branch && $this->workArea === 'recipe' && isset($variants[$this->variantId])) {
            $recipe = $versions->get($this->variantId)?->firstWhere('enabled', true);
            if ($recipe) {
                $capacity = app(FoodInventory::class)->capacity(auth()->user(), $branch, ProductVariant::query()->findOrFail($this->variantId));
            }
        }

        return [
            'branches' => $branches, 'variants' => $variants, 'capacity' => $capacity, 'recipe' => $recipe,
            'recipeLines' => $recipe ? json_decode($recipe->lines, true, flags: JSON_THROW_ON_ERROR) : [],
            'versions' => $versions,
            'usage' => $branch && $this->workArea === 'usage' && $this->reportDate && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $this->reportDate)
                && checkdate((int) substr($this->reportDate, 5, 2), (int) substr($this->reportDate, 8, 2), (int) substr($this->reportDate, 0, 4))
                ? app(UsageReconciliation::class)->report(auth()->user(), $branch, $this->reportDate) : collect(),
            'enforced' => $branch && DB::table('food_inventory_settings')->where('branch_id', $branch->id)->where('enforced', true)->exists(),
            'balances' => $balances,
            'missingRecipes' => $missingRecipes,
            'selectedBranch' => $branch,
            'history' => $branch && $this->workArea === 'history' ? app(InventoryHistory::class)->recent(auth()->user(), $branch) : collect(),
        ];
    }

    protected function getHeaderActions(): array
    {
        foreach ($this->workActions() as $action) {
            $this->cacheAction($action);
        }

        return [
            Action::make('refreshInventory')->label('Tải lại')->icon(Heroicon::OutlinedArrowPath)->color('gray')
                ->action(fn () => null),
        ];
    }

    private function workActions(): array
    {
        return [
            Action::make('ingredient')->label('Thêm nguyên liệu')->color('gray')->visible(fn () => auth()->user()->isSuperAdmin())
                ->schema([
                    TextInput::make('name')->label('Tên')->required()->maxLength(255),
                    TextInput::make('code')->label('Mã nguyên liệu (SKU)')->required()->maxLength(40)
                        ->suffixAction(GenerateSku::action('code', 'food_ingredients', 'NVL'))
                        ->helperText('Nhập mã hoặc bấm biểu tượng để tạo tự động.'),
                    TextInput::make('unit')->label('Đơn vị gốc')->placeholder('g, ml, cái')->required()->maxLength(24),
                    Toggle::make('tracked')->label('Theo dõi tồn')->default(true),
                ])->action(fn (array $data) => DomainAction::run(
                    fn () => app(FoodInventory::class)->createIngredient(auth()->user(), strtoupper($data['code']), trim($data['name']), trim($data['unit']), (bool) $data['tracked']),
                    'Đã thêm nguyên liệu',
                )),
            Action::make('post_stock')->label('Ghi chứng từ kho')->color('gray')->visible(fn () => filled($this->branchId))
                ->schema([
                    Select::make('ingredient')->label('Nguyên liệu')->options(fn () => DB::table('food_ingredients')->where('tracked', true)->orderBy('name')->pluck('name', 'id'))->required()->searchable(),
                    Select::make('kind')->label('Nghiệp vụ')->options([MovementKind::Receipt->value => 'Nhập kho / tồn đầu', MovementKind::Waste->value => 'Xuất hao hụt'])->required(),
                    TextInput::make('quantity')->label('Số lượng theo đơn vị gốc')->required(),
                    TextInput::make('value')->label('Tổng giá trị nhập (₫), nhập 0 khi xuất')->default('0')->required(),
                    TextInput::make('reason')->label('Lý do / chứng từ tham chiếu')->required()->maxLength(255),
                    TextInput::make('key')->label('Mã chứng từ duy nhất')->default(fn () => (string) Str::uuid())->required()->maxLength(50),
                ])->action(fn (array $data) => DomainAction::run(
                    fn () => app(FoodInventory::class)->post(auth()->user(), $this->branch(), (int) $data['ingredient'], MovementKind::from($data['kind']), $data['quantity'], $data['value'], $data['reason'], $data['key']),
                    'Đã ghi sổ kho',
                )),
            Action::make('publish')->label('Lưu công thức')->visible(fn () => filled($this->branchId))
                ->modalHeading(fn (array $arguments) => isset($arguments['version']) ? 'Sửa phiên bản cũ' : 'Thêm công thức cho size')
                ->modalDescription(fn (array $arguments) => isset($arguments['version'])
                    ? 'Bản sửa được lưu thành phiên bản mới. Các đơn đã đặt giữ nguyên định lượng và ghi chú đã lưu.'
                    : $this->variants($this->branch())[(int) ($arguments['variant'] ?? 0)] ?? '')
                ->fillForm(function (array $arguments): array {
                    $variant = $this->actionVariant($arguments);
                    $id = (int) ($arguments['version'] ?? 0);
                    $source = $id ? DB::table('food_recipe_versions')->where('branch_id', $this->branch()->id)
                        ->where('variant_id', $variant->id)->whereNull('archived_at')->where('id', $id)->first() : null;
                    abort_if($id && ! $source, 404);

                    return [
                        'variant' => $variant->id,
                        'notes' => $source?->notes,
                        'lines' => $source ? json_decode($source->lines, true, flags: JSON_THROW_ON_ERROR) : [[]],
                        'apply' => ! $id,
                    ];
                })
                ->schema([
                    Hidden::make('variant'),
                    Textarea::make('notes')->label('Ghi chú pha chế')->rows(3)->maxLength(2000),
                    Repeater::make('lines')->label('Định mức')->minItems(1)->schema([
                        Select::make('ingredient_id')->label('Nguyên liệu')->options(fn () => DB::table('food_ingredients')->orderBy('name')->pluck('name', 'id'))->required()->searchable(),
                        TextInput::make('net')->label('Lượng theo đơn vị gốc')->required(),
                        TextInput::make('yield')->label('Hiệu suất 0–1')->default('1')->required(),
                        Select::make('option_id')->label('Chỉ dùng khi chọn topping')
                            ->options(fn (Get $get) => $this->optionsForVariant($get('../../variant')))
                            ->searchable(),
                    ])->columns(2),
                    Toggle::make('apply')->label('Áp dụng ngay cho đơn mới'),
                ])->action(fn (array $data, array $arguments) => DomainAction::run(
                    fn () => app(FoodInventory::class)->publish(auth()->user(), $this->branch(), $this->actionVariant($arguments),
                        array_map(fn (array $line) => [...$line, 'ingredient_id' => (int) $line['ingredient_id'], 'option_id' => filled($line['option_id'] ?? null) ? (int) $line['option_id'] : null], $data['lines']),
                        $data['notes'] ?? null, (bool) ($data['apply'] ?? false), isset($arguments['version']) ? (int) $arguments['version'] : null),
                    'Đã lưu phiên bản công thức',
                )),
            Action::make('applyVersion')->label('Áp dụng phiên bản')->requiresConfirmation()
                ->modalDescription('Phiên bản này sẽ được dùng cho các đơn mới.')
                ->action(fn (array $arguments) => DomainAction::run(
                    fn () => app(FoodInventory::class)->changeVersion(auth()->user(), $this->branch(), $this->actionVariant($arguments)->id, (int) $arguments['version'], archive: false),
                    'Đã áp dụng phiên bản',
                )),
            Action::make('archiveVersion')->label('Xóa phiên bản cũ')->color('danger')->requiresConfirmation()
                ->modalDescription('Phiên bản sẽ được gỡ khỏi danh sách. Công thức của các đơn đã đặt vẫn được giữ trong hồ sơ đơn.')
                ->action(fn (array $arguments) => DomainAction::run(
                    fn () => app(FoodInventory::class)->changeVersion(auth()->user(), $this->branch(), $this->actionVariant($arguments)->id, (int) $arguments['version'], archive: true),
                    'Đã gỡ phiên bản khỏi danh sách',
                )),
            Action::make('enforcement')->label('Chế độ kiểm soát bán')->color('gray')->visible(fn () => filled($this->branchId))
                ->schema([Toggle::make('enforced')->label('Giữ tồn khi đặt món và chặn bán khi thiếu')])
                ->fillForm(fn () => ['enforced' => DB::table('food_inventory_settings')->where('branch_id', $this->branch()->id)->where('enforced', true)->exists()])
                ->action(fn (array $data) => DomainAction::run(
                    fn () => app(FoodInventory::class)->setEnforced(auth()->user(), $this->branch(), (bool) $data['enforced']),
                    'Đã lưu chế độ kiểm soát',
                )),
            Action::make('measure')->label('Ghi số đo tiêu hao')->visible(fn () => filled($this->branchId))
                ->modalDescription('Nhập lượng đã dùng để pha chế trong cả ngày theo đơn vị gốc. Ví dụ 35 g đường đã dùng. Ghi rõ phiếu đo đã đối chiếu.')
                ->fillForm(fn (array $arguments) => [
                    'ingredient' => $arguments['ingredient'] ?? null,
                    'date' => $this->reportDate ?: $this->branch()->today()->subDay()->toDateString(),
                ])
                ->schema([
                    Select::make('ingredient')->label('Nguyên liệu')->options(fn () => DB::table('food_ingredients')->where('tracked', true)->orderBy('name')->pluck('name', 'id'))->required()->searchable(),
                    DatePicker::make('date')->label('Ngày đối soát')->maxDate(fn () => $this->branch()->today()->subDay())->required(),
                    TextInput::make('quantity')->label('Tổng tiêu hao pha chế đo được theo đơn vị gốc')->required(),
                    TextInput::make('source')->label('Phiếu đo / nguồn số liệu')->placeholder('Ví dụ: Phiếu cân tiêu hao cuối ngày')->required()->maxLength(255),
                ])->action(function (array $data): void {
                    DomainAction::run(function () use ($data): void {
                        app(UsageReconciliation::class)->record(auth()->user(), $this->branch(), (int) $data['ingredient'], $data['date'], $data['quantity'], $data['source']);
                        $this->reportDate = $data['date'];
                    }, 'Đã lưu số đo để đối soát');
                }),
            Action::make('count')->label('Bắt đầu kiểm kê')->visible(fn () => filled($this->branchId))
                ->modalHeading('Kiểm kê nguyên liệu')
                ->modalDescription('Đếm theo đơn vị gốc, kiểm tra chênh lệch rồi xác nhận ghi sổ.')
                ->modalSubmitActionLabel('Xác nhận ghi sổ')
                ->fillForm(fn (array $arguments) => [
                    'key' => (string) Str::uuid(),
                    ...(isset($arguments['ingredient'])
                        ? ['ingredient' => (int) $arguments['ingredient'], ...$this->countSnapshot((int) $arguments['ingredient'])]
                        : []),
                ])
                ->steps([
                    Step::make('Chọn nguyên liệu')->schema([
                        Select::make('ingredient')->label('Nguyên liệu')->options(fn () => DB::table('food_ingredients')->where('tracked', true)->orderBy('name')->pluck('name', 'id'))->required()->searchable()->live()
                            ->afterStateUpdated(function ($state, Set $set): void {
                                foreach ($this->countSnapshot((int) $state) as $field => $value) {
                                    $set($field, $value);
                                }
                            }),
                        Hidden::make('watermark'),
                        Hidden::make('expected')->required(),
                        Text::make(fn (Get $get) => 'Tồn sổ lúc bắt đầu đếm: '.$this->displayCountQuantity($get('expected')).' '.$get('unit'))
                            ->visible(fn (Get $get) => filled($get('ingredient'))),
                        Text::make(fn (Get $get) => 'Lượng đang giữ cho đơn mở: '.$this->displayCountQuantity($get('reserved')).' '.$get('unit'))
                            ->visible(fn (Get $get) => filled($get('ingredient'))),
                        Hidden::make('reserved'),
                        Hidden::make('unit'),
                    ]),
                    Step::make('Đếm thực tế')->schema([
                        TextInput::make('counted')->label(fn (Get $get) => 'Tồn đếm thực tế ('.$get('unit').')')
                            ->required()->regex('/^\d{1,12}(?:\.\d{1,6})?$/D')->live(onBlur: true)
                            ->helperText('Đếm toàn bộ lượng thực có, kể cả lượng đang giữ cho đơn mở. Nhập dấu chấm nếu có phần thập phân.'),
                    ]),
                    Step::make('Đối chiếu và chốt')->schema([
                        Text::make(function (Get $get): string {
                            $counted = (string) $get('counted');
                            $expected = (string) $get('expected');
                            $quantity = '/^\d{1,12}(?:\.\d{1,6})?$/D';
                            if (! preg_match($quantity, $counted) || ! preg_match($quantity, $expected)) {
                                return 'Hãy nhập kết quả đếm thực tế.';
                            }
                            $reserved = (string) $get('reserved');
                            if (preg_match($quantity, $reserved) && BigDecimal::of($counted)->isLessThan($reserved)) {
                                return 'Tồn đếm thấp hơn lượng đang giữ. Kiểm tra các đơn mở trước khi chốt.';
                            }
                            $delta = BigDecimal::of($counted)->minus($expected);

                            $display = InventoryNumber::whole($delta);

                            return 'Chênh lệch: '.($delta->isPositive() && $display !== '0' ? '+' : '').$display.' '.$get('unit');
                        }),
                        TextInput::make('reason')->label('Lý do / tham chiếu phiếu đếm')->required()->maxLength(170),
                        Hidden::make('key')->required(),
                    ]),
                ])->action(fn (array $data) => DomainAction::run(
                    fn () => app(FoodInventory::class)->confirmCount(auth()->user(), $this->branch(), (int) $data['ingredient'], $data['expected'], (int) $data['watermark'], $data['counted'], $data['reason'], $data['key']),
                    'Đã chốt kiểm kê và ghi chênh lệch',
                )),
        ];
    }

    private function displayCountQuantity(mixed $value): string
    {
        return is_scalar($value) && preg_match('/^\d{1,14}(?:\.\d{1,6})?$/D', (string) $value)
            ? InventoryNumber::whole((string) $value)
            : '—';
    }

    private function countSnapshot(int $ingredient): array
    {
        $branchId = $this->branch()->id;
        $snapshot = DB::table('food_balances')->where('branch_id', $branchId)->where('ingredient_id', $ingredient)
            ->select('on_hand', 'reserved')->selectSub(DB::table('food_movements')
            ->where('branch_id', $branchId)->where('ingredient_id', $ingredient)->selectRaw('MAX(id)'), 'watermark')->first();

        return [
            'expected' => (string) ($snapshot?->on_hand ?? '0'),
            'reserved' => (string) ($snapshot?->reserved ?? '0'),
            'watermark' => (int) ($snapshot?->watermark ?? 0),
            'unit' => (string) DB::table('food_ingredients')->where('id', $ingredient)->value('unit'),
        ];
    }

    private function branch(): Branch
    {
        return BranchScope::resolve(auth()->user(), $this->branchId);
    }

    private function actionVariant(array $arguments): ProductVariant
    {
        $id = (int) ($arguments['variant'] ?? 0);
        abort_unless(isset($this->variants($this->branch())[$id]), 404);

        return ProductVariant::query()->findOrFail($id);
    }

    private function variants(Branch $branch): array
    {
        return ProductVariant::query()->join('products', 'products.id', '=', 'product_variants.product_id')
            ->where(fn ($query) => $query
                ->whereExists(fn ($menu) => $menu->selectRaw('1')->from('branch_menu_items')
                    ->whereColumn('branch_menu_items.product_id', 'products.id')->where('branch_id', $branch->id))
                ->orWhereExists(fn ($sales) => $sales->selectRaw('1')->from('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')
                    ->whereColumn('order_items.product_variant_id', 'product_variants.id')->where('orders.branch_id', $branch->id)))
            ->where(fn ($query) => $query->whereNull('products.branch_id')->orWhere('products.branch_id', $branch->id))
            ->when($this->productId, fn ($query) => $query->where('products.id', $this->productId))
            ->orderBy('products.name')->orderBy('product_variants.sort_order')
            ->get(['product_variants.id', 'product_variants.sku', 'product_variants.name', 'products.name as product_name'])
            ->mapWithKeys(fn (ProductVariant $variant) => [$variant->id => $variant->product_name.' · '.$variant->name.' ('.$variant->sku.')'])->all();
    }

    private function optionsForVariant(int|string|null $variant): array
    {
        if (! isset($this->variants($this->branch())[$variant])) {
            return [];
        }

        return DB::table('modifier_options')->join('modifier_groups', 'modifier_groups.id', '=', 'modifier_options.modifier_group_id')
            ->join('product_variants', 'product_variants.product_id', '=', 'modifier_groups.product_id')
            ->where('product_variants.id', $variant)->orderBy('modifier_options.name')
            ->pluck('modifier_options.name', 'modifier_options.id')->all();
    }
}
