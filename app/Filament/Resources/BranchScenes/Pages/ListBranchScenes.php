<?php

declare(strict_types=1);

namespace App\Filament\Resources\BranchScenes\Pages;

use App\Filament\Resources\BranchScenes\BranchSceneResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListBranchScenes extends ListRecords
{
    protected static string $resource = BranchSceneResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
