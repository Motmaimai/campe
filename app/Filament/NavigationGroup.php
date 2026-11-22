<?php

declare(strict_types=1);

namespace App\Filament;

use Filament\Support\Contracts\Collapsible;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum NavigationGroup: string implements Collapsible, HasIcon, HasLabel
{
    case Operations = 'operations';
    case Branch = 'branch';
    case Menu = 'menu';
    case Finance = 'finance';
    case Communication = 'communication';
    case Platform = 'platform';

    public function getLabel(): string
    {
        return match ($this) {
            self::Operations => 'Vận hành hằng ngày',
            self::Branch => 'Chi nhánh & chỗ ở',
            self::Menu => 'Thực đơn & kho',
            self::Finance => 'Tài chính & báo cáo',
            self::Communication => 'Email & thông báo',
            self::Platform => 'Website & hệ thống',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Operations => Heroicon::OutlinedClipboardDocumentList,
            self::Branch => Heroicon::OutlinedBuildingStorefront,
            self::Menu => Heroicon::OutlinedBeaker,
            self::Finance => Heroicon::OutlinedBanknotes,
            self::Communication => Heroicon::OutlinedEnvelope,
            self::Platform => Heroicon::OutlinedCog6Tooth,
        };
    }

    public function isCollapsible(): bool
    {
        return true;
    }

    public function isCollapsed(): bool
    {
        return true;
    }
}
