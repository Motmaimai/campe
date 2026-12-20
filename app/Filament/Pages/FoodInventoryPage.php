<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\Inventory\MovementKind;
use App\Enums\Inventory\StockControlMode;
use App\Enums\User\Permission;
use App\Exceptions\Domain\DomainException;
use App\Filament\NavigationGroup;
use App\Filament\Support\DomainAction;
use App\Filament\Support\GenerateSku;
use App\Models\Branch;
use App\Services\Inventory\FoodInventory;
use App\Services\Inventory\InventoryHistory;
use App\Services\Inventory\InventoryOverview;
use App\Services\Inventory\UsageReconciliation;
use App\Support\BranchScope;
use App\Support\InventoryNumber;
use BackedEnum;
use Brick\Math\BigDecimal;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use UnitEnum;

/**
 * Kho nguyên liệu: stock with quick receipt / waste / count, the recipe
 * editor (RecipeEditor), shrinkage reconciliation from stocktakes and the
 * stock ledger. All writes go through FoodInventory.
 */
final class FoodInventoryPage extends Page
{
    private const QUANTITY = '/^\d{1,12}(?:[.,]\d{1,6})?$/D';

    protected static ?string $slug = 'food-inventory';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Menu;

    protected static ?string $navigationLabel = 'Kho nguyên liệu';

    protected static ?string $title = 'Kho nguyên liệu';

    protected string $view = 'filament.pages.food-inventory';

    public ?string $branchId = null;

    #[Locked]
    public ?int $productId = null;

    #[Locked]
    public string $workArea = 'stock';

    public string $stockFilter = 'all';

    public string $stockSearch = '';

    public ?string $usageFrom = null;

    public ?string $usageTo = null;

    public ?int $usageDetail = null;

    public string $historyKind = '';

    public ?string $historyIngredient = null;

    public ?string $historyFrom = null;

    public ?string $historyTo = null;

    public string $historySearch = '';

    public int $historyPage = 1;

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

    public function openWorkArea(string $area): void
    {
        if (in_array($area, ['stock', 'recipe', 'usage', 'history'], true)) {
            $this->workArea = $area;
        }
    }

    public function filterStock(string $filter): void
    {
        $this->stockFilter = in_array($filter, ['all', 'low', 'out', 'unchecked'], true) ? $filter : 'all';
        $this->workArea = 'stock';
    }

    public function updatedBranchId(): void
    {
        $this->usageDetail = null;
        $this->historyPage = 1;
        $this->usagePeriod('7days');
    }

    /** Quick periods for the reconciliation: yesterday, last 7 days or this month (business days). */
    public function usagePeriod(string $preset): void
    {
        if (blank($this->branchId)) {
            return;
        }
        $today = $this->branch()->today();
        [$from, $to] = match ($preset) {
            'yesterday' => [$today->subDay(), $today->subDay()],
            'month' => [$today->startOfMonth(), $today],
            default => [$today->subDays(6), $today],
        };
        $this->usageFrom = $from->toDateString();
        $this->usageTo = $to->toDateString();
        $this->usageDetail = null;
    }

    public function toggleUsageDetail(int $ingredient): void
    {
        $this->usageDetail = $this->usageDetail === $ingredient ? null : $ingredient;
    }

    public function updated(string $property): void
    {
        if (str_starts_with($property, 'history') && $property !== 'historyPage') {
            $this->historyPage = 1;
        }
    }

    public function historyGo(int $page): void
    {
        $this->historyPage = max(1, $page);
    }

    protected function getViewData(): array
    {
        $user = auth()->user();
        $branches = BranchScope::options($user);
        $branch = $this->branchId ? $this->branch() : null;
        if (! $branch) {
            return ['branches' => $branches, 'selectedBranch' => null, 'stock' => collect(), 'kpis' => null, 'mode' => StockControlMode::Off];
        }

        $overview = app(InventoryOverview::class);
        $stock = $overview->stock($user, $branch);
        $search = mb_strtolower(trim($this->stockSearch));
        $visible = $stock
            ->when($search !== '', fn ($rows) => $rows->filter(fn (object $row) => str_contains(mb_strtolower($row->name.' '.$row->code), $search)))
            ->when($this->stockFilter === 'low', fn ($rows) => $rows->where('status', InventoryOverview::STATUS_LOW))
            ->when($this->stockFilter === 'out', fn ($rows) => $rows->whereIn('status', [InventoryOverview::STATUS_OUT, InventoryOverview::STATUS_NEGATIVE]))
            ->when($this->stockFilter === 'unchecked', fn ($rows) => $rows->where('checked', false))
            ->sortBy(fn (object $row) => [match ($row->status) {
                InventoryOverview::STATUS_NEGATIVE => 0, InventoryOverview::STATUS_OUT => 1, InventoryOverview::STATUS_LOW => 2, default => 3,
            }, $row->name]);

        $usage = collect();
        $usageError = null;
        $usageDetail = collect();
        if ($this->workArea === 'usage' && $this->usageFrom && $this->usageTo) {
            try {
                $reconciliation = app(UsageReconciliation::class);
                $usage = $reconciliation->report($user, $branch, $this->usageFrom, $this->usageTo);
                if ($this->usageDetail) {
                    $usageDetail = $reconciliation->detail($user, $branch, $this->usageDetail, $this->usageFrom, $this->usageTo);
                }
            } catch (DomainException $e) {
                $usageError = $e->getMessage();
            }
        }

        return [
            'branches' => $branches,
            'selectedBranch' => $branch,
            'mode' => app(FoodInventory::class)->mode($branch->id),
            'stock' => $visible->values(),
            'kpis' => $overview->kpis($branch, $stock),
            'usage' => $usage,
            'usageError' => $usageError,
            'usageDetailRows' => $usageDetail,
            'history' => $this->workArea === 'history' ? app(InventoryHistory::class)->ledger($user, $branch, $this->historyFilters(), $this->historyPage) : null,
            'historyTotals' => $this->workArea === 'history' ? app(InventoryHistory::class)->totals($user, $branch, $this->historyFilters()) : null,
            'ingredientNames' => $stock->pluck('name', 'ingredient_id'),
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
        $ingredientSelect = fn () => Select::make('ingredient')->label('Nguyên liệu')->required()->searchable()
            ->options(fn () => DB::table('food_ingredients')->where('tracked', true)->orderBy('name')->get(['id', 'name', 'unit'])
                ->mapWithKeys(fn (object $row) => [$row->id => $row->name.' ('.$row->unit.')']));

        return [
            Action::make('ingredient')->label('Thêm nguyên liệu')->icon(Heroicon::OutlinedPlus)->color('gray')
                ->visible(fn () => auth()->user()->isSuperAdmin())
                ->schema([
                    TextInput::make('name')->label('Tên')->required()->maxLength(255),
                    TextInput::make('code')->label('Mã nguyên liệu (SKU)')->required()->maxLength(40)
                        ->suffixAction(GenerateSku::action('code', 'food_ingredients', 'NVL'))
                        ->helperText('Nhập mã hoặc bấm biểu tượng để tạo tự động.'),
                    TextInput::make('unit')->label('Đơn vị tính tồn')->placeholder('g, ml, cái')->required()->maxLength(24)
                        ->helperText('Đơn vị nhỏ nhất dùng khi pha. Ví dụ cà phê tính bằng g, sữa tính bằng ml.'),
                    Toggle::make('tracked')->label('Theo dõi tồn kho')->default(true)
                        ->helperText('Tắt cho thứ không cần đếm (nước lọc, đá) — vẫn dùng được trong công thức để tính giá vốn.'),
                ])->action(fn (array $data) => DomainAction::run(
                    fn () => app(FoodInventory::class)->createIngredient(auth()->user(), strtoupper($data['code']), trim($data['name']), trim($data['unit']), (bool) $data['tracked']),
                    'Đã thêm nguyên liệu',
                )),
            Action::make('editIngredient')->label('Sửa nguyên liệu')->visible(fn () => auth()->user()->isSuperAdmin())
                ->fillForm(fn (array $arguments) => (array) (DB::table('food_ingredients')->where('id', (int) ($arguments['ingredient'] ?? 0))->first(['name', 'unit', 'tracked']) ?? abort(404)))
                ->schema([
                    TextInput::make('name')->label('Tên')->required()->maxLength(255),
                    TextInput::make('unit')->label('Đơn vị tính tồn')->required()->maxLength(24)->helperText('Chỉ đổi được khi chưa có biến động kho.'),
                    Toggle::make('tracked')->label('Theo dõi tồn kho'),
                ])->action(fn (array $data, array $arguments) => DomainAction::run(
                    fn () => app(FoodInventory::class)->updateIngredient(auth()->user(), (int) $arguments['ingredient'], trim($data['name']), trim($data['unit']), (bool) $data['tracked']),
                    'Đã cập nhật nguyên liệu',
                )),
            Action::make('receive')->label('Nhập hàng')->icon(Heroicon::OutlinedArrowDownTray)->visible(fn () => filled($this->branchId))
                ->modalDescription('Ghi hàng mới về hoặc tồn đầu kỳ. Giá trị nhập dùng để tính giá vốn bình quân.')
                ->fillForm(fn (array $arguments) => ['ingredient' => $arguments['ingredient'] ?? null, 'key' => (string) Str::uuid(), 'reason' => 'Nhập hàng'])
                ->schema([
                    $ingredientSelect(),
                    TextInput::make('quantity')->label(fn (Get $get) => 'Số lượng ('.$this->unit($get('ingredient')).')')->required()->regex(self::QUANTITY),
                    TextInput::make('value')->label('Tổng tiền nhập (₫)')->required()->regex(self::QUANTITY)->helperText('Tổng tiền của cả lô, không phải đơn giá.'),
                    TextInput::make('reason')->label('Ghi chú / số phiếu')->required()->maxLength(255),
                    Hidden::make('key'),
                ])->action(fn (array $data) => DomainAction::run(
                    fn () => app(FoodInventory::class)->post(auth()->user(), $this->branch(), (int) $data['ingredient'], MovementKind::Receipt,
                        $this->decimal($data['quantity']), $this->decimal($data['value']), $data['reason'], $data['key']),
                    'Đã nhập kho',
                )),
            Action::make('waste')->label('Báo hao hụt')->icon(Heroicon::OutlinedTrash)->color('gray')->visible(fn () => filled($this->branchId))
                ->modalDescription('Ghi nguyên liệu hỏng, đổ vỡ, hết hạn. Giá trị tính theo giá vốn bình quân.')
                ->fillForm(fn (array $arguments) => ['ingredient' => $arguments['ingredient'] ?? null, 'key' => (string) Str::uuid()])
                ->schema([
                    $ingredientSelect(),
                    TextInput::make('quantity')->label(fn (Get $get) => 'Số lượng ('.$this->unit($get('ingredient')).')')->required()->regex(self::QUANTITY),
                    TextInput::make('reason')->label('Lý do')->placeholder('Hỏng, đổ vỡ, hết hạn…')->required()->maxLength(255),
                    Hidden::make('key'),
                ])->action(fn (array $data) => DomainAction::run(
                    fn () => app(FoodInventory::class)->post(auth()->user(), $this->branch(), (int) $data['ingredient'], MovementKind::Waste,
                        $this->decimal($data['quantity']), '0', $data['reason'], $data['key']),
                    'Đã ghi hao hụt',
                )),
            Action::make('minLevel')->label('Mức tối thiểu')->visible(fn () => filled($this->branchId))
                ->modalDescription('Khi lượng còn bán được xuống tới mức này, nguyên liệu được đánh dấu "Sắp hết". Để trống để tắt.')
                ->fillForm(fn (array $arguments) => ['level' => ($level = DB::table('food_balances')->where('branch_id', $this->branch()->id)
                    ->where('ingredient_id', (int) ($arguments['ingredient'] ?? 0))->value('min_level')) === null ? null : (string) BigDecimal::of((string) $level)->strippedOfTrailingZeros()])
                ->schema([TextInput::make('level')->label('Mức tối thiểu (theo đơn vị tính tồn)')->regex(self::QUANTITY)])
                ->action(fn (array $data, array $arguments) => DomainAction::run(
                    fn () => app(FoodInventory::class)->setMinLevel(auth()->user(), $this->branch(), (int) $arguments['ingredient'],
                        filled($data['level'] ?? null) ? $this->decimal((string) $data['level']) : null),
                    'Đã lưu mức tối thiểu',
                )),
            Action::make('mode')->label('Chế độ trừ kho')->icon(Heroicon::OutlinedAdjustmentsHorizontal)->color('gray')->visible(fn () => filled($this->branchId))
                ->fillForm(fn () => ['mode' => app(FoodInventory::class)->mode($this->branch()->id)->value])
                ->schema([
                    Radio::make('mode')->label('Khi bán hàng')->options(StockControlMode::class)->required()->live(),
                    Text::make(fn () => 'Lưu ý: '.app(InventoryOverview::class)->kpis($this->branch(), collect())['missing'].' size đang bán chưa có công thức sẽ tạm hết món.')
                        ->visible(fn (Get $get) => in_array($get('mode'), [StockControlMode::Enforce, StockControlMode::Enforce->value], true)
                            && app(InventoryOverview::class)->kpis($this->branch(), collect())['missing'] > 0),
                ])->action(fn (array $data) => DomainAction::run(
                    fn () => app(FoodInventory::class)->setMode(auth()->user(), $this->branch(), $data['mode'] instanceof StockControlMode ? $data['mode'] : StockControlMode::from($data['mode'])),
                    'Đã lưu chế độ trừ kho',
                )),
            Action::make('countSheet')->label('Phiếu kiểm kê')->icon(Heroicon::OutlinedClipboardDocumentList)->color('gray')->visible(fn () => filled($this->branchId))
                ->modalHeading('Phiếu kiểm kê nhiều nguyên liệu')
                ->modalDescription('Nhập số đếm thực tế, kể cả hàng đang giữ cho đơn mở. Để trống những nguyên liệu không đếm.')
                ->modalSubmitActionLabel('Chốt kiểm kê')
                ->fillForm(fn () => ['snapshot' => json_encode($this->countSnapshots(), JSON_THROW_ON_ERROR), 'key' => Str::lower(Str::random(12)), 'reason' => 'Kiểm kê cuối ngày'])
                ->schema(fn () => [
                    Hidden::make('snapshot'),
                    Hidden::make('key'),
                    ...collect($this->countSnapshots())->map(fn (array $row, int $id) => TextInput::make('counts.'.$id)
                        ->label($row['name'].' ('.$row['unit'].')')->regex(self::QUANTITY)
                        ->helperText('Sổ: '.InventoryNumber::quantity($row['expected']))->inlineLabel())->values()->all(),
                    TextInput::make('reason')->label('Ghi chú phiếu')->required()->maxLength(120),
                ])
                ->action(function (array $data): void {
                    $snapshot = json_decode((string) $data['snapshot'], true, flags: JSON_THROW_ON_ERROR);
                    $done = 0;
                    $failed = [];
                    foreach ($data['counts'] ?? [] as $id => $counted) {
                        if (blank($counted) || ! isset($snapshot[$id])) {
                            continue;
                        }
                        try {
                            app(FoodInventory::class)->confirmCount(auth()->user(), $this->branch(), (int) $id, $snapshot[$id]['expected'],
                                $snapshot[$id]['watermark'], $this->decimal((string) $counted), $data['reason'], $data['key'].'-'.$id);
                            $done++;
                        } catch (DomainException|AuthorizationException $e) {
                            $failed[] = $snapshot[$id]['name'].': '.$e->getMessage();
                        }
                    }
                    Notification::make()->title('Đã chốt '.$done.' nguyên liệu')->body($failed ? implode("\n", $failed) : null)
                        ->{$failed ? 'warning' : 'success'}()->send();
                }),
            Action::make('count')->label('Kiểm kê')->visible(fn () => filled($this->branchId))
                ->modalHeading('Kiểm kê nguyên liệu')
                ->modalDescription('Đếm lượng thực có, kiểm tra chênh lệch rồi xác nhận ghi sổ.')
                ->modalSubmitActionLabel('Xác nhận ghi sổ')
                ->fillForm(fn (array $arguments) => [
                    'key' => (string) Str::uuid(),
                    ...(isset($arguments['ingredient'])
                        ? ['ingredient' => (int) $arguments['ingredient'], ...$this->countSnapshot((int) $arguments['ingredient'])]
                        : []),
                ])
                ->steps([
                    Step::make('Chọn nguyên liệu')->schema([
                        $ingredientSelect()->live()
                            ->afterStateUpdated(function ($state, Set $set): void {
                                foreach ($this->countSnapshot((int) $state) as $field => $value) {
                                    $set($field, $value);
                                }
                            }),
                        Hidden::make('watermark'),
                        Hidden::make('expected')->required(),
                        Text::make(fn (Get $get) => 'Tồn trên sổ lúc bắt đầu đếm: '.$this->displayQuantity($get('expected')).' '.$get('unit'))
                            ->visible(fn (Get $get) => filled($get('ingredient'))),
                        Text::make(fn (Get $get) => 'Đang giữ cho đơn chưa pha: '.$this->displayQuantity($get('reserved')).' '.$get('unit'))
                            ->visible(fn (Get $get) => filled($get('ingredient'))),
                        Hidden::make('reserved'),
                        Hidden::make('unit'),
                    ]),
                    Step::make('Đếm thực tế')->schema([
                        TextInput::make('counted')->label(fn (Get $get) => 'Số đếm thực tế ('.$get('unit').')')
                            ->required()->regex(self::QUANTITY)->live(onBlur: true)
                            ->helperText('Đếm toàn bộ lượng đang có, kể cả phần đang giữ cho đơn chưa pha.'),
                    ]),
                    Step::make('Đối chiếu và chốt')->schema([
                        Text::make(function (Get $get): string {
                            $counted = $this->decimal((string) $get('counted'));
                            $expected = (string) $get('expected');
                            if (! preg_match(self::QUANTITY, $counted) || ! preg_match('/^-?\d{1,14}(?:\.\d{1,6})?$/D', $expected)) {
                                return 'Hãy nhập kết quả đếm thực tế.';
                            }
                            $delta = BigDecimal::of($counted)->minus($expected);

                            return match (true) {
                                $delta->isZero() => 'Khớp sổ — không có chênh lệch.',
                                $delta->isNegative() => 'Thiếu '.InventoryNumber::quantity($delta->abs()).' '.$get('unit').' so với sổ (ghi là thất thoát).',
                                default => 'Thừa '.InventoryNumber::quantity($delta).' '.$get('unit').' so với sổ.',
                            };
                        }),
                        TextInput::make('reason')->label('Ghi chú phiếu đếm')->required()->maxLength(170),
                        Hidden::make('key')->required(),
                    ]),
                ])->action(fn (array $data) => DomainAction::run(
                    fn () => app(FoodInventory::class)->confirmCount(auth()->user(), $this->branch(), (int) $data['ingredient'], $data['expected'],
                        (int) $data['watermark'], $this->decimal((string) $data['counted']), $data['reason'], $data['key']),
                    'Đã chốt kiểm kê',
                )),
        ];
    }

    private function historyFilters(): array
    {
        return [
            'kind' => $this->historyKind, 'ingredient' => $this->historyIngredient ? (int) $this->historyIngredient : null,
            'from' => $this->historyFrom, 'to' => $this->historyTo, 'search' => $this->historySearch,
        ];
    }

    /** Accepts "7,5" as well as "7.5". */
    private function decimal(string $value): string
    {
        return str_replace(',', '.', trim($value));
    }

    private function displayQuantity(mixed $value): string
    {
        return is_scalar($value) && preg_match('/^-?\d{1,14}(?:\.\d{1,6})?$/D', (string) $value)
            ? InventoryNumber::quantity((string) $value)
            : '—';
    }

    private function unit(mixed $ingredient): string
    {
        return filled($ingredient) ? (string) DB::table('food_ingredients')->where('id', (int) $ingredient)->value('unit') : 'đơn vị gốc';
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

    /** @return array<int, array{name: string, unit: string, expected: string, watermark: int}> */
    private function countSnapshots(): array
    {
        $branchId = $this->branch()->id;

        return DB::table('food_ingredients as i')
            ->leftJoin('food_balances as b', fn ($join) => $join->on('b.ingredient_id', '=', 'i.id')->where('b.branch_id', $branchId))
            ->where('i.tracked', true)->orderBy('i.name')
            ->select('i.id', 'i.name', 'i.unit', 'b.on_hand')
            ->selectSub(DB::table('food_movements as m')->selectRaw('MAX(m.id)')->where('m.branch_id', $branchId)->whereColumn('m.ingredient_id', 'i.id'), 'watermark')
            ->get()->mapWithKeys(fn (object $row) => [(int) $row->id => [
                'name' => $row->name, 'unit' => $row->unit, 'expected' => (string) ($row->on_hand ?? '0'), 'watermark' => (int) ($row->watermark ?? 0),
            ]])->all();
    }

    private function branch(): Branch
    {
        return BranchScope::resolve(auth()->user(), $this->branchId);
    }
}
