<?php

declare(strict_types=1);

namespace App\Filament\Resources\InventoryTemplates;

use App\Enums\Handover\ItemCondition;
use App\Filament\NavigationGroup;
use App\Filament\Resources\InventoryTemplates\Pages\CreateInventoryTemplate;
use App\Filament\Resources\InventoryTemplates\Pages\EditInventoryTemplate;
use App\Filament\Resources\InventoryTemplates\Pages\ListInventoryTemplates;
use App\Filament\Support\BranchPicker;
use App\Filament\Support\DomainAction;
use App\Models\AccommodationType;
use App\Models\AccommodationUnit;
use App\Models\InventoryTemplate;
use App\Services\Handover\InventoryTemplateService;
use App\Support\BranchScope;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Inventory checklists used by the digital room handover (Branch Admin: inventory.manage). */
class InventoryTemplateResource extends Resource
{
    protected static ?string $model = InventoryTemplate::class;

    protected static ?string $modelLabel = 'mẫu kiểm kê';

    protected static ?string $pluralModelLabel = 'mẫu kiểm kê tài sản';

    protected static ?string $navigationLabel = 'Mẫu kiểm kê tài sản';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Branch;

    protected static ?int $navigationSort = 3;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->forUserScope(auth()->user());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Áp dụng cho')->columns(2)->schema([
                BranchPicker::make('branch_id')->label('Chi nhánh')->required()->live()
                    ->options(fn () => BranchScope::options(auth()->user()))
                    ->default(fn () => BranchScope::defaultBranchId(auth()->user()))
                    ->disabled(fn () => BranchScope::isSingleBranch(auth()->user()))->dehydrated(),
                TextInput::make('name')->label('Tên mẫu')->required()->maxLength(120)->placeholder('VD: Lều glamping tiêu chuẩn'),
                Select::make('accommodation_type_id')->label('Loại chỗ ở')->required()->live()
                    ->options(fn (Get $get) => AccommodationType::query()->where('branch_id', $get('branch_id'))->orderBy('name')->pluck('name', 'id')),
                Select::make('accommodation_unit_id')->label('Chỗ cụ thể (tùy chọn)')
                    ->helperText('Để trống: áp dụng cho mọi chỗ của loại này. Mẫu cho chỗ cụ thể được ưu tiên.')
                    ->options(fn (Get $get) => AccommodationUnit::query()->where('accommodation_type_id', $get('accommodation_type_id'))->orderBy('name')->pluck('name', 'id')),
                Toggle::make('is_active')->label('Đang sử dụng')->default(true),
            ]),
            Section::make('Danh sách tài sản')->schema([
                Repeater::make('items')->hiddenLabel()->defaultItems(1)->reorderable()->collapsible()
                    ->itemLabel(fn (array $state): ?string => $state['name'] ?? null)
                    ->columns(6)
                    ->schema([
                        TextInput::make('name')->label('Tên tài sản')->required()->maxLength(120)->columnSpan(2),
                        TextInput::make('category')->label('Danh mục')->maxLength(60)->placeholder('Thiết bị, Đồ vải…'),
                        TextInput::make('standard_quantity')->label('SL chuẩn')->numeric()->minValue(0)->maxValue(999)->default(1)->required(),
                        TextInput::make('unit')->label('Đơn vị')->maxLength(20)->default('cái'),
                        Select::make('expected_condition')->label('Tình trạng chuẩn')->options(ItemCondition::class)->default(ItemCondition::Good->value),
                        Toggle::make('is_required')->label('Bắt buộc kiểm tra')->default(true)->columnSpan(2),
                        TextInput::make('notes')->label('Ghi chú')->maxLength(255)->columnSpan(4),
                    ]),
            ]),
            Section::make('Điều khoản đã phê duyệt')->schema([
                Textarea::make('terms')->hiddenLabel()->rows(4)->maxLength(4000)
                    ->helperText('Hiển thị trong biên bản. Để trống: dùng điều khoản mặc định (chỉ xác nhận hiện trạng, không có điều khoản bồi thường).'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['branch:id,name', 'accommodationType:id,name', 'accommodationUnit:id,name'])->withCount('items'))
            ->columns([
                TextColumn::make('name')->label('Tên mẫu')->searchable(),
                TextColumn::make('branch.name')->label('Chi nhánh'),
                TextColumn::make('accommodationType.name')->label('Loại chỗ ở'),
                TextColumn::make('accommodationUnit.name')->label('Chỗ cụ thể')->placeholder('Mọi chỗ'),
                TextColumn::make('items_count')->label('Số mục'),
                IconColumn::make('is_active')->label('Dùng')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->using(fn (InventoryTemplate $record): bool => DomainAction::run(
                    fn () => app(InventoryTemplateService::class)->delete(auth()->user(), $record), 'Đã xóa mẫu kiểm kê')),
            ])
            ->stackedOnMobile();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInventoryTemplates::route('/'),
            'create' => CreateInventoryTemplate::route('/create'),
            'edit' => EditInventoryTemplate::route('/{record}/edit'),
        ];
    }
}
