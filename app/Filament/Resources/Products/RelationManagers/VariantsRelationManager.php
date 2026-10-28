<?php

declare(strict_types=1);

namespace App\Filament\Resources\Products\RelationManagers;

use App\Filament\Support\AuthorizesThroughOwner;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Variants are never deleted (order history snapshots their SKU); deactivate them instead. */
class VariantsRelationManager extends RelationManager
{
    use AuthorizesThroughOwner;

    protected static string $relationship = 'variants';

    protected static ?string $title = 'Sizes & prices';

    protected function canDelete($record): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->required()->maxLength(60)->placeholder('Regular, Large…'),
            TextInput::make('sku')->label('SKU')->required()->maxLength(64)->unique(ignoreRecord: true),
            TextInput::make('price')->numeric()->required()->minValue(0)->maxValue(99999999)->suffix('₫'),
            TextInput::make('sort_order')->numeric()->integer()->default(0),
            Toggle::make('is_default')->label('Pre-selected'),
            Toggle::make('is_active')->label('Active')->default(true),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name')->weight('medium'),
                TextColumn::make('sku')->label('SKU'),
                TextColumn::make('price')->formatStateUsing(fn ($state) => format_money($state)),
                IconColumn::make('is_default')->label('Default')->boolean(),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->headerActions([CreateAction::make()->label('Add size')])
            ->recordActions([EditAction::make()])
            ->emptyStateHeading('No sizes yet')
            ->emptyStateDescription('Add at least one size with a price so customers can order this product.');
    }
}
