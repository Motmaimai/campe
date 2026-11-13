<?php

declare(strict_types=1);

namespace App\Filament\Resources\AccommodationTypes\RelationManagers;

use App\Enums\Accommodation\AccommodationUnitStatus;
use App\Filament\Support\AuthorizesThroughOwner;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

/** Physical units. Only Active units count toward sellable inventory; retire instead of deleting. */
class UnitsRelationManager extends RelationManager
{
    use AuthorizesThroughOwner;

    protected static string $relationship = 'units';

    protected static ?string $title = 'Chỗ thực tế';

    protected function canDelete($record): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('code')->required()->maxLength(32)->alphaDash()
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('accommodation_type_id', $this->getOwnerRecord()->getKey())),
            TextInput::make('name')->required()->maxLength(120),
            Select::make('status')->options(AccommodationUnitStatus::class)->default(AccommodationUnitStatus::Active)->required()
                ->helperText('Chỗ đang bảo trì hoặc ngừng sử dụng sẽ không được bán.'),
            TextInput::make('notes')->maxLength(255),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')->searchable()->weight('medium'),
                TextColumn::make('name')->searchable(),
                TextColumn::make('status')->badge(),
                TextColumn::make('notes')->toggleable()->limit(40),
            ])
            ->headerActions([CreateAction::make()->label('Thêm chỗ')])
            ->recordActions([EditAction::make()])
            ->emptyStateHeading('Chưa có chỗ')
            ->emptyStateDescription('Loại chỗ ở này chưa thể đặt cho đến khi có ít nhất một chỗ đang hoạt động.');
    }
}
