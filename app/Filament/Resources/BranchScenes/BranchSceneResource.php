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
use App\Filament\Support\BranchPicker;
use App\Filament\Support\ScopedToUserBranches;
use App\Filament\Support\SentenceCaseLabels;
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
    use SentenceCaseLabels;

    protected static ?string $pluralModelLabel = 'trải nghiệm 3D';

    protected static ?string $model = BranchScene::class;

    protected static ?string $modelLabel = 'cảnh 3D';

    protected static ?string $navigationLabel = 'Trải nghiệm 3D';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Branch;

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Section::make('Cảnh 3D')->columns(2)->schema([
                BranchPicker::make('branch_id')->label('Chi nhánh')
                    ->options(fn () => collect(BranchScope::options(auth()->user()))
                        ->except(Branch::query()->whereHas('scene')->pluck('id')->all())->all())
                    ->default(fn () => BranchScope::defaultBranchId(auth()->user()))
                    ->required()->visibleOn('create')->dehydrated(),
                Select::make('status')->options(SceneStatus::class)->default(SceneStatus::Draft)->required(),
                Select::make('environment')->options(SceneEnvironment::class)->default(SceneEnvironment::PineHighland)->required()
                    ->helperText('Kiểu cảnh và ánh sáng cho cảnh tự tạo.'),
                Toggle::make('is_demonstration')->label('Cảnh minh họa')->default(true)->inline(false)
                    ->helperText('Giữ bật trừ khi mô hình 3D là khảo sát chính xác địa điểm thật. Khách sẽ thấy nhãn "minh họa".'),
            ]),
            Section::make('Mô hình 3D riêng (không bắt buộc)')->schema([
                FileUpload::make('model_path')->label('Mô hình GLB')
                    ->disk('public')->directory('scenes')->visibility('public')
                    ->acceptedFileTypes(['model/gltf-binary', 'application/octet-stream'])
                    ->rules(['extensions:glb'])
                    ->maxSize(30720)
                    ->helperText('Tệp glTF nhị phân (.glb), tối đa 30 MB. Nên tối ưu bằng Draco/meshopt và nén texture.'),
                TextInput::make('model_attribution')->maxLength(255)->helperText('Ghi công mô hình/khảo sát, hiển thị trong trình xem.'),
            ]),
            Section::make('Góc nhìn mặc định')->columns(3)->collapsed()->schema([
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
                TextColumn::make('branch.name')->label('Chi nhánh')->weight('medium')->searchable(),
                TextColumn::make('status')->badge(),
                TextColumn::make('environment')->badge()->color('gray'),
                IconColumn::make('is_demonstration')->label('Minh họa')->boolean(),
                IconColumn::make('model_path')->label('Mô hình riêng')->boolean()->state(fn (BranchScene $s) => filled($s->model_path)),
                TextColumn::make('hotspots_count')->label('Điểm tương tác')->alignCenter(),
            ])
            ->recordActions([EditAction::make()])
            ->emptyStateHeading('Chưa có trải nghiệm 3D')
            ->emptyStateDescription('Tạo cảnh 3D có điểm tương tác cho từng chi nhánh. Cảnh minh họa tự tạo hoạt động mà không cần mô hình riêng.');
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
