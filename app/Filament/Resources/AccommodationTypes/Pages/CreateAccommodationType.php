<?php

declare(strict_types=1);

namespace App\Filament\Resources\AccommodationTypes\Pages;

use App\Filament\Resources\AccommodationTypes\AccommodationTypeResource;
use App\Services\Accommodation\AccommodationService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateAccommodationType extends CreateRecord
{
    protected static string $resource = AccommodationTypeResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        // Amenities are saved by the CheckboxList relationship after creation.
        return app(AccommodationService::class)->create(auth()->user(), $data);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
