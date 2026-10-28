<?php

declare(strict_types=1);

namespace App\Filament\Resources\BranchMenuItems;

use App\Filament\NavigationGroup;
use App\Filament\Resources\BranchMenuItems\Pages\ListBranchMenuItems;
use App\Filament\Support\DomainAction;
use App\Filament\Support\ScopedToUserBranches;
use App\Models\BranchMenuItem;
use App\Services\Menu\MenuService;
use App\Support\BranchScope;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Which products each branch sells, and whether they are available right now ("86" an item). */
class BranchMenuItemResource extends Resource
{
    use ScopedToUserBranches;

    protected static ?string $model = BranchMenuItem::class;

    protected static ?string $modelLabel = 'menu item';

    protected static ?string $navigationLabel = 'Branch menus';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Menu;

    protected static ?int $navigationSort = 1;

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['branch:id,name', 'product.category:id,name']))
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->columns([
                TextColumn::make('product.name')->label('Product')->searchable()->weight('medium')->description(fn (BranchMenuItem $i) => $i->product->category?->name),
                TextColumn::make('branch.name')->label('Branch')->visible(fn () => ! BranchScope::isSingleBranch(auth()->user())),
                TextColumn::make('catalog')->badge()->state(fn (BranchMenuItem $i) => $i->product->isShared() ? 'Shared' : 'Exclusive')
                    ->color(fn (BranchMenuItem $i) => $i->product->isShared() ? 'info' : 'warning'),
                IconColumn::make('product.is_active')->label('Product active')->boolean(),
                IconColumn::make('is_available')->label('Available now')->boolean(),
            ])
            ->filters([
                SelectFilter::make('branch_id')->label('Branch')->options(fn () => BranchScope::options(auth()->user()))
                    ->visible(fn () => ! BranchScope::isSingleBranch(auth()->user())),
                TernaryFilter::make('is_available')->label('Available'),
            ])
            ->recordActions([
                Action::make('toggle')
                    ->label(fn (BranchMenuItem $record) => $record->is_available ? 'Mark sold out' : 'Mark available')
                    ->icon(fn (BranchMenuItem $record) => $record->is_available ? 'heroicon-o-pause-circle' : 'heroicon-o-play-circle')
                    ->color(fn (BranchMenuItem $record) => $record->is_available ? 'warning' : 'success')
                    ->visible(fn (BranchMenuItem $record) => auth()->user()->can('update', $record))
                    ->action(fn (BranchMenuItem $record) => DomainAction::run(
                        fn () => app(MenuService::class)->setAvailability(auth()->user(), $record, ! $record->is_available),
                        'Menu updated',
                    )),
                DeleteAction::make()->label('Remove from menu'),
            ])
            ->emptyStateHeading('This menu is empty')
            ->emptyStateDescription('Add shared catalog products or create a branch-exclusive drink.');
    }

    public static function getPages(): array
    {
        return ['index' => ListBranchMenuItems::route('/')];
    }
}
