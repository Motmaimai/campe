<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\Content\DestinationMode;
use App\Enums\User\Permission;
use App\Filament\NavigationGroup;
use App\Filament\Support\BranchPicker;
use App\Filament\Support\DomainAction;
use App\Models\Branch;
use App\Services\Content\DestinationSettingsService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

final class DestinationSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Platform;

    protected static ?string $navigationLabel = 'Cấu hình trang điểm đến';

    protected static ?string $title = 'Cấu hình trang điểm đến';

    protected static ?int $navigationSort = 6;

    /** @var array<string, mixed> */
    public array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission(Permission::SettingsManage);
    }

    public function mount(): void
    {
        $setting = app(DestinationSettingsService::class)->current();

        $this->form->fill([
            'mode' => $setting->mode->value,
            'featured_branch_id' => $setting->featured_branch_id,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Chế độ hiển thị')->schema([
                Radio::make('mode')->hiddenLabel()->required()->options(DestinationMode::class)->live()
                    ->descriptions([
                        DestinationMode::Auto->value => 'Chưa có cơ sở công khai: hiện trang trống. Có một cơ sở: hiện trang một cơ sở. Có từ hai cơ sở: hiện danh sách.',
                        DestinationMode::Single->value => 'Hiển thị cơ sở đã chọn. Nếu cơ sở ngừng công khai, trang tự chọn giao diện theo số cơ sở còn công khai.',
                        DestinationMode::Multi->value => 'Hiển thị danh sách và bộ lọc khi có ít nhất một cơ sở công khai.',
                        DestinationMode::Empty->value => 'Hiển thị thông báo chưa giới thiệu điểm đến.',
                    ]),
                BranchPicker::make('featured_branch_id')->label('Cơ sở nổi bật')->native(false)->searchable()
                    ->options(fn () => Branch::query()->publiclyVisible()->orderBy('name')->pluck('name', 'id'))
                    ->visible(fn (Get $get): bool => in_array($get('mode'), [DestinationMode::Single, DestinationMode::Single->value], true))
                    ->required(),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])->livewireSubmitHandler('save')->footer([
                Actions::make([
                    Action::make('save')->label('Lưu cấu hình')->submit('save')->keyBindings(['mod+s']),
                    Action::make('view')->label('Xem trang điểm đến')->color('gray')->url(route('destinations.index'), shouldOpenInNewTab: true),
                ]),
            ]),
        ]);
    }

    public function save(): void
    {
        abort_unless(self::canAccess(), 403);

        $data = $this->form->getState();
        DomainAction::run(fn () => app(DestinationSettingsService::class)->update(auth()->user(), $data), 'Đã lưu cấu hình trang điểm đến');
    }
}
