<?php

declare(strict_types=1);

namespace App\Filament\Resources\Articles\Pages;

use App\Exceptions\Domain\DomainException;
use App\Filament\Resources\Articles\ArticleResource;
use App\Services\Content\ArticleService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateArticle extends CreateRecord
{
    protected static string $resource = ArticleResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(ArticleService::class)->create(auth()->user(), $data);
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
