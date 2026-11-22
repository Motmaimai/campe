<?php

declare(strict_types=1);

namespace App\Filament\Resources\Amenities;

use App\Enums\Branch\AmenityScope;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Amenities\Pages\ManageAmenities;
use App\Filament\Support\SentenceCaseLabels;
use App\Models\Amenity;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class AmenityResource extends Resource
{
    use SentenceCaseLabels;

    protected static ?string $modelLabel = 'tiện ích';

    protected static ?string $pluralModelLabel = 'tiện ích';

    protected static ?string $navigationLabel = 'Tiện ích';

    protected static ?string $model = Amenity::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Branch;

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(80),
            TextInput::make('slug')->required()->alphaDash()->maxLength(100)->unique(ignoreRecord: true),
            Select::make('scope')->options(AmenityScope::class)->required()->default(AmenityScope::Both),
            TextInput::make('icon')->maxLength(64)->placeholder('heroicon-o-fire'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable()->weight('medium'),
                TextColumn::make('scope')->badge()->color('gray'),
                TextColumn::make('icon')->toggleable(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageAmenities::route('/')];
    }
}
