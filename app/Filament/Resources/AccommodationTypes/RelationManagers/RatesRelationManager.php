<?php

declare(strict_types=1);

namespace App\Filament\Resources\AccommodationTypes\RelationManagers;

use App\Filament\Support\AuthorizesThroughOwner;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Seasonal and special-date nightly prices. Highest priority wins on overlap; otherwise base price. */
class RatesRelationManager extends RelationManager
{
    use AuthorizesThroughOwner;

    protected static string $relationship = 'rates';

    protected static ?string $title = 'Seasonal & special-date rates';

    private const WEEKDAYS = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 0 => 'Sun'];

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->required()->maxLength(120)->columnSpanFull(),
            DatePicker::make('starts_on')->label('First night')->required()->native(false),
            DatePicker::make('ends_on')->label('Last night')->required()->native(false)->afterOrEqual('starts_on'),
            TextInput::make('nightly_price')->numeric()->minValue(0)->maxValue(999999999)->suffix('₫')->required(),
            TextInput::make('priority')->numeric()->integer()->default(10)->required()
                ->helperText('Higher wins when rates overlap (e.g. holidays 20, seasons 10, weekends 5).'),
            CheckboxList::make('weekdays')->label('Only on these nights (optional)')->options(self::WEEKDAYS)->columns(7)->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('starts_on')
            ->columns([
                TextColumn::make('name')->weight('medium'),
                TextColumn::make('starts_on')->label('From')->date('d M Y'),
                TextColumn::make('ends_on')->label('To')->date('d M Y'),
                TextColumn::make('weekdays')->label('Nights')->formatStateUsing(fn ($state) => $state ? collect((array) $state)->map(fn ($d) => self::WEEKDAYS[(int) $d] ?? $d)->join(', ') : 'Every night')->default('Every night'),
                TextColumn::make('nightly_price')->formatStateUsing(fn ($state) => format_money($state)),
                TextColumn::make('priority')->alignCenter(),
            ])
            ->headerActions([CreateAction::make()->label('Add rate')])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
