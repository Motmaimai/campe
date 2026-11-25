<?php

declare(strict_types=1);

namespace App\Filament\Resources\BranchMenuItems\Pages;

use App\Filament\Resources\BranchMenuItems\BranchMenuItemResource;
use App\Filament\Support\BranchPicker;
use App\Filament\Support\DomainAction;
use App\Models\BranchMenuItem;
use App\Models\Product;
use App\Services\Menu\MenuService;
use App\Support\BranchScope;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\DB;

class ListBranchMenuItems extends ListRecords
{
    protected static string $resource = BranchMenuItemResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('add_products')
                ->label('Thêm món vào thực đơn')
                ->icon('heroicon-o-plus')
                ->visible(fn () => auth()->user()->can('create', BranchMenuItem::class))
                ->schema([
                    BranchPicker::make('branch_id')->label('Chi nhánh')->options(fn () => BranchScope::options(auth()->user()))
                        ->default(fn () => BranchScope::defaultBranchId(auth()->user()))->required()->live(),
                    Select::make('product_ids')->label('Món')->multiple()->required()->searchable()
                        ->options(fn (Get $get) => $get('branch_id') ? Product::query()
                            ->where('is_active', true)
                            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $get('branch_id')))
                            ->whereDoesntHave('menuItems', fn ($q) => $q->where('branch_id', $get('branch_id')))
                            ->orderBy('name')->pluck('name', 'id') : []),
                ])
                ->action(function (array $data): void {
                    $user = auth()->user();
                    $branch = BranchScope::resolve($user, $data['branch_id']);

                    DomainAction::run(fn () => DB::transaction(function () use ($user, $branch, $data): void {
                        foreach (Product::query()->whereKey($data['product_ids'])->get() as $product) {
                            app(MenuService::class)->addToMenu($user, $branch, $product);
                        }
                    }), 'Đã thêm món vào thực đơn');
                }),
        ];
    }
}
