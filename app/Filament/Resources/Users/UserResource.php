<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users;

use App\Enums\User\Permission;
use App\Enums\User\UserRole;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Support\BranchPicker;
use App\Filament\Support\DomainAction;
use App\Filament\Support\SentenceCaseLabels;
use App\Models\Branch;
use App\Models\User;
use App\Services\Staff\BranchStaffService;
use App\Support\BranchScope;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Password;
use UnitEnum;

/**
 * Super Admin: every user. Branch Admin: only Branch Staff of their own branch.
 * Role and branch never change through the edit form — only via the
 * "Role & branch" action, which calls BranchStaffService (escalation guards + audit).
 */
class UserResource extends Resource
{
    use SentenceCaseLabels;

    protected static ?string $modelLabel = 'người dùng';

    protected static ?string $pluralModelLabel = 'người dùng';

    protected static ?string $navigationLabel = 'Người dùng';

    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Platform;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationLabel(): string
    {
        return auth()->user()?->hasPermission(Permission::UsersManage) ? 'Người dùng' : 'Nhân viên';
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with('branches:id,name');
        $user = auth()->user();

        if ($user === null) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->hasPermission(Permission::UsersManage)) {
            return $query;
        }

        return $query->where('role', UserRole::BranchStaff)
            ->whereHas('branches', fn (Builder $q) => $q->whereIn('branches.id', $user->accessibleBranchIds()));
    }

    /** @return array<string, string> */
    public static function roleOptions(): array
    {
        return collect(auth()->user()?->role->assignableRoles() ?? [])
            ->mapWithKeys(fn (UserRole $r) => [$r->value => $r->getLabel()])->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Hồ sơ')->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(120),
                TextInput::make('email')->email()->required()->maxLength(255)->unique(ignoreRecord: true),
                TextInput::make('phone')->tel()->maxLength(20),
                TextInput::make('password')->password()->revealable()->required()->visibleOn('create')
                    ->rule(Password::defaults())->helperText('Gửi mật khẩu an toàn; người dùng nên đổi sau lần đăng nhập đầu tiên.'),
            ]),
            Section::make('Quyền truy cập')->columns(2)->visibleOn('create')->schema([
                Select::make('role')->options(fn () => self::roleOptions())->required()->live()
                    ->default(fn () => count(self::roleOptions()) === 1 ? array_key_first(self::roleOptions()) : null),
                BranchPicker::make('branch_id')->label('Chi nhánh')
                    ->options(fn () => BranchScope::options(auth()->user()))
                    ->default(fn () => BranchScope::defaultBranchId(auth()->user()))
                    ->visible(fn (Get $get) => in_array($get('role'), [UserRole::BranchAdmin->value, UserRole::BranchStaff->value], true))
                    ->required(fn (Get $get) => in_array($get('role'), [UserRole::BranchAdmin->value, UserRole::BranchStaff->value], true)),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->weight('medium')->description(fn (User $u) => $u->email),
                TextColumn::make('role')->badge(),
                TextColumn::make('branches.name')->label('Chi nhánh')->badge()->color('gray')->placeholder('—'),
                IconColumn::make('is_active')->label('Đang hoạt động')->boolean(),
                TextColumn::make('created_at')->label('Ngày tham gia')->date('d M Y')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('role')->options(UserRole::class)->visible(fn () => auth()->user()->hasPermission(Permission::UsersManage)),
            ])
            ->recordActions([
                EditAction::make(),
                self::assignAction(),
                self::toggleActiveAction(),
            ]);
    }

    public static function assignAction(): Action
    {
        return Action::make('assign')
            ->label('Vai trò & chi nhánh')->icon('heroicon-o-shield-check')->color('gray')
            ->visible(fn (User $record) => auth()->user()->can('assignRole', $record) && auth()->user()->hasPermission(Permission::UsersManage))
            ->fillForm(fn (User $record) => ['role' => $record->role->value, 'branch_id' => $record->accessibleBranchIds()[0] ?? null])
            ->schema([
                Select::make('role')->options(fn () => self::roleOptions())->required()->live(),
                BranchPicker::make('branch_id')->label('Chi nhánh')->options(fn () => BranchScope::options(auth()->user()))
                    ->visible(fn (Get $get) => in_array($get('role'), [UserRole::BranchAdmin->value, UserRole::BranchStaff->value], true))
                    ->required(fn (Get $get) => in_array($get('role'), [UserRole::BranchAdmin->value, UserRole::BranchStaff->value], true)),
            ])
            ->modalDescription('Mọi thay đổi đều được ghi nhật ký. Quản lý và nhân viên chi nhánh chỉ thuộc một chi nhánh.')
            ->action(fn (User $record, array $data) => DomainAction::run(
                fn () => app(BranchStaffService::class)->assign(
                    auth()->user(),
                    $record,
                    UserRole::from($data['role']),
                    filled($data['branch_id'] ?? null) ? Branch::query()->findOrFail($data['branch_id']) : null,
                ),
                'Đã cập nhật quyền truy cập',
            ));
    }

    public static function toggleActiveAction(): Action
    {
        return Action::make('toggle_active')
            ->label(fn (User $record) => $record->is_active ? 'Vô hiệu hóa' : 'Kích hoạt')
            ->icon(fn (User $record) => $record->is_active ? 'heroicon-o-lock-closed' : 'heroicon-o-lock-open')
            ->color(fn (User $record) => $record->is_active ? 'danger' : 'success')
            ->visible(fn (User $record) => auth()->user()->can('assignRole', $record))
            ->requiresConfirmation()
            ->action(fn (User $record) => DomainAction::run(
                fn () => app(BranchStaffService::class)->setActive(auth()->user(), $record, ! $record->is_active),
                $record->is_active ? 'Đã vô hiệu hóa người dùng' : 'Đã kích hoạt người dùng',
            ));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
