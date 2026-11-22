<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Enums\Payment\SepayEventResult;
use App\Enums\User\Permission;
use App\Models\PaymentEvent;
use App\Models\User;
use App\Support\BranchScope;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;

final class SepayReconciliationService
{
    public static function incomingAmount(array $payload): ?int
    {
        $amount = $payload['transferAmount'] ?? null;
        if (($payload['transferType'] ?? null) !== 'in' || ! is_numeric($amount)
            || ! preg_match('/\A[0-9]{1,12}(?:\.0+)?\z/', (string) $amount)) {
            return null;
        }

        return (int) $amount;
    }

    /** @return Builder<PaymentEvent> */
    public function query(User $user, ?int $branchId, CarbonImmutable $from, CarbonImmutable $through): Builder
    {
        if (! $user->hasPermission(Permission::SepayTransactionsView)) {
            throw new AuthorizationException;
        }

        if ($branchId !== null) {
            BranchScope::resolve($user, $branchId);
        }

        return PaymentEvent::query()
            ->where('gateway', 'vietqr')
            ->whereNotNull('sepay_result')
            ->where('created_at', '>=', $from->utc())
            ->where('created_at', '<', $through->addDay()->utc())
            ->when($branchId !== null || ! $user->isSuperAdmin(), fn (Builder $query) => $query->whereHas(
                'payment',
                fn (Builder $payment) => $payment->forUserScope($user)->when($branchId !== null, fn (Builder $scoped) => $scoped->where('branch_id', $branchId)),
            ));
    }

    public function summary(Builder $query): array
    {
        $totals = (clone $query)->selectRaw(
            'COUNT(*) AS received_count, COALESCE(SUM(sepay_amount), 0) AS incoming_amount, '
            .'COALESCE(SUM(CASE WHEN sepay_result = ? THEN sepay_amount ELSE 0 END), 0) AS matched_amount, '
            .'COALESCE(SUM(CASE WHEN sepay_result <> ? THEN 1 ELSE 0 END), 0) AS review_count',
            [SepayEventResult::Matched->value, SepayEventResult::Matched->value],
        )->toBase()->first();

        return [
            'count' => (int) $totals->received_count,
            'incoming' => (string) $totals->incoming_amount,
            'matched' => (string) $totals->matched_amount,
            'review' => (int) $totals->review_count,
        ];
    }
}
