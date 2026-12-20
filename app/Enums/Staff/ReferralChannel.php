<?php

declare(strict_types=1);

namespace App\Enums\Staff;

use Filament\Support\Contracts\HasLabel;

enum ReferralChannel: string implements HasLabel
{
    case Facebook = 'facebook';
    case TikTok = 'tiktok';
    case Instagram = 'instagram';
    case Zalo = 'zalo';
    case YouTube = 'youtube';
    case Google = 'google';
    case Direct = 'direct';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::Facebook => 'Facebook',
            self::TikTok => 'TikTok',
            self::Instagram => 'Instagram',
            self::Zalo => 'Zalo',
            self::YouTube => 'YouTube',
            self::Google => 'Google / bản đồ',
            self::Direct => 'Người quen, gọi trực tiếp',
            self::Other => 'Kênh khác',
        };
    }
}
