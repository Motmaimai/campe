<?php

declare(strict_types=1);

namespace App\Filament\Resources\Branches\RelationManagers;

use App\Filament\Support\AuthorizesThroughOwner;
use App\Filament\Support\DomainAction;
use App\Models\BranchOpeningHour;
use App\Services\Branch\BranchService;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class OpeningHoursRelationManager extends RelationManager
{
    use AuthorizesThroughOwner;

    protected static string $relationship = 'openingHours';

    protected static ?string $title = 'Opening hours';

    protected function canCreate(): bool
    {
        return false; // one row per weekday is created with the branch
    }

    protected function canDelete($record): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Toggle::make('is_closed')->label('Closed all day')->live()->columnSpanFull(),
            TimePicker::make('opens_at')->seconds(false)->required(fn (Get $get) => ! $get('is_closed'))->hidden(fn (Get $get) => $get('is_closed')),
            TimePicker::make('closes_at')->seconds(false)->required(fn (Get $get) => ! $get('is_closed'))->hidden(fn (Get $get) => $get('is_closed'))
                ->after('opens_at'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('day_of_week')
            ->paginated(false)
            ->columns([
                TextColumn::make('day_of_week')->label('Day')->formatStateUsing(fn ($state, BranchOpeningHour $record) => $record->dayName()),
                TextColumn::make('hours')->state(fn (BranchOpeningHour $record) => $record->summary()),
            ])
            ->recordActions([
                EditAction::make()->using(function (BranchOpeningHour $record, array $data): BranchOpeningHour {
                    DomainAction::run(fn () => app(BranchService::class)->syncOpeningHours(auth()->user(), $this->getOwnerRecord(), [[
                        'day_of_week' => $record->day_of_week,
                        'is_closed' => (bool) ($data['is_closed'] ?? false),
                        'opens_at' => $data['opens_at'] ?? null,
                        'closes_at' => $data['closes_at'] ?? null,
                    ]]), 'Opening hours saved');

                    return $record->refresh();
                })->successNotification(null),
            ]);
    }
}
