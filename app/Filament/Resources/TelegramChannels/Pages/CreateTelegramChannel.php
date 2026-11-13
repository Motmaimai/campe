<?php

declare(strict_types=1);

namespace App\Filament\Resources\TelegramChannels\Pages;

use App\Filament\Resources\TelegramChannels\TelegramChannelResource;
use App\Services\Notification\TelegramService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateTelegramChannel extends CreateRecord
{
    protected static string $resource = TelegramChannelResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(TelegramService::class)->save(auth()->user(), null, $data);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
