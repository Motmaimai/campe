<?php

declare(strict_types=1);

namespace App\Filament\Resources\HeroBanners\Pages;

use App\Filament\Resources\HeroBanners\HeroBannerResource;
use App\Services\Content\HeroBannerService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateHeroBanner extends CreateRecord
{
    protected static string $resource = HeroBannerResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(HeroBannerService::class)->create(auth()->user(), $data);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
