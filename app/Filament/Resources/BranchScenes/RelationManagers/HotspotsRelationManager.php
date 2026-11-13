<?php

declare(strict_types=1);

namespace App\Filament\Resources\BranchScenes\RelationManagers;

use App\Enums\Experience\HotspotKind;
use App\Filament\Support\AuthorizesThroughOwner;
use App\Models\AccommodationType;
use App\Models\AccommodationUnit;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Positions are scene units on a ground plane centered at 0,0 (≈ metres), y = height. */
class HotspotsRelationManager extends RelationManager
{
    use AuthorizesThroughOwner;

    protected static string $relationship = 'hotspots';

    protected static ?string $title = 'Điểm tương tác';

    public function form(Schema $schema): Schema
    {
        $branchId = fn () => $this->getOwnerRecord()->branch_id;

        return $schema->columns(3)->components([
            Select::make('kind')->options(HotspotKind::class)->required()->live(),
            TextInput::make('label')->required()->maxLength(80)->columnSpan(2),
            Textarea::make('description')->rows(2)->maxLength(500)->columnSpanFull(),
            TextInput::make('position_x')->label('X')->numeric()->required()->minValue(-60)->maxValue(60),
            TextInput::make('position_y')->label('Y (độ cao)')->numeric()->default(0)->minValue(0)->maxValue(30),
            TextInput::make('position_z')->label('Z')->numeric()->required()->minValue(-60)->maxValue(60),
            Select::make('accommodation_type_id')->label('Chỗ ở liên kết')
                ->options(fn () => AccommodationType::query()->where('branch_id', $branchId())->pluck('name', 'id'))
                ->visible(fn (Get $get) => $get('kind') === HotspotKind::Accommodation->value || $get('kind') === HotspotKind::Accommodation)
                ->live()
                ->in(fn () => AccommodationType::query()->where('branch_id', $branchId())->pluck('id')->all()),
            Select::make('accommodation_unit_id')->label('Chỗ cụ thể (không bắt buộc)')
                ->options(fn (Get $get) => $get('accommodation_type_id')
                    ? AccommodationUnit::query()->where('accommodation_type_id', $get('accommodation_type_id'))->pluck('name', 'id') : [])
                ->visible(fn (Get $get) => filled($get('accommodation_type_id')))
                ->in(fn (Get $get) => AccommodationUnit::query()->where('accommodation_type_id', $get('accommodation_type_id'))->pluck('id')->all()),
            TextInput::make('sort_order')->numeric()->integer()->default(0),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->columns([
                TextColumn::make('label')->weight('medium'),
                TextColumn::make('kind')->badge()->color('gray'),
                TextColumn::make('position')->state(fn ($record) => sprintf('%.0f, %.0f, %.0f', $record->position_x, $record->position_y, $record->position_z)),
                TextColumn::make('accommodationType.name')->label('Lưu trú liên kết')->placeholder('—'),
            ])
            ->headerActions([CreateAction::make()->label('Thêm điểm tương tác')])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
