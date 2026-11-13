<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Data\DateRange;
use App\Enums\User\Permission;
use App\Filament\NavigationGroup;
use App\Services\Reporting\DashboardService;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Sales and revenue for a chosen period. Super Admins see every branch;
 * Branch Admins see their own (DashboardService applies the viewer's scope).
 */
class Reports extends Page
{
    protected string $view = 'filament.pages.reports';

    protected static ?string $title = 'Báo cáo';

    protected static ?string $navigationLabel = 'Báo cáo';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Finance;

    protected static ?int $navigationSort = 2;

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission(Permission::ReportsBranch);
    }

    public function mount(): void
    {
        $default = DateRange::lastDays(30);
        $this->from = $this->validDate($this->from) ?? $default->from->toDateString();
        $this->to = $this->validDate($this->to) ?? $default->to->toDateString();
    }

    public function updated(): void
    {
        $this->from = $this->validDate($this->from) ?? DateRange::lastDays(30)->from->toDateString();
        $this->to = $this->validDate($this->to) ?? DateRange::lastDays(30)->to->toDateString();

        if ($this->from > $this->to) {
            [$this->from, $this->to] = [$this->to, $this->from];
        }
    }

    protected function getViewData(): array
    {
        $range = DateRange::between($this->from, $this->to);
        $user = auth()->user();
        $service = app(DashboardService::class);

        return [
            'range' => $range,
            'summary' => $service->summary($user, $range),
            'rows' => $service->branchComparison($user, $range),
            'isGlobal' => $user->hasPermission(Permission::ReportsGlobal),
        ];
    }

    private function validDate(string $value): ?string
    {
        try {
            return $value === '' ? null : CarbonImmutable::createFromFormat('!Y-m-d', $value)?->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
