<?php

declare(strict_types=1);

namespace App\Filament\Resources\Products\RelationManagers;

use App\Enums\Menu\ModifierSelection;
use App\Filament\Support\AuthorizesThroughOwner;
use App\Models\ModifierGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ModifierGroupsRelationManager extends RelationManager
{
    use AuthorizesThroughOwner;

    protected static string $relationship = 'modifierGroups';

    protected static ?string $title = 'Tùy chọn & topping';

    public function form(Schema $schema): Schema
    {
        return $schema->columns(4)->components([
            TextInput::make('name')->required()->maxLength(60)->placeholder('Nhiệt độ, Độ ngọt, Topping…')->columnSpan(2),
            Select::make('selection')->options(ModifierSelection::class)->default(ModifierSelection::Single)->required(),
            TextInput::make('max_selections')->numeric()->integer()->minValue(1)->maxValue(10)->label('Số lựa chọn tối đa'),
            Toggle::make('is_required')->label('Khách bắt buộc chọn')->columnSpanFull(),
            Repeater::make('options')->relationship()->columnSpanFull()->columns(3)->orderColumn('sort_order')
                ->schema([
                    TextInput::make('name')->required()->maxLength(60),
                    TextInput::make('price_delta')->label('Thay đổi giá')->numeric()->default(0)->minValue(-9999999)->maxValue(9999999)->suffix('₫'),
                    Toggle::make('is_active')->label('Còn phục vụ')->default(true)->inline(false),
                ])
                ->minItems(1)
                ->defaultItems(1),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->modifyQueryUsing(fn ($query) => $query->with('options'))
            ->columns([
                TextColumn::make('name')->weight('medium'),
                TextColumn::make('selection')->badge()->color('gray'),
                IconColumn::make('is_required')->label('Bắt buộc')->boolean(),
                TextColumn::make('options_list')->label('Tùy chọn')->wrap()->state(fn (ModifierGroup $g) => $g->options
                    ->map(fn ($o) => $o->name.((float) $o->price_delta !== 0.0 ? ' (+'.format_money($o->price_delta).')' : ''))->join(', ')),
            ])
            ->headerActions([CreateAction::make()->label('Thêm nhóm tùy chọn')])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
