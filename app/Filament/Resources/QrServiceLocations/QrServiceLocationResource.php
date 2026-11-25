<?php

declare(strict_types=1);

namespace App\Filament\Resources\QrServiceLocations;

use App\Enums\User\Permission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\QrServiceLocations\Pages\ListQrServiceLocations;
use App\Filament\Support\BranchPicker;
use App\Filament\Support\ScopedToUserBranches;
use App\Filament\Support\SentenceCaseLabels;
use App\Models\AccommodationUnit;
use App\Models\QrServiceLocation;
use App\Services\Order\QrOrderingService;
use App\Support\BranchScope;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

final class QrServiceLocationResource extends Resource
{
    use ScopedToUserBranches;
    use SentenceCaseLabels;

    protected static ?string $model = QrServiceLocation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQrCode;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Operations;

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'vị trí gọi món QR';

    protected static ?string $pluralModelLabel = 'vị trí gọi món QR';

    protected static ?string $navigationLabel = 'Vị trí gọi món QR';

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->hasPermission(Permission::QrLocationsManage);
    }

    public static function canCreate(): bool
    {
        return self::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return self::canViewAny() && auth()->user()->canAccessBranch($record->branch_id);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            BranchPicker::make('branch_id')->label('Chi nhánh')->options(fn () => BranchScope::options(auth()->user()))
                ->default(fn () => BranchScope::defaultBranchId(auth()->user()))->live()
                ->visibleOn('create')->disabled(fn () => BranchScope::isSingleBranch(auth()->user()))->dehydrated(),
            Select::make('accommodation_unit_id')->label('Phòng lưu trú')->visibleOn('create')
                ->helperText('Để trống nếu tạo mã cho bàn. Vị trí phòng không đổi sau khi tạo.')
                ->options(fn (Get $get) => AccommodationUnit::query()->forUserScope(auth()->user())
                    ->whereHas('accommodationType', fn ($query) => $query->where('branch_id', $get('branch_id') ?? BranchScope::defaultBranchId(auth()->user())))
                    ->orderBy('code')->pluck('name', 'id'))
                ->searchable(),
            TextInput::make('code')->label('Mã vị trí')->required()->alphaDash()->maxLength(24)
                ->suffixAction(Action::make('generateLocation')->label('Tạo tự động')->icon(Heroicon::OutlinedSparkles)
                    ->visible(fn (string $operation): bool => $operation === 'create')
                    ->disabled(fn (Get $get): bool => blank($get('branch_id')) && BranchScope::defaultBranchId(auth()->user()) === null)
                    ->action(function (Get $get, Set $set): void {
                        $suggestion = app(QrOrderingService::class)->suggestLocation(auth()->user(), $get('branch_id'), $get('accommodation_unit_id'));
                        $set('code', $suggestion['code']);
                        if (blank($get('name'))) {
                            $set('name', $suggestion['name']);
                        }
                    }))
                ->helperText('Chọn chi nhánh, rồi bấm biểu tượng để tạo mã và điền tên nếu đang trống.'),
            TextInput::make('name')->label('Tên vị trí')->required()->maxLength(75),
            TextInput::make('area')->label('Khu vực')->maxLength(42),
            Toggle::make('is_active')->label('Nhận đơn từ mã này')->default(false)
                ->helperText('Mã phòng cần bật giao đồ uống tới lều/nhà gỗ trong cấu hình chi nhánh.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn ($query) => $query->with(['branch:id,name', 'unit:id,name']))
            ->columns([
                TextColumn::make('branch.name')->label('Chi nhánh'),
                TextColumn::make('code')->label('Mã')->searchable(),
                TextColumn::make('name')->label('Tên vị trí')->searchable(),
                TextColumn::make('area')->label('Khu vực'),
                TextColumn::make('unit.name')->label('Phòng'),
                IconColumn::make('is_active')->label('Đang nhận đơn')->boolean(),
            ])
            ->recordActions([
                EditAction::make()->using(fn (QrServiceLocation $record, array $data) => app(QrOrderingService::class)->save(auth()->user(), $record, $data)),
                Action::make('print')->label('In mã QR')->icon(Heroicon::OutlinedPrinter)
                    ->url(fn (QrServiceLocation $record): string => route('qr.print', $record), shouldOpenInNewTab: true),
                Action::make('rotate')->label('Đổi mã QR')->requiresConfirmation()
                    ->modalDescription('Mã đã in sẽ hết hiệu lực. In lại mã sau khi đổi.')
                    ->action(fn (QrServiceLocation $record) => app(QrOrderingService::class)->rotate(auth()->user(), $record)),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListQrServiceLocations::route('/')];
    }
}
