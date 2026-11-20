<?php

declare(strict_types=1);

namespace App\Filament\Resources\InventoryTemplates\Pages;

use App\Filament\Resources\InventoryTemplates\InventoryTemplateResource;
use App\Models\InventoryTemplate;
use App\Services\Handover\InventoryTemplateService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditInventoryTemplate extends EditRecord
{
    protected static string $resource = InventoryTemplateResource::class;

    /** @param array<string, mixed> $data */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var InventoryTemplate $record */
        $record = $this->getRecord();
        $data['items'] = $record->items->map(fn ($i) => $i->only(['name', 'category', 'standard_quantity', 'unit', 'is_required', 'notes'])
            + ['expected_condition' => $i->expected_condition?->value])->all();

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var InventoryTemplate $record */
        return app(InventoryTemplateService::class)->update(auth()->user(), $record, $data);
    }
}
