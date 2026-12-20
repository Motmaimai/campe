<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;

/** KPI weights/targets and commission rules of one branch. Written only by StaffIncentivePolicyService. */
class StaffIncentivePolicy extends Model
{
    use BelongsToBranch;

    protected $primaryKey = 'branch_id';

    public $incrementing = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'kpi_weights' => 'array',
            'commission_enabled' => 'boolean',
        ];
    }
}
