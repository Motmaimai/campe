<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\Staff\KpiMetric;
use App\Enums\Staff\KpiScorecardStatus;
use App\Enums\User\Permission;
use App\Filament\NavigationGroup;
use App\Filament\Support\DomainAction;
use App\Models\Branch;
use App\Models\User;
use App\Services\Performance\KpiService;
use App\Services\Performance\StaffIncentivePolicyService;
use App\Support\BranchScope;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Monthly KPI of a branch's staff: live scores, the manager's rating,
 * finalizing the month, and the branch's KPI/commission settings.
 */
final class StaffKpi extends Page
{
    protected static ?string $slug = 'staff-kpi';

    protected static ?string $title = 'KPI nhân viên';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Operations;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrophy;

    protected string $view = 'filament.pages.staff-kpi';

    public ?string $branchId = null;

    public string $month = '';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission(Permission::StaffPerformanceManage);
    }

    public function mount(): void
    {
        $this->branchId = (string) (BranchScope::defaultBranchId(auth()->user()) ?? '');
    }

    public function shiftMonth(int $delta): void
    {
        $branch = $this->branch();
        if ($branch === null) {
            return;
        }
        $kpi = app(KpiService::class);
        $current = $kpi->normalizePeriod($branch, $this->month);
        $this->month = $kpi->normalizePeriod($branch, CarbonImmutable::parse($current.'-01')->addMonths($delta)->format('Y-m'));
    }

    public function rateAction(): Action
    {
        return Action::make('rate')->label('Chấm điểm')->icon('heroicon-o-star')->size('sm')->color('gray')
            ->modalHeading(fn (array $arguments) => 'Đánh giá '.(User::query()->find($arguments['employee'] ?? 0)?->name ?? 'nhân viên'))
            ->modalDescription('Thái độ, kỹ năng phục vụ, tinh thần làm việc trong tháng. Nhân viên sẽ thấy điểm và nhận xét này.')
            ->fillForm(fn (array $arguments): array => [
                'rating' => isset($arguments['rating']) ? (string) $arguments['rating'] : null,
            ])
            ->schema([
                Select::make('rating')->label('Điểm')->required()->options([
                    '5' => '5 sao — Xuất sắc', '4' => '4 sao — Tốt', '3' => '3 sao — Đạt yêu cầu', '2' => '2 sao — Cần cố gắng', '1' => '1 sao — Chưa đạt',
                ]),
                Textarea::make('note')->label('Nhận xét')->rows(4)->maxLength(2000),
            ])
            ->action(function (array $arguments, array $data): void {
                $branch = $this->branch();
                DomainAction::run(
                    fn () => app(KpiService::class)->rate(auth()->user(), $branch, User::query()->findOrFail($arguments['employee']), $this->period(), (int) $data['rating'], $data['note'] ?? null),
                    'Đã lưu đánh giá',
                );
            });
    }

    public function finalizeAction(): Action
    {
        return Action::make('finalize')->label('Chốt KPI tháng')->icon('heroicon-o-lock-closed')->requiresConfirmation()
            ->visible(fn () => $this->branch() !== null && $this->period() < app(KpiService::class)->currentPeriod($this->branch()))
            ->modalDescription(fn () => 'Chốt KPI tháng '.app(KpiService::class)->periodLabel($this->period()).' cho cả chi nhánh. Điểm sẽ được lưu cố định, không chấm lại được. Nhân viên chưa được chấm điểm quản lý sẽ không tính hạng mục đó.')
            ->action(fn () => DomainAction::run(
                fn () => app(KpiService::class)->finalize(auth()->user(), $this->branch(), $this->period()),
                'Đã chốt KPI tháng '.app(KpiService::class)->periodLabel($this->period()),
            ));
    }

    public function settingsAction(): Action
    {
        return Action::make('settings')->label('Cấu hình KPI & hoa hồng')->icon('heroicon-o-adjustments-horizontal')->color('gray')
            ->visible(fn () => $this->branch() !== null)
            ->modalWidth(Width::SixExtraLarge)
            ->modalSubmitActionLabel('Lưu cấu hình')
            ->fillForm(function (): array {
                $policy = app(StaffIncentivePolicyService::class)->effective($this->branch());

                return [
                    'weights' => $policy['weights'],
                    'service_target' => $policy['service_target'],
                    'sales_target' => (string) intdiv($policy['sales_target']->minor, 100),
                    'commission_enabled' => $policy['commission_enabled'],
                    'commission_rate' => $policy['commission_rate'],
                    'attribution_days' => $policy['attribution_days'],
                ];
            })
            ->schema([
                Section::make('Trọng số KPI (tổng 100%)')->columns(5)->schema(array_map(
                    fn (KpiMetric $metric) => TextInput::make('weights.'.$metric->value)->label($metric->getLabel())->numeric()->minValue(0)->maxValue(100)->suffix('%')->required(),
                    KpiMetric::cases(),
                )),
                Section::make('Chỉ tiêu mỗi nhân viên / tháng')->columns(2)->schema([
                    TextInput::make('service_target')->label('Lượt nhận/trả phòng + bàn giao')->numeric()->minValue(1)->required(),
                    TextInput::make('sales_target')->label('Doanh số POS + giới thiệu')->numeric()->minValue(1)->suffix('₫')->required(),
                ]),
                Section::make('Hoa hồng giới thiệu')->columns(2)->schema([
                    Toggle::make('commission_enabled')->label('Đang áp dụng')->columnSpanFull(),
                    TextInput::make('commission_rate')->label('Tỷ lệ trên giá trị đặt chỗ')->numeric()->minValue(0)->maxValue(30)->step('0.01')->suffix('%')->required(),
                    TextInput::make('attribution_days')->label('Hạn khai báo đặt chỗ')->numeric()->minValue(1)->maxValue(180)->suffix('ngày')->required(),
                ]),
            ])
            ->action(fn (array $data) => DomainAction::run(
                fn () => app(StaffIncentivePolicyService::class)->update(auth()->user(), $this->branch(), $data),
                'Đã lưu cấu hình',
            ));
    }

    protected function getViewData(): array
    {
        $branch = $this->branch();
        $kpi = app(KpiService::class);
        if ($branch === null) {
            return ['branch' => null, 'branches' => BranchScope::options(auth()->user()), 'rows' => collect()];
        }
        $period = $this->period();
        $rows = $kpi->teamScorecards(auth()->user(), $branch, $period);
        $scored = $rows->pluck('score')->filter(fn ($s) => $s !== null);

        return [
            'branch' => $branch,
            'branches' => BranchScope::options(auth()->user()),
            'period' => $period,
            'periodLabel' => $kpi->periodLabel($period),
            'isCurrent' => $period === $kpi->currentPeriod($branch),
            'rows' => $rows,
            'average' => $scored->isEmpty() ? null : round($scored->avg(), 1),
            'finalized' => $rows->isNotEmpty() && $rows->every(fn (array $r) => $r['status'] === KpiScorecardStatus::Finalized),
            'unrated' => $rows->filter(fn (array $r) => $r['rating'] === null)->count(),
            'policy' => app(StaffIncentivePolicyService::class)->effective($branch),
        ];
    }

    private function period(): string
    {
        $branch = $this->branch();

        return $branch === null ? '' : app(KpiService::class)->normalizePeriod($branch, $this->month);
    }

    private function branch(): ?Branch
    {
        return filled($this->branchId) ? BranchScope::resolve(auth()->user(), $this->branchId) : null;
    }
}
