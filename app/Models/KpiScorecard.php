<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Staff\KpiGrade;
use App\Enums\Staff\KpiScorecardStatus;
use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A staff member's month at a branch: the manager's rating, then a frozen snapshot once finalized. Written only by KpiService. */
class KpiScorecard extends Model
{
    use BelongsToBranch;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'status' => KpiScorecardStatus::class,
            'grade' => KpiGrade::class,
            'metrics' => 'array',
            'finalized_at' => 'datetime',
            'score' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
