<?php

declare(strict_types=1);

namespace App\Filament\Resources\QrServiceLocations\Pages;

use App\Filament\Resources\QrServiceLocations\QrServiceLocationResource;
use App\Services\Order\QrOrderingService;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

final class ListQrServiceLocations extends ListRecords
{
    protected static string $resource = QrServiceLocationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Tạo vị trí QR')
                ->using(fn (array $data) => app(QrOrderingService::class)->save(auth()->user(), null, $data)),
        ];
    }
}
