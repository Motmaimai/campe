<?php

declare(strict_types=1);

namespace App\Filament\Resources\Products;

use App\Enums\User\Permission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\RelationManagers\ModifierGroupsRelationManager;
use App\Filament\Resources\Products\RelationManagers\VariantsRelationManager;
use App\Filament\Support\BranchPicker;
use App\Filament\Support\ScopedToUserBranches;
use App\Filament\Support\SentenceCaseLabels;
use App\Models\Product;
use App\Support\BranchScope;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class ProductResource extends Resource
{
    use ScopedToUserBranches;
    use SentenceCaseLabels;

    protected static ?string $modelLabel = 'món';

    protected static ?string $pluralModelLabel = 'món';

    protected static ?string $navigationLabel = 'Món';

    protected static ?string $model = Product::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBeaker;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Menu;

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        $isGlobal = fn () => (bool) auth()->user()?->hasPermission(Permission::CatalogManage);

        return $schema->columns(3)->components([
            Section::make('Món')->columnSpan(2)->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(120),
                Select::make('menu_category_id')->label('Danh mục')->relationship('category', 'name')->required()->preload(),
                BranchPicker::make('exclusive_branch_id')->label('Tình trạng phục vụ')
                    ->options(fn () => ($isGlobal() ? ['' => 'Danh mục chung (mọi chi nhánh đều có thể bán)'] : []) + collect(BranchScope::options(auth()->user()))->mapWithKeys(fn ($name, $id) => [$id => "Riêng chi nhánh {$name}"])->all())
                    ->default(fn () => $isGlobal() ? '' : BranchScope::defaultBranchId(auth()->user()))
                    ->required(fn () => ! $isGlobal())
                    ->selectablePlaceholder(false)
                    ->visibleOn('create')
                    ->dehydrated(),
                Textarea::make('description')->rows(3)->maxLength(1000)->columnSpanFull(),
            ]),
            Section::make('Hiển thị')->columnSpan(1)->schema([
                FileUpload::make('image_path')->label('Ảnh')->image()->disk('public')->directory('products')->visibility('public')
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(3072),
                Toggle::make('is_active')->label('Đang hoạt động')->default(true),
                TextInput::make('sort_order')->numeric()->integer()->default(0),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['category:id,name', 'branch:id,name', 'variants']))
            ->defaultSort('sort_order')
            ->columns([
                ImageColumn::make('image_path')->label('')->disk('public')->square()->imageSize(40),
                TextColumn::make('name')->searchable()->weight('medium')->description(fn (Product $p) => $p->category?->name),
                TextColumn::make('scope')->label('Danh mục món')->badge()
                    ->state(fn (Product $p) => $p->isShared() ? 'Dùng chung' : 'Chỉ có tại '.$p->branch?->name)
                    ->color(fn (Product $p) => $p->isShared() ? 'info' : 'warning'),
                TextColumn::make('prices')->state(fn (Product $p) => $p->variants->map(fn ($v) => $v->name.' '.format_money($v->price))->join(' · ')),
                IconColumn::make('is_active')->label('Đang hoạt động')->boolean(),
            ])
            ->filters([
                SelectFilter::make('menu_category_id')->label('Danh mục')->relationship('category', 'name'),
                TernaryFilter::make('shared')->label('Danh mục món')->trueLabel('Dùng chung')->falseLabel('Riêng chi nhánh')
                    ->queries(true: fn (Builder $query) => $query->whereNull('branch_id'), false: fn (Builder $query) => $query->whereNotNull('branch_id')),
            ])
            ->recordActions([EditAction::make()->visible(fn (Product $record) => auth()->user()->can('update', $record))]);
    }

    public static function getRelations(): array
    {
        return [VariantsRelationManager::class, ModifierGroupsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProducts::route('/'),
            'create' => CreateProduct::route('/create'),
            'edit' => EditProduct::route('/{record}/edit'),
        ];
    }
}
