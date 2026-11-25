<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\User\Permission;
use App\Filament\NavigationGroup;
use App\Filament\Support\BranchPicker;
use App\Filament\Support\DomainAction;
use App\Models\AuditLog;
use App\Services\Reservation\BookingPolicyService;
use App\Support\BranchScope;
use BackedEnum;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Concerns\HasUnsavedDataChangesAlert;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use Livewire\Attributes\Locked;
use UnitEnum;

final class BookingRules extends Page
{
    use HasUnsavedDataChangesAlert;

    protected function hasUnsavedDataChangesAlert(): bool
    {
        return true;
    }

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Branch;

    protected static ?string $navigationLabel = 'Quy tắc đặt phòng';

    protected static ?string $title = 'Quy tắc đặt phòng';

    protected string $view = 'filament.pages.booking-rules';

    #[Locked]
    public ?int $branchId = null;

    #[Locked]
    public int $version = 0;

    public array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission(Permission::BookingPoliciesManage);
    }

    public function mount(): void
    {
        $user = auth()->user();
        $this->branchId = $user->isSuperAdmin() ? null : array_key_first(BranchScope::options($user));
        abort_if($this->branchId === null && ! $user->isSuperAdmin(), 403);
        $this->reload();
    }

    public function selectScope(string $scope): void
    {
        abort_unless($scope === 'global' || ctype_digit($scope), 403);
        $branchId = $scope === 'global' ? null : (int) $scope;
        app(BookingPolicyService::class)->configuration(auth()->user(), $branchId);
        $this->branchId = $branchId;
        $this->reload();
    }

    public function reload(): void
    {
        $config = app(BookingPolicyService::class)->configuration(auth()->user(), $this->branchId);
        $this->version = $config['version'];
        $own = $this->branchId === null ? $config['global'] : $config['overrides'];

        $this->form->fill([
            'scope' => $this->branchId === null ? 'global' : (string) $this->branchId,
            'rules' => array_replace($config['effective'], $own),
            'enabled' => array_fill_keys(array_keys($own), true),
            'locked' => array_fill_keys($config['locked'], true),
        ]);
        $this->rememberData();
    }

    public function form(Schema $schema): Schema
    {
        $config = app(BookingPolicyService::class)->configuration(auth()->user(), $this->branchId);
        $options = BranchScope::options(auth()->user());
        if (auth()->user()->isSuperAdmin()) {
            $options = ['global' => 'Toàn hệ thống'] + $options;
        }

        return $schema->statePath('data')->components([
            BranchPicker::make('scope')->label('Phạm vi')->options($options)->viewData(['guardScope' => true])
                ->hidden(count($options) < 2)->live()->dehydrated(false)
                ->afterStateUpdated(fn (string $state) => $this->selectScope($state)),
            Tabs::make('Nhóm quy tắc')->tabs([
                Tab::make('Nhận và trả phòng')->schema(array_map(fn ($key) => $this->rule($key, $config), [
                    'check_in_time', 'check_out_time', 'no_show_cutoff',
                ])),
                Tab::make('Thời gian đặt và lưu trú')->schema(array_map(fn ($key) => $this->rule($key, $config), [
                    'min_nights', 'max_nights', 'advance_hours', 'advance_days', 'same_day', 'same_day_cutoff',
                ])),
                Tab::make('Ngày đóng đặt chỗ')->schema([$this->rule('blackout_dates', $config)]),
                Tab::make('Giá cuối tuần')->schema([$this->rule('weekend_days', $config)]),
                Tab::make('Thanh toán và giữ chỗ')->schema(array_map(fn ($key) => $this->rule($key, $config), [
                    'pay_at_branch', 'hold_minutes', 'deposit_percent', 'deposit_fixed',
                ])),
                Tab::make('Hủy và hoàn tiền')->schema(array_map(fn ($key) => $this->rule($key, $config), [
                    'cancellation_free_hours', 'cancellation_percent',
                ])),
                Tab::make('Phụ phí tại cơ sở')->schema(array_map(fn ($key) => $this->rule($key, $config), [
                    'arrival_grace_minutes', 'early_arrival_fee', 'late_departure_fee',
                ])),
            ]),
        ]);
    }

    private function rule(string $key, array $config): Section
    {
        $locked = $this->branchId !== null && in_array($key, $config['locked'], true);
        $field = match ($key) {
            'check_in_time', 'check_out_time', 'same_day_cutoff', 'no_show_cutoff' => TimePicker::make("rules.{$key}")->seconds(false)->format('H:i'),
            'same_day', 'pay_at_branch' => Toggle::make("rules.{$key}"),
            'weekend_days' => CheckboxList::make("rules.{$key}")->options(BookingPolicyService::WEEKDAYS)->columns(3),
            'blackout_dates' => TagsInput::make("rules.{$key}")->placeholder('YYYY-MM-DD')->helperText('Nhập một ngày rồi nhấn Enter. Chỉ áp dụng cho các đêm lưu trú.'),
            default => TextInput::make("rules.{$key}")->integer()->minValue(0),
        };
        $effective = $config['effective'][$key] ?? null;
        $display = match (true) {
            is_bool($effective) => $effective ? 'Có' : 'Không',
            is_array($effective) => $effective === [] ? 'Không có' : implode(', ', $effective),
            default => $effective ?? 'Theo mặc định hiện tại',
        };

        return Section::make(BookingPolicyService::LABELS[$key])
            ->description('Đang áp dụng: '.$display.($locked ? ' (đã khóa)' : ''))
            ->schema([
                Toggle::make("enabled.{$key}")->label($this->branchId === null ? 'Đặt mặc định toàn hệ thống' : 'Dùng giá trị riêng của chi nhánh')
                    ->visible(! $locked)->live(),
                $field->label(BookingPolicyService::LABELS[$key])
                    ->hidden(fn (Get $get): bool => $locked || ! $get("enabled.{$key}")),
                Toggle::make("locked.{$key}")->label('Khóa ghi đè ở chi nhánh')
                    ->visible(fn (Get $get): bool => $this->branchId === null && (bool) $get("enabled.{$key}")),
            ]);
    }

    public function save(): void
    {
        $config = app(BookingPolicyService::class)->configuration(auth()->user(), $this->branchId);
        $data = $this->form->getState();
        $enabled = array_keys(array_filter($data['enabled'] ?? []));
        $rules = Arr::only($data['rules'] ?? [], $enabled);
        $locked = array_keys(array_filter($data['locked'] ?? []));

        if ($this->branchId !== null) {
            $rules = Arr::except($rules, $config['locked']) + Arr::only($config['overrides'], $config['locked']);
            $locked = [];
        }

        if (DomainAction::run(
            fn () => app(BookingPolicyService::class)->save(auth()->user(), $this->branchId, $rules, $locked, $this->version),
            'Đã lưu quy tắc đặt phòng',
        )) {
            $this->reload();
        }
    }

    protected function getViewData(): array
    {
        app(BookingPolicyService::class)->configuration(auth()->user(), $this->branchId);

        return [
            'history' => AuditLog::query()->where('action', 'booking_policy.updated')
                ->where('branch_id', $this->branchId)->with('user:id,name')->latest('id')->limit(20)->get(),
        ];
    }
}
