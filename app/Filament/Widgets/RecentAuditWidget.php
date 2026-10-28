<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Enums\User\Permission;
use App\Models\AuditLog;
use Filament\Widgets\Widget;

class RecentAuditWidget extends Widget
{
    protected static bool $isDiscovered = false;

    protected string $view = 'filament.widgets.recent-audit';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->hasPermission(Permission::AuditView);
    }

    protected function getViewData(): array
    {
        return ['logs' => AuditLog::query()->with(['user:id,name', 'branch:id,name'])->latest('id')->limit(8)->get()];
    }
}
