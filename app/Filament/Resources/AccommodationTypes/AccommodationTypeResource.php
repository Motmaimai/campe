<?php

declare(strict_types=1);

namespace App\Filament\Resources\AccommodationTypes;

use App\Enums\Accommodation\AccommodationKind;
use App\Enums\Accommodation\AccommodationStatus;
use App\Filament\NavigationGroup;
use App\Filament\Resources\AccommodationTypes\Pages\CreateAccommodationType;
use App\Filament\Resources\AccommodationTypes\Pages\EditAccommodationType;
use App\Filament\Resources\AccommodationTypes\Pages\ListAccommodationTypes;
use App\Filament\Resources\AccommodationTypes\RelationManagers\RatesRelationManager;
use App\Filament\Resources\AccommodationTypes\RelationManagers\UnitsRelationManager;
use App\Filament\Support\BranchPicker;
use App\Filament\Support\BranchPickerFilter;
use App\Filament\Support\ScopedToUserBranches;
use App\Filament\Support\SentenceCaseLabels;
use App\Models\AccommodationType;
use App\Support\BranchScope;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class AccommodationTypeResource extends Resource
{
    use ScopedToUserBranches;
    use SentenceCaseLabels;

    protected static ?string $pluralModelLabel = 'loại chỗ ở';

    protected static ?string $model = AccommodationType::class;

    protected static ?string $modelLabel = 'loại chỗ ở';

    protected static ?string $navigationLabel = 'Chỗ ở';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHomeModern;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Branch;

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Chỗ ở')
                ->columnSpan(2)
                ->columns(2)
                ->schema([
                    BranchPicker::make('branch_id')->label('Chi nhánh')
                        ->options(fn () => BranchScope::options(auth()->user()))
                        ->default(fn () => BranchScope::defaultBranchId(auth()->user()))
                        ->required()
                        ->visibleOn('create')
                        ->disabled(fn () => BranchScope::isSingleBranch(auth()->user()))
                        ->dehydrated(),
                    TextInput::make('name')->required()->maxLength(120),
                    TextInput::make('slug')->alphaDash()->maxLength(140)->helperText('Để trống để tự tạo.'),
                    Select::make('kind')->options(AccommodationKind::class)->required(),
                    Select::make('status')->options(AccommodationStatus::class)->default(AccommodationStatus::Active)->required(),
                    TextInput::make('max_guests')->numeric()->integer()->minValue(1)->maxValue(20)->required(),
                    TextInput::make('base_price')->label('Giá gốc mỗi đêm')->numeric()->minValue(0)->maxValue(999999999)->suffix('₫')->required(),
                    TextInput::make('bed_configuration')->maxLength(120),
                    TextInput::make('size_sqm')->label('Cỡ')->numeric()->integer()->minValue(1)->suffix('m²'),
                    Textarea::make('description')->rows(4)->maxLength(3000)->columnSpanFull(),
                ]),
            Section::make('Trình bày')
                ->columnSpan(1)
                ->schema([
                    FileUpload::make('cover_image_path')->label('Ảnh đại diện')
                        ->image()->disk('public')->directory('accommodation')->visibility('public')
                        ->preventFilePathTampering()
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(5120),
                    FileUpload::make('gallery_image_paths')->label('Thư viện ảnh')
                        ->image()->disk('public')->directory('accommodation')->visibility('public')
                        ->multiple()->reorderable()->maxFiles(12)->preventFilePathTampering()
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(5120)
                        ->helperText('Tối đa 12 ảnh bổ sung. Kéo để sắp xếp thứ tự hiển thị.'),
                    TextInput::make('sort_order')->numeric()->integer()->default(0),
                    CheckboxList::make('amenities')
                        ->relationship('amenities', 'name', fn (Builder $query) => $query->forAccommodation())
                        ->columns(1),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('branch:id,name')->withCount('sellableUnits'))
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name')->searchable()->weight('medium')->description(fn (AccommodationType $r) => $r->branch->name),
                TextColumn::make('kind')->badge(),
                TextColumn::make('max_guests')->label('Số khách')->alignCenter(),
                TextColumn::make('sellable_units_count')->label('Chỗ có thể bán')->alignCenter(),
                TextColumn::make('base_price')->label('Giá gốc / đêm')->formatStateUsing(fn ($state) => format_money($state))->sortable(),
                TextColumn::make('status')->badge(),
            ])
            ->filters([
                BranchPickerFilter::make('branch_id')->label('Chi nhánh')->options(fn () => BranchScope::options(auth()->user()))
                    ->visible(fn () => ! BranchScope::isSingleBranch(auth()->user())),
                SelectFilter::make('status')->options(AccommodationStatus::class),
                SelectFilter::make('kind')->options(AccommodationKind::class),
            ])
            ->recordActions([EditAction::make()])
            ->emptyStateHeading('Chưa có chỗ ở')
            ->emptyStateDescription('Thêm lều, nhà gỗ hoặc nhà vòm, sau đó tạo các chỗ thực tế.');
    }

    public static function getRelations(): array
    {
        return [UnitsRelationManager::class, RatesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAccommodationTypes::route('/'),
            'create' => CreateAccommodationType::route('/create'),
            'edit' => EditAccommodationType::route('/{record}/edit'),
        ];
    }
}
