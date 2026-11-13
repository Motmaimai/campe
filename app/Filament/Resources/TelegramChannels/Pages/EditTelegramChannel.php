<?php

declare(strict_types=1);

namespace App\Filament\Resources\TelegramChannels\Pages;

use App\Filament\Resources\TelegramChannels\TelegramChannelResource;
use App\Models\TelegramChannel;
use App\Services\Notification\TelegramService;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditTelegramChannel extends EditRecord
{
    protected static string $resource = TelegramChannelResource::class;

    protected function getHeaderActions(): array
    {
        return [
            TelegramChannelResource::testConnectionAction(),
            TelegramChannelResource::sendTestAction(),
            DeleteAction::make()->label('Xóa kênh'),
        ];
    }

    /** Never put the decrypted token into the browser form. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['bot_token'] = null;

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var TelegramChannel $record */
        return app(TelegramService::class)->save(auth()->user(), $record, $data);
    }
}
