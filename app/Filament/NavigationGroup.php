<?php

declare(strict_types=1);

namespace App\Filament;

use Filament\Support\Contracts\HasLabel;

enum NavigationGroup: string implements HasLabel
{
    case Operations = 'operations';
    case Branch = 'branch';
    case Menu = 'menu';
    case Finance = 'finance';
    case People = 'people';
    case Communication = 'communication';
    case Platform = 'platform';

    public function getLabel(): string
    {
        return match ($this) {
            self::Operations => 'Vận hành',
            self::Branch => 'Chi nhánh & lưu trú',
            self::Menu => 'Thực đơn',
            self::Finance => 'Tài chính & báo cáo',
            self::People => 'Nhân sự',
            self::Communication => 'Quản lý Email & thông báo',
            self::Platform => 'Hệ thống',
        };
    }
}
