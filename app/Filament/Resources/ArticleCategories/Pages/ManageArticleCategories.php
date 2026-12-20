<?php

declare(strict_types=1);

namespace App\Filament\Resources\ArticleCategories\Pages;

use App\Filament\Resources\ArticleCategories\ArticleCategoryResource;
use App\Services\Content\ArticleService;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageArticleCategories extends ManageRecords
{
    protected static string $resource = ArticleCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Thêm chuyên mục')
                ->using(fn (array $data) => app(ArticleService::class)->saveCategory(auth()->user(), null, $data)),
        ];
    }
}
