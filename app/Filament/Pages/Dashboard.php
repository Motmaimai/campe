<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Data\DateRange;
use App\Filament\Resources\AccommodationTypes\AccommodationTypeResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Payments\PaymentResource;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Services\Reporting\OperationsDashboard;
use App\Support\BranchScope;
use Carbon\CarbonImmutable;
use Filament\Pages\Dashboard as BaseDashboard;
use Livewire\Attributes\Url;

class Dashboard extends BaseDashboard
{
    protected string $view = 'filament.pages.operations-dashboard';

    #[Url(as: 'branch')]
    public ?int $branchId = null;

    public string $period = '7';

    public string $from = '';

    public string $to = '';

    public string $area = 'all';

    private const array WEEKDAYS = ['Chủ nhật', 'Thứ hai', 'Thứ ba', 'Thứ tư', 'Thứ năm', 'Thứ sáu', 'Thứ bảy'];

    public static function getNavigationLabel(): string
    {
        return 'Tổng quan';
    }

    public function getTitle(): string
    {
        return auth()->user()?->isSuperAdmin() ? 'Tổng quan hệ thống Campe' : (auth()->user()?->primaryBranch()?->name ?? 'Tổng quan');
    }

    protected function getViewData(): array
    {
        $user = auth()->user();
        if ($this->branchId !== null) {
            BranchScope::resolve($user, $this->branchId);
        }
        $range = $this->range();
        $data = app(OperationsDashboard::class)->read($user, $range, $this->branchId);

        $now = now(config('campe.display_timezone'));

        return [
            ...$data,
            'hero' => [
                'greeting' => match (true) {
                    $now->hour < 11 => 'Chào buổi sáng',
                    $now->hour < 14 => 'Chào buổi trưa',
                    $now->hour < 18 => 'Chào buổi chiều',
                    default => 'Chào buổi tối',
                },
                'name' => $user->name,
                'date' => self::WEEKDAYS[$now->dayOfWeek].', '.$now->format('d/m/Y'),
                'scope' => $user->isSuperAdmin() ? 'Toàn hệ thống Campe' : ($user->primaryBranch()?->name ?? 'Chưa gán chi nhánh'),
                'staff' => $user->canAccessStaffPortal() ? route('staff.home') : null,
                'reports' => Reports::canAccess() ? Reports::getUrl() : null,
            ],
            'options' => BranchScope::options($user),
            'alerts' => ($this->area === 'all' ? $data['alerts'] : $data['alerts']->where('category', $this->area))->take(15),
            'range' => $range,
            'refreshedAt' => now(config('campe.display_timezone'))->format('H:i:s'),
            'links' => [
                'orders' => OrderResource::getUrl('index'),
                'reservation' => ReservationResource::getUrl('index'),
                'rooms' => AccommodationTypeResource::getUrl('index'),
                'payments' => PaymentResource::getUrl('index'),
                'stock' => FoodInventoryPage::getUrl(),
                'assets' => ReservationResource::getUrl('index'),
            ],
        ];
    }

    private function range(): DateRange
    {
        $today = DateRange::lastDays(1)->to;
        if ($this->period === 'custom') {
            $start = $this->date($this->from, $today);
            $end = $this->date($this->to, $today);
            if ($start && $end && $start->lte($end) && $start->diffInDays($end) <= 365) {
                return new DateRange($start, $end);
            }
        }

        return match ($this->period) {
            'today' => new DateRange($today, $today),
            'yesterday' => new DateRange($today->subDay(), $today->subDay()),
            'month' => new DateRange($today->startOfMonth(), $today),
            '30' => DateRange::lastDays(30),
            default => DateRange::lastDays(7),
        };
    }

    private function date(string $value, CarbonImmutable $today): ?CarbonImmutable
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts)
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return null;
        }

        return CarbonImmutable::parse($value, $today->timezone)->startOfDay();
    }
}
