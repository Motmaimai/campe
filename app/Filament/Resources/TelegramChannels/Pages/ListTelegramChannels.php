<?php

declare(strict_types=1);

namespace App\Filament\Resources\TelegramChannels\Pages;

use App\Filament\Resources\TelegramChannels\TelegramChannelResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTelegramChannels extends ListRecords
{
    protected static string $resource = TelegramChannelResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Thêm kênh Telegram')];
    }
}
