<?php

declare(strict_types=1);

namespace App\Filament\Resources\ArticleCategories;

use App\Filament\NavigationGroup;
use App\Filament\Resources\ArticleCategories\Pages\ManageArticleCategories;
use App\Filament\Support\DomainAction;
use App\Filament\Support\SentenceCaseLabels;
use App\Models\ArticleCategory;
use App\Services\Content\ArticleService;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** News sections (/tin-tuc/chuyen-muc/{slug}). Writes go through ArticleService. */
class ArticleCategoryResource extends Resource
{
    use SentenceCaseLabels;

    protected static ?string $model = ArticleCategory::class;

    protected static ?string $modelLabel = 'chuyên mục';

    protected static ?string $pluralModelLabel = 'chuyên mục tin tức';

    protected static ?string $navigationLabel = 'Chuyên mục tin tức';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFolder;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Platform;

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('Tên chuyên mục')->required()->maxLength(80),
            TextInput::make('slug')->label('Đường dẫn')->maxLength(100)->prefix('/tin-tuc/chuyen-muc/')->helperText('Để trống = tạo từ tên.'),
            Textarea::make('description')->label('Mô tả')->rows(2)->maxLength(300)->columnSpanFull(),
            TextInput::make('sort_order')->label('Thứ tự')->numeric()->integer()->minValue(0)->default(0),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount('articles'))
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name')->label('Tên')->weight('medium')->searchable()->description(fn (ArticleCategory $record) => '/tin-tuc/chuyen-muc/'.$record->slug),
                TextColumn::make('articles_count')->label('Số bài')->alignEnd(),
                TextColumn::make('sort_order')->label('Thứ tự')->alignEnd(),
            ])
            ->recordActions([
                EditAction::make()->using(fn (ArticleCategory $record, array $data) => app(ArticleService::class)->saveCategory(auth()->user(), $record, $data)),
                DeleteAction::make()->visible(fn (ArticleCategory $record) => $record->articles_count === 0)
                    ->using(fn (ArticleCategory $record): bool => DomainAction::run(fn () => app(ArticleService::class)->deleteCategory(auth()->user(), $record), 'Đã xóa chuyên mục'))
                    ->successNotification(null),
            ])
            ->emptyStateHeading('Chưa có chuyên mục');
    }

    public static function getPages(): array
    {
        return ['index' => ManageArticleCategories::route('/')];
    }
}
