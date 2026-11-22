<?php

declare(strict_types=1);

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Pages\FoodInventoryPage;
use App\Filament\Resources\Products\ProductResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;

class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('inventory')->label('Kho và công thức')->icon('heroicon-o-archive-box')
                ->visible(fn () => FoodInventoryPage::canAccess())
                ->url(fn () => FoodInventoryPage::getUrl(['product' => $this->getRecord()->getKey()])),
        ];
    }
}
