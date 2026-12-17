<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['branch_id', 'day_of_week', 'opens_at', 'closes_at', 'is_closed'])]
class BranchOpeningHour extends Model
{
    protected function casts(): array
    {
        return [
            'day_of_week' => 'integer',
            'is_closed' => 'boolean',
        ];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** English day name, for schema.org `dayOfWeek` only. */
    public function dayName(): string
    {
        return ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'][$this->day_of_week];
    }

    /** Day name shown to people. */
    public function localDayName(): string
    {
        return __(['Chủ nhật', 'Thứ Hai', 'Thứ Ba', 'Thứ Tư', 'Thứ Năm', 'Thứ Sáu', 'Thứ Bảy'][$this->day_of_week]);
    }

    public function summary(): string
    {
        if ($this->is_closed || $this->opens_at === null || $this->closes_at === null) {
            return __('Đóng cửa');
        }

        return substr((string) $this->opens_at, 0, 5).' – '.substr((string) $this->closes_at, 0, 5);
    }
}
