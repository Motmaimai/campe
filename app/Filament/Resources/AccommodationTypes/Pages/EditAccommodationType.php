<?php

declare(strict_types=1);

namespace App\Filament\Resources\AccommodationTypes\Pages;

use App\Filament\Resources\AccommodationTypes\AccommodationTypeResource;
use App\Models\AccommodationType;
use App\Services\Accommodation\AccommodationService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditAccommodationType extends EditRecord
{
    protected static string $resource = AccommodationTypeResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var AccommodationType $record */
        return app(AccommodationService::class)->update(auth()->user(), $record, $data);
    }
}
