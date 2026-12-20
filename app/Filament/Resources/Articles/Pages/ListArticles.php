<?php

declare(strict_types=1);

namespace App\Filament\Resources\Articles\Pages;

use App\Filament\Resources\Articles\ArticleResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListArticles extends ListRecords
{
    protected static string $resource = ArticleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('public')->label('Xem trang tin tức')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                ->url(fn () => route('articles.index'), shouldOpenInNewTab: true),
            CreateAction::make()->label('Viết bài mới'),
        ];
    }
}
