<?php

declare(strict_types=1);

namespace App\Filament\Resources\BranchMenuItems;

use App\Filament\NavigationGroup;
use App\Filament\Resources\BranchMenuItems\Pages\ListBranchMenuItems;
use App\Filament\Support\BranchPickerFilter;
use App\Filament\Support\DomainAction;
use App\Filament\Support\ScopedToUserBranches;
use App\Filament\Support\SentenceCaseLabels;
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
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Which products each branch sells, and whether they are available right now ("86" an item). */
class BranchMenuItemResource extends Resource
{
    use ScopedToUserBranches;
    use SentenceCaseLabels;

    protected static ?string $pluralModelLabel = 'thực đơn chi nhánh';

    protected static ?string $model = BranchMenuItem::class;

    protected static ?string $modelLabel = 'món trong thực đơn';

    protected static ?string $navigationLabel = 'Thực đơn chi nhánh';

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
                TextColumn::make('product.name')->label('Món')->searchable()->weight('medium')->description(fn (BranchMenuItem $i) => $i->product->category?->name),
                TextColumn::make('branch.name')->label('Chi nhánh')->visible(fn () => ! BranchScope::isSingleBranch(auth()->user())),
                TextColumn::make('catalog')->badge()->state(fn (BranchMenuItem $i) => $i->product->isShared() ? 'Dùng chung' : 'Riêng')
                    ->color(fn (BranchMenuItem $i) => $i->product->isShared() ? 'info' : 'warning'),
                IconColumn::make('product.is_active')->label('Món đang bán')->boolean(),
                IconColumn::make('is_available')->label('Đang phục vụ')->boolean(),
            ])
            ->filters([
                BranchPickerFilter::make('branch_id')->label('Chi nhánh')->options(fn () => BranchScope::options(auth()->user()))
                    ->visible(fn () => ! BranchScope::isSingleBranch(auth()->user())),
                TernaryFilter::make('is_available')->label('Còn phục vụ'),
            ])
            ->recordActions([
                Action::make('toggle')
                    ->label(fn (BranchMenuItem $record) => $record->is_available ? 'Báo hết món' : 'Bật phục vụ')
                    ->icon(fn (BranchMenuItem $record) => $record->is_available ? 'heroicon-o-pause-circle' : 'heroicon-o-play-circle')
                    ->color(fn (BranchMenuItem $record) => $record->is_available ? 'warning' : 'success')
                    ->visible(fn (BranchMenuItem $record) => auth()->user()->can('update', $record))
                    ->action(fn (BranchMenuItem $record) => DomainAction::run(
                        fn () => app(MenuService::class)->setAvailability(auth()->user(), $record, ! $record->is_available),
                        'Đã cập nhật thực đơn',
                    )),
                DeleteAction::make()->label('Gỡ khỏi thực đơn'),
            ])
            ->emptyStateHeading('Thực đơn đang trống')
            ->emptyStateDescription('Thêm món từ danh mục chung hoặc tạo món riêng của chi nhánh.');
    }

    public static function getPages(): array
    {
        return ['index' => ListBranchMenuItems::route('/')];
    }
}
