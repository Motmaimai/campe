<?php

declare(strict_types=1);

namespace App\Filament\Resources\InventoryTemplates\Pages;

use App\Filament\Resources\InventoryTemplates\InventoryTemplateResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListInventoryTemplates extends ListRecords
{
    protected static string $resource = InventoryTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
