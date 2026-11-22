<?php

declare(strict_types=1);

namespace App\Filament\Resources\MenuCategories;

use App\Filament\NavigationGroup;
use App\Filament\Resources\MenuCategories\Pages\ManageMenuCategories;
use App\Filament\Support\SentenceCaseLabels;
use App\Models\MenuCategory;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class MenuCategoryResource extends Resource
{
    use SentenceCaseLabels;

    protected static ?string $modelLabel = 'danh mục món';

    protected static ?string $pluralModelLabel = 'danh mục món';

    protected static ?string $navigationLabel = 'Danh mục món';

    protected static ?string $model = MenuCategory::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Menu;

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(80),
            TextInput::make('slug')->required()->alphaDash()->maxLength(100)->unique(ignoreRecord: true),
            TextInput::make('description')->maxLength(255)->columnSpanFull(),
            TextInput::make('sort_order')->numeric()->integer()->default(0),
            Toggle::make('is_active')->default(true)->inline(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->modifyQueryUsing(fn ($query) => $query->withCount('products'))
            ->columns([
                TextColumn::make('name')->weight('medium')->description(fn (MenuCategory $c) => $c->description),
                TextColumn::make('products_count')->label('Món')->alignCenter(),
                IconColumn::make('is_active')->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageMenuCategories::route('/')];
    }
}
