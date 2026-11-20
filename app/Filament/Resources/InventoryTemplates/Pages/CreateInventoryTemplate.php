<?php

declare(strict_types=1);

namespace App\Filament\Resources\InventoryTemplates\Pages;

use App\Filament\Resources\InventoryTemplates\InventoryTemplateResource;
use App\Services\Handover\InventoryTemplateService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateInventoryTemplate extends CreateRecord
{
    protected static string $resource = InventoryTemplateResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(InventoryTemplateService::class)->create(auth()->user(), $data);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
