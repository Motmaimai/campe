<?php

declare(strict_types=1);

namespace App\Enums\Content;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/** What the admin chose for the homepage (see HomepageService for how it resolves). */
enum HomepageMode: string implements HasDescription, HasLabel
{
    case Auto = 'auto';
    case Single = 'single';
    case Multi = 'multi';

    public function getLabel(): string
    {
        return match ($this) {
            self::Auto => 'Tự động',
            self::Single => 'Một cơ sở',
            self::Multi => 'Nhiều cơ sở',
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::Auto => 'Đúng 1 cơ sở công khai → trang một cơ sở; từ 2 cơ sở → trang danh sách.',
            self::Single => 'Luôn hiển thị cơ sở nổi bật đã chọn, kể cả khi có nhiều cơ sở.',
            self::Multi => 'Luôn hiển thị danh sách cơ sở và tìm kiếm theo địa điểm.',
        };
    }
}
