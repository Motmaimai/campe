<?php

declare(strict_types=1);

namespace App\Enums\Staff;

use Filament\Support\Contracts\HasLabel;

/**
 * The five KPI categories. Each is scored 0–100 from database facts; the
 * total is the weighted average of the categories that have data.
 *
 * @see docs/STAFF_PERFORMANCE.md
 */
enum KpiMetric: string implements HasLabel
{
    case Attendance = 'attendance';
    case Service = 'service';
    case Sales = 'sales';
    case Manager = 'manager';
    case Guest = 'guest';

    public function getLabel(): string
    {
        return match ($this) {
            self::Attendance => 'Chuyên cần & đúng giờ',
            self::Service => 'Vận hành lưu trú',
            self::Sales => 'Doanh số & giới thiệu',
            self::Manager => 'Đánh giá của quản lý',
            self::Guest => 'Hài lòng của khách',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Attendance => 'Tỷ lệ ca đã nhận (70%) và nhận ca đúng giờ (30%). Ca nghỉ đã duyệt không tính.',
            self::Service => 'Số lượt nhận phòng, trả phòng và biên bản bàn giao bạn hoàn tất, so với chỉ tiêu tháng.',
            self::Sales => 'Doanh thu đơn POS bạn bán và giá trị đặt chỗ bạn giới thiệu, so với chỉ tiêu tháng.',
            self::Manager => 'Quản lý chấm 1–5 sao về thái độ, kỹ năng và tinh thần làm việc.',
            self::Guest => 'Điểm đánh giá trung bình khách để lại cho chi nhánh trong tháng (điểm chung cả đội).',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Attendance => 'heroicon-o-clock',
            self::Service => 'heroicon-o-key',
            self::Sales => 'heroicon-o-banknotes',
            self::Manager => 'heroicon-o-star',
            self::Guest => 'heroicon-o-face-smile',
        };
    }

    public function defaultWeight(): int
    {
        return match ($this) {
            self::Attendance => 30,
            self::Service => 20,
            self::Sales => 20,
            self::Manager => 20,
            self::Guest => 10,
        };
    }

    /** @return array<string, int> */
    public static function defaultWeights(): array
    {
        $weights = [];
        foreach (self::cases() as $metric) {
            $weights[$metric->value] = $metric->defaultWeight();
        }

        return $weights;
    }
}
