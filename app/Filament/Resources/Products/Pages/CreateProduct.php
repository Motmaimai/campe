<?php

declare(strict_types=1);

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Services\Menu\MenuService;
use App\Support\BranchScope;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $branchId = $data['exclusive_branch_id'] ?? null;
        unset($data['exclusive_branch_id']);

        $branch = filled($branchId) ? BranchScope::resolve(auth()->user(), $branchId) : null;

        return app(MenuService::class)->createProduct(auth()->user(), $data, $branch);
    }

    protected function getRedirectUrl(): string
    {
        // Continue to variants: a product cannot be sold without one.
        return static::getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
