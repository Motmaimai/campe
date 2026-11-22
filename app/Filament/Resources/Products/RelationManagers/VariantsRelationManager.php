<?php

declare(strict_types=1);

namespace App\Filament\Resources\Products\RelationManagers;

use App\Filament\Support\AuthorizesThroughOwner;
use App\Filament\Support\GenerateSku;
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

    protected static ?string $title = 'Cỡ & giá';

    protected function canDelete($record): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->required()->maxLength(60)->placeholder('Vừa, Lớn…'),
            TextInput::make('sku')->label('SKU')->required()->maxLength(64)->unique(ignoreRecord: true)
                ->suffixAction(GenerateSku::action('sku', 'product_variants', 'SKU', $this->getOwnerRecord()->name))
                ->helperText('Nhập mã hoặc bấm biểu tượng để tạo tự động.'),
            TextInput::make('price')->numeric()->required()->minValue(0)->maxValue(99999999)->suffix('₫'),
            TextInput::make('sort_order')->numeric()->integer()->default(0),
            Toggle::make('is_default')->label('Chọn sẵn'),
            Toggle::make('is_active')->label('Đang hoạt động')->default(true),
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
                IconColumn::make('is_default')->label('Mặc định')->boolean(),
                IconColumn::make('is_active')->label('Đang hoạt động')->boolean(),
            ])
            ->headerActions([CreateAction::make()->label('Thêm cỡ')])
            ->recordActions([EditAction::make()])
            ->emptyStateHeading('Chưa có cỡ')
            ->emptyStateDescription('Thêm ít nhất một cỡ có giá để khách có thể gọi món này.');
    }
}
