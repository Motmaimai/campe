<?php

declare(strict_types=1);

namespace App\Filament\Resources\Branches\RelationManagers;

use App\Filament\Support\AuthorizesThroughOwner;
use Filament\Actions\AttachAction;
use Filament\Actions\DetachAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class AmenitiesRelationManager extends RelationManager
{
    use AuthorizesThroughOwner;

    protected static string $relationship = 'amenities';

    protected static ?string $title = 'Facilities & amenities';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([TextColumn::make('name')->searchable()])
            ->headerActions([
                AttachAction::make()->preloadRecordSelect()->multiple()
                    ->recordSelectOptionsQuery(fn (Builder $query) => $query->forBranches()),
            ])
            ->recordActions([DetachAction::make()]);
    }
}
