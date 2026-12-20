<?php

declare(strict_types=1);

namespace App\Filament\Resources\Promotions\Pages;

use App\Exceptions\Domain\DomainException;
use App\Filament\Resources\Promotions\PromotionResource;
use App\Services\Promotion\PromotionManager;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreatePromotion extends CreateRecord
{
    protected static string $resource = PromotionResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(PromotionManager::class)->create(auth()->user(), $data);
        } catch (DomainException $e) {
            Notification::make()->title('Chưa lưu được')->body($e->getMessage())->danger()->send();

            throw new Halt;
        }
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
