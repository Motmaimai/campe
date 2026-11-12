<?php

declare(strict_types=1);

namespace App\Filament\Resources\HeroBanners\Pages;

use App\Filament\Resources\HeroBanners\HeroBannerResource;
use App\Filament\Support\DomainAction;
use App\Models\HeroBanner;
use App\Services\Content\HeroBannerService;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditHeroBanner extends EditRecord
{
    protected static string $resource = HeroBannerResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var HeroBanner $record */
        return app(HeroBannerService::class)->update(auth()->user(), $record, $data);
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->using(fn (HeroBanner $record): bool => DomainAction::run(
                fn () => app(HeroBannerService::class)->delete(auth()->user(), $record),
                'Banner deleted',
            ))->successNotification(null),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
