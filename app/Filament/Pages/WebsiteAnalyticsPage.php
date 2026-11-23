<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Data\DateRange;
use App\Enums\User\Permission;
use App\Filament\NavigationGroup;
use App\Services\Analytics\WebsiteAnalytics;
use App\Support\BranchScope;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

final class WebsiteAnalyticsPage extends Page
{
    protected string $view = 'filament.pages.website-analytics';

    protected static ?string $slug = 'website-analytics';

    protected static ?string $title = 'Phân tích website';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Finance;

    public ?int $branchId = null;

    public int $days = 7;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission(Permission::AnalyticsView);
    }

    protected function getViewData(): array
    {
        $user = auth()->user();
        $range = DateRange::lastDays(in_array($this->days, [1, 7, 30, 90], true) ? $this->days : 7);

        return [
            'metrics' => app(WebsiteAnalytics::class)->read($user, $range, $this->branchId),
            'branches' => BranchScope::options($user),
            'range' => $range,
        ];
    }
}
