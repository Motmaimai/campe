<?php

declare(strict_types=1);

namespace App\Filament\Resources\BranchScenes\Pages;

use App\Filament\Resources\BranchScenes\BranchSceneResource;
use App\Services\Experience\BranchSceneService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateBranchScene extends CreateRecord
{
    protected static string $resource = BranchSceneResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(BranchSceneService::class)->create(auth()->user(), $data);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
