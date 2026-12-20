<?php

declare(strict_types=1);

namespace App\Services\Performance;

use App\Enums\Staff\KpiMetric;
use App\Enums\User\Permission;
use App\Exceptions\Domain\InvalidConfiguration;
use App\Models\Branch;
use App\Models\StaffIncentivePolicy;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * KPI weights and targets, and the commission rules of a branch. A branch
 * without a saved policy uses the defaults below.
 */
final class StaffIncentivePolicyService
{
    public const DEFAULT_SERVICE_TARGET = 30;

    public const DEFAULT_SALES_TARGET = '20000000';

    public const DEFAULT_COMMISSION_RATE = '5.00';

    public const DEFAULT_ATTRIBUTION_DAYS = 30;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return array{weights: array<string, int>, service_target: int, sales_target: Money, commission_enabled: bool, commission_rate: string, attribution_days: int, saved: bool}
     */
    public function effective(Branch $branch): array
    {
        $row = StaffIncentivePolicy::query()->find($branch->id);

        return [
            'weights' => array_replace(KpiMetric::defaultWeights(), array_map('intval', $row?->kpi_weights ?? [])),
            'service_target' => (int) ($row?->service_target ?? self::DEFAULT_SERVICE_TARGET),
            'sales_target' => Money::of((string) ($row?->sales_target ?? self::DEFAULT_SALES_TARGET)),
            'commission_enabled' => (bool) ($row?->commission_enabled ?? true),
            'commission_rate' => number_format((float) ($row?->commission_rate ?? self::DEFAULT_COMMISSION_RATE), 2, '.', ''),
            'attribution_days' => (int) ($row?->attribution_days ?? self::DEFAULT_ATTRIBUTION_DAYS),
            'saved' => $row !== null,
        ];
    }

    /**
     * @param  array{weights: array<string, int|string>, service_target: int|string, sales_target: int|string, commission_enabled: bool, commission_rate: int|string|float, attribution_days: int|string}  $data
     */
    public function update(User $actor, Branch $branch, array $data): void
    {
        if (! $actor->hasPermission(Permission::StaffPerformanceManage) || ! $actor->canAccessBranch($branch)) {
            throw new AuthorizationException('Bạn không quản lý KPI của chi nhánh này.');
        }

        $weights = [];
        foreach (KpiMetric::cases() as $metric) {
            $value = (int) ($data['weights'][$metric->value] ?? 0);
            if ($value < 0 || $value > 100) {
                throw new InvalidConfiguration('Trọng số mỗi hạng mục phải từ 0 đến 100.');
            }
            $weights[$metric->value] = $value;
        }
        if (array_sum($weights) !== 100) {
            throw new InvalidConfiguration('Tổng trọng số các hạng mục phải bằng 100%.');
        }

        $rate = (string) $data['commission_rate'];
        if (! preg_match('/^\d{1,2}(\.\d{1,2})?$/', $rate) || (float) $rate > 30) {
            throw new InvalidConfiguration('Tỷ lệ hoa hồng phải từ 0 đến 30%, tối đa 2 chữ số thập phân.');
        }
        $serviceTarget = (int) $data['service_target'];
        $attributionDays = (int) $data['attribution_days'];
        $salesTarget = Money::of((string) $data['sales_target']);
        if ($serviceTarget < 1 || $serviceTarget > 1000 || $attributionDays < 1 || $attributionDays > 180 || $salesTarget->isNegative() || $salesTarget->isZero()) {
            throw new InvalidConfiguration('Chỉ tiêu và thời hạn ghi nhận phải lớn hơn 0 (thời hạn tối đa 180 ngày).');
        }

        $before = $this->effective($branch);
        $policy = StaffIncentivePolicy::query()->findOrNew($branch->id);
        $policy->forceFill([
            'branch_id' => $branch->id,
            'kpi_weights' => $weights,
            'service_target' => $serviceTarget,
            'sales_target' => $salesTarget->toDecimal(),
            'commission_enabled' => (bool) $data['commission_enabled'],
            'commission_rate' => $rate,
            'attribution_days' => $attributionDays,
            'updated_by' => $actor->id,
        ])->save();

        $this->audit->log('staff_incentive_policy.updated', $policy, [
            'before' => ['weights' => $before['weights'], 'commission_rate' => $before['commission_rate'], 'commission_enabled' => $before['commission_enabled']],
            'after' => ['weights' => $weights, 'commission_rate' => $rate, 'commission_enabled' => (bool) $data['commission_enabled']],
        ], $actor, $branch->id);
    }
}
