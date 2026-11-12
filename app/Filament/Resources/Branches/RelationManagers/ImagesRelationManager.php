<?php

declare(strict_types=1);

namespace App\Filament\Resources\Branches\RelationManagers;

use App\Filament\Support\AuthorizesThroughOwner;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ImagesRelationManager extends RelationManager
{
    use AuthorizesThroughOwner;

    protected static string $relationship = 'images';

    protected static ?string $title = 'Thư viện ảnh';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            FileUpload::make('path')->label('Ảnh')->required()
                ->image()->disk('public')->directory('branches/gallery')->visibility('public')
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(5120)->imageEditor()
                ->columnSpanFull(),
            TextInput::make('alt_text')->label('Mô tả ảnh (alt)')->helperText('Mô tả ảnh cho trình đọc màn hình.')->required()->maxLength(180),
            TextInput::make('caption')->maxLength(180),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->reorderable('sort_order')
            ->defaultSort('sort_order')
            ->columns([
                ImageColumn::make('path')->label('')->disk('public')->imageHeight(56),
                TextColumn::make('alt_text')->label('Mô tả ảnh')->wrap(),
                TextColumn::make('caption')->toggleable(),
            ])
            ->headerActions([CreateAction::make()->label('Thêm ảnh')])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->emptyStateHeading('Chưa có ảnh')
            ->emptyStateDescription('Ảnh thật của chi nhánh giúp trang điểm đến hấp dẫn hơn.');
    }
}
