<?php

declare(strict_types=1);

namespace App\Filament\Resources\Reservations\Pages;

use App\Filament\Resources\Reservations\ReservationActions;
use App\Filament\Resources\Reservations\ReservationResource;
use Filament\Resources\Pages\ViewRecord;

class ViewReservation extends ViewRecord
{
    protected static string $resource = ReservationResource::class;

    protected function getHeaderActions(): array
    {
        return array_map(fn ($action) => $action->after(fn () => $this->getRecord()->refresh()), ReservationActions::all());
    }
}
