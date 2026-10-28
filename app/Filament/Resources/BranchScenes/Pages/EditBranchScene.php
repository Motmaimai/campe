<?php

declare(strict_types=1);

namespace App\Filament\Resources\BranchScenes\Pages;

use App\Enums\Experience\SceneStatus;
use App\Filament\Resources\BranchScenes\BranchSceneResource;
use App\Models\BranchScene;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;

class EditBranchScene extends EditRecord
{
    protected static string $resource = BranchSceneResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview')->label('Open experience')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                ->visible(fn (BranchScene $record) => $record->status === SceneStatus::Published && $record->branch->status->isPubliclyVisible())
                ->url(fn (BranchScene $record) => route('branches.experience', $record->branch), shouldOpenInNewTab: true),
        ];
    }
}
