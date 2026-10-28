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

    protected static ?string $title = 'Gallery';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            FileUpload::make('path')->label('Photo')->required()
                ->image()->disk('public')->directory('branches/gallery')->visibility('public')
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(5120)->imageEditor()
                ->columnSpanFull(),
            TextInput::make('alt_text')->label('Alternative text')->helperText('Describe the photo for screen readers.')->required()->maxLength(180),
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
                TextColumn::make('alt_text')->label('Alt text')->wrap(),
                TextColumn::make('caption')->toggleable(),
            ])
            ->headerActions([CreateAction::make()->label('Add photo')])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->emptyStateHeading('No photos yet')
            ->emptyStateDescription('Real photography of this branch makes the destination page shine.');
    }
}
