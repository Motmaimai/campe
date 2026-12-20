<?php

declare(strict_types=1);

namespace App\Enums\Inventory;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/**
 * How a branch's ingredient stock follows its sales.
 *
 *   off     — recipes are only snapshotted on the order; stock never moves.
 *   track   — orders hold and consume stock by recipe; selling continues when
 *             short and stock may go negative (shown as a warning).
 *   enforce — as track, but a size without a recipe or without enough
 *             available stock cannot be sold.
 */
enum StockControlMode: string implements HasColor, HasDescription, HasLabel
{
    case Off = 'off';
    case Track = 'track';
    case Enforce = 'enforce';

    public function deductsStock(): bool
    {
        return $this !== self::Off;
    }

    public function blocksSale(): bool
    {
        return $this === self::Enforce;
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Off => 'Tắt trừ kho',
            self::Track => 'Tự trừ kho, vẫn cho bán khi thiếu',
            self::Enforce => 'Tự trừ kho và chặn bán khi hết',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Off => 'Không trừ kho',
            self::Track => 'Đang tự trừ kho',
            self::Enforce => 'Đang kiểm soát bán',
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::Off => 'Bán hàng không làm thay đổi tồn kho. Chỉ lưu công thức vào đơn để tra cứu.',
            self::Track => 'Mỗi đơn giữ nguyên liệu theo công thức và trừ kho khi pha. Thiếu hàng vẫn bán, tồn có thể âm và được cảnh báo.',
            self::Enforce => 'Như trên, nhưng món chưa có công thức hoặc không đủ nguyên liệu sẽ tạm hết món.',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Off => 'gray',
            self::Track => 'info',
            self::Enforce => 'success',
        };
    }
}
