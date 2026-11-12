<?php

declare(strict_types=1);

namespace App\Filament\Resources\Provinces;

use App\Enums\Geography\Region;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Provinces\Pages\ManageProvinces;
use App\Filament\Support\SentenceCaseLabels;
use App\Models\Province;
use App\Services\Branch\ProvinceService;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Official list (code is immutable). Labels/region/order are editable for display only. */
class ProvinceResource extends Resource
{
    use SentenceCaseLabels;

    protected static ?string $modelLabel = 'tỉnh/thành';

    protected static ?string $pluralModelLabel = 'tỉnh/thành';

    protected static ?string $navigationLabel = 'Tỉnh/thành';

    protected static ?string $model = Province::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAsiaAustralia;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Platform;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('code')->disabled()->dehydrated(false),
            TextInput::make('name')->required()->maxLength(120),
            Select::make('region')->options(Region::class)->required(),
            TextInput::make('sort_order')->numeric()->integer(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount('branches'))
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('code')->sortable(),
                TextColumn::make('name')->searchable()->weight('medium'),
                TextColumn::make('type')->badge()->color('gray'),
                TextColumn::make('region')->badge()->color('gray'),
                TextColumn::make('branches_count')->label('Chi nhánh')->alignCenter(),
            ])
            ->filters([SelectFilter::make('region')->options(Region::class)])
            ->recordActions([EditAction::make()->after(fn () => app(ProvinceService::class)->flush())]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageProvinces::route('/')];
    }
}
