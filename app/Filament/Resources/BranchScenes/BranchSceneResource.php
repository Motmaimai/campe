<?php

declare(strict_types=1);

namespace App\Filament\Resources\BranchScenes;

use App\Enums\Experience\SceneEnvironment;
use App\Enums\Experience\SceneStatus;
use App\Filament\NavigationGroup;
use App\Filament\Resources\BranchScenes\Pages\CreateBranchScene;
use App\Filament\Resources\BranchScenes\Pages\EditBranchScene;
use App\Filament\Resources\BranchScenes\Pages\ListBranchScenes;
use App\Filament\Resources\BranchScenes\RelationManagers\HotspotsRelationManager;
use App\Filament\Support\ScopedToUserBranches;
use App\Models\Branch;
use App\Models\BranchScene;
use App\Support\BranchScope;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class BranchSceneResource extends Resource
{
    use ScopedToUserBranches;

    protected static ?string $model = BranchScene::class;

    protected static ?string $modelLabel = '3D scene';

    protected static ?string $navigationLabel = '3D experiences';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Branch;

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Section::make('Scene')->columns(2)->schema([
                Select::make('branch_id')->label('Branch')
                    ->options(fn () => collect(BranchScope::options(auth()->user()))
                        ->except(Branch::query()->whereHas('scene')->pluck('id')->all())->all())
                    ->default(fn () => BranchScope::defaultBranchId(auth()->user()))
                    ->required()->visibleOn('create')->dehydrated(),
                Select::make('status')->options(SceneStatus::class)->default(SceneStatus::Draft)->required(),
                Select::make('environment')->options(SceneEnvironment::class)->default(SceneEnvironment::PineHighland)->required()
                    ->helperText('Visual preset for the generated scene and lighting.'),
                Toggle::make('is_demonstration')->label('Demonstration scene')->default(true)->inline(false)
                    ->helperText('Keep on unless the 3D model is a faithful survey of the real site. Visitors see a "demonstration" notice.'),
            ]),
            Section::make('Custom 3D model (optional)')->schema([
                FileUpload::make('model_path')->label('GLB model')
                    ->disk('public')->directory('scenes')->visibility('public')
                    ->acceptedFileTypes(['model/gltf-binary', 'application/octet-stream'])
                    ->rules(['extensions:glb'])
                    ->maxSize(30720)
                    ->helperText('Binary glTF (.glb), up to 30 MB. Optimize with Draco/meshopt and compressed textures.'),
                TextInput::make('model_attribution')->maxLength(255)->helperText('Credit for the model/survey, shown in the viewer.'),
            ]),
            Section::make('Default camera')->columns(3)->collapsed()->schema([
                TextInput::make('camera_x')->numeric()->default(42)->required(),
                TextInput::make('camera_y')->numeric()->default(34)->minValue(5)->required(),
                TextInput::make('camera_z')->numeric()->default(42)->required(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('branch:id,name,slug')->withCount('hotspots'))
            ->columns([
                TextColumn::make('branch.name')->label('Branch')->weight('medium')->searchable(),
                TextColumn::make('status')->badge(),
                TextColumn::make('environment')->badge()->color('gray'),
                IconColumn::make('is_demonstration')->label('Demo')->boolean(),
                IconColumn::make('model_path')->label('Custom model')->boolean()->state(fn (BranchScene $s) => filled($s->model_path)),
                TextColumn::make('hotspots_count')->label('Hotspots')->alignCenter(),
            ])
            ->recordActions([EditAction::make()])
            ->emptyStateHeading('No 3D experiences')
            ->emptyStateDescription('Create a scene with hotspots for each branch. A generated demonstration scene works without a custom model.');
    }

    public static function getRelations(): array
    {
        return [HotspotsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBranchScenes::route('/'),
            'create' => CreateBranchScene::route('/create'),
            'edit' => EditBranchScene::route('/{record}/edit'),
        ];
    }
}
