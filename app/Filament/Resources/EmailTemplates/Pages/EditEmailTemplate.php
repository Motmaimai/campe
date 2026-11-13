<?php

declare(strict_types=1);

namespace App\Filament\Resources\EmailTemplates\Pages;

use App\Filament\Resources\EmailTemplates\EmailTemplateResource;
use App\Models\EmailTemplate;
use App\Services\Notification\EmailTemplateService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditEmailTemplate extends EditRecord
{
    protected static string $resource = EmailTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [EmailTemplateResource::previewAction(), EmailTemplateResource::sendTestAction()];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var EmailTemplate $record */
        return app(EmailTemplateService::class)->save(auth()->user(), $record, $data);
    }
}
