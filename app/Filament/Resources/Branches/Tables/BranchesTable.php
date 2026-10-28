<?php

declare(strict_types=1);

namespace App\Filament\Resources\Branches\Tables;

use App\Enums\Branch\BranchStatus;
use App\Enums\Branch\BranchType;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class BranchesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('province')->withCount(['accommodationTypes', 'members']))
            ->defaultSort('sort_order')
            ->columns([
                ImageColumn::make('cover_image_path')->label('')->disk('public')->square()->imageSize(44),
                TextColumn::make('name')->searchable()->sortable()->weight('medium')
                    ->description(fn ($record) => $record->province->name),
                TextColumn::make('type')->badge()->toggleable(),
                TextColumn::make('status')->badge()->sortable(),
                TextColumn::make('accommodation_types_count')->label('Stay types')->alignCenter(),
                TextColumn::make('members_count')->label('Team')->alignCenter()->toggleable(),
                IconColumn::make('accepts_reservations')->label('Bookings')->boolean()->toggleable(),
                IconColumn::make('accepts_orders')->label('Orders')->boolean()->toggleable(),
                IconColumn::make('is_featured')->label('Featured')->boolean()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')->since()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options(BranchStatus::class),
                SelectFilter::make('type')->options(BranchType::class),
                SelectFilter::make('province')->relationship('province', 'name')->searchable()->preload(),
            ])
            ->recordActions([EditAction::make()])
            ->emptyStateHeading('No branches yet')
            ->emptyStateDescription('Create the first Campe destination to start taking bookings.');
    }
}
