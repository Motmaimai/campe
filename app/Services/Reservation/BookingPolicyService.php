<?php

declare(strict_types=1);

namespace App\Services\Reservation;

use App\Data\StayPeriod;
use App\Enums\User\Permission;
use App\Exceptions\Domain\InvalidAssignment;
use App\Exceptions\Domain\InvalidStayDates;
use App\Models\BookingPolicy;
use App\Models\Branch;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\BranchScope;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class BookingPolicyService
{
    public const LABELS = [
        'check_in_time' => 'Giờ nhận phòng',
        'check_out_time' => 'Giờ trả phòng',
        'min_nights' => 'Số đêm tối thiểu',
        'max_nights' => 'Số đêm tối đa',
        'advance_hours' => 'Số giờ tối thiểu đặt trước',
        'advance_days' => 'Số ngày tối đa đặt trước',
        'same_day' => 'Cho phép đặt trong ngày',
        'same_day_cutoff' => 'Giờ chốt đặt trong ngày',
        'blackout_dates' => 'Ngày đóng nhận đặt chỗ',
        'weekend_days' => 'Các ngày cuối tuần',
        'hold_minutes' => 'Thời gian giữ chỗ chờ thanh toán (phút)',
        'pay_at_branch' => 'Cho phép thanh toán tại cơ sở',
        'no_show_cutoff' => 'Giờ được đánh dấu khách vắng mặt',
        'deposit_percent' => 'Đặt cọc theo phần trăm',
        'deposit_fixed' => 'Đặt cọc cố định (đồng)',
        'cancellation_free_hours' => 'Mốc hủy miễn phí trước giờ nhận phòng (giờ)',
        'cancellation_percent' => 'Phí hủy sau mốc miễn phí (%)',
        'arrival_grace_minutes' => 'Thời gian linh động nhận và trả phòng (phút)',
        'early_arrival_fee' => 'Phí nhận phòng sớm dự kiến (đồng)',
        'late_departure_fee' => 'Phí trả phòng muộn dự kiến (đồng)',
    ];

    public const WEEKDAYS = [1 => 'Thứ 2', 2 => 'Thứ 3', 3 => 'Thứ 4', 4 => 'Thứ 5', 5 => 'Thứ 6', 6 => 'Thứ 7', 0 => 'Chủ nhật'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function effective(Branch $branch): array
    {
        return $this->resolve(BookingPolicy::query()->findOrFail(1), $branch);
    }

    public function configuration(User $actor, ?int $branchId): array
    {
        $branch = $this->authorize($actor, $branchId);
        $global = BookingPolicy::query()->findOrFail(1);

        return [
            'version' => $global->version,
            'global' => $global->rules,
            'locked' => $global->locked_rules,
            'overrides' => $branch?->booking_policy_overrides ?? [],
            'effective' => $branch ? $this->resolve($global, $branch)['rules'] : $global->rules,
        ];
    }

    public function save(User $actor, ?int $branchId, array $rules, array $locked, int $version): void
    {
        $branch = $this->authorize($actor, $branchId);
        $rules = $this->validate($rules);
        if ($branch === null && array_diff($locked, array_keys($rules))) {
            throw new InvalidAssignment('Chỉ có thể khóa quy tắc đã có giá trị toàn hệ thống.');
        }

        DB::transaction(function () use ($actor, $branch, $rules, $locked, $version): void {
            $global = BookingPolicy::query()->lockForUpdate()->findOrFail(1);
            if ($version !== $global->version) {
                throw new InvalidAssignment('Cấu hình đã thay đổi. Vui lòng tải lại trước khi lưu.');
            }

            $before = $branch ? ($branch->refresh()->booking_policy_overrides ?? []) : $global->rules;
            $oldLocks = $global->locked_rules;

            if ($branch) {
                if (Arr::sortRecursive(Arr::only($rules, $oldLocks)) !== Arr::sortRecursive(Arr::only($before, $oldLocks))) {
                    throw new AuthorizationException('Quy tắc đã khóa chỉ áp dụng giá trị toàn hệ thống.');
                }
                $branch->forceFill(['booking_policy_overrides' => $rules])->save();
                $this->validateDuration($this->resolve($global, $branch)['rules']);
            } else {
                $global->rules = $rules;
                $global->locked_rules = array_values(array_unique($locked));
                $this->validateDuration($rules);
                Branch::query()->select(['id', 'check_in_time', 'check_out_time', 'booking_policy_overrides'])
                    ->whereNotNull('booking_policy_overrides')->eachById(
                        fn (Branch $branch) => $this->validateDuration($this->resolve($global, $branch)['rules']),
                    );
            }

            $global->version++;
            $global->save();
            $this->audit->log('booking_policy.updated', $branch, [
                'before' => $before, 'after' => $rules, 'version' => $global->version,
                'locks_before' => $oldLocks, 'locks_after' => $global->locked_rules,
            ], $actor);
        });
    }

    public function validateStay(Branch $branch, StayPeriod $period, array $policy): void
    {
        $rules = $policy['rules'];
        $now = CarbonImmutable::now($branch->timezone);
        $today = $branch->today();
        $days = (int) $today->diffInDays($period->checkIn);

        if ($period->nights() < $rules['min_nights'] || $period->nights() > $rules['max_nights']) {
            throw new InvalidStayDates("Điểm đến nhận đặt từ {$rules['min_nights']} đến {$rules['max_nights']} đêm.");
        }

        if ($days > $rules['advance_days']) {
            throw new InvalidStayDates("Chỉ có thể đặt trước tối đa {$rules['advance_days']} ngày.");
        }

        if ($days === 0 && (! $rules['same_day'] || ($rules['same_day_cutoff'] && $now->format('H:i') >= $rules['same_day_cutoff']))) {
            throw new InvalidStayDates('Điểm đến đã ngừng nhận đặt chỗ trong ngày.');
        }

        if ($rules['advance_hours'] > 0 && $now->addHours($rules['advance_hours'])->gt(
            CarbonImmutable::parse($period->checkIn->toDateString().' '.$rules['check_in_time'], $branch->timezone),
        )) {
            throw new InvalidStayDates("Vui lòng đặt trước giờ nhận phòng ít nhất {$rules['advance_hours']} giờ.");
        }

        foreach ($period->eachNight() as $night) {
            if (in_array($night->toDateString(), $rules['blackout_dates'], true)) {
                throw new InvalidStayDates('Có ngày ngừng nhận đặt chỗ trong kỳ lưu trú đã chọn.');
            }
        }
    }

    /** @return array{fee: string, paid: string, suggested_refund: string}|null */
    public function cancellationEstimate(Reservation $reservation): ?array
    {
        $snapshot = $reservation->booking_policy_snapshot;
        $rules = $snapshot['rules'] ?? [];
        if (! isset($rules['cancellation_free_hours'], $rules['cancellation_percent'])) {
            return null;
        }

        $arrival = CarbonImmutable::parse($reservation->check_in->toDateString().' '.$rules['check_in_time'], $snapshot['timezone']);
        $deadline = $arrival->subHours($rules['cancellation_free_hours']);
        $paid = Money::zero($reservation->currency);
        foreach ($reservation->payments()->with('refunds')->get() as $payment) {
            $paid = $paid->plus($payment->netCapturedMoney());
        }

        $fee = now()->lte($deadline) ? Money::zero($reservation->currency) : Money::ofMinor(
            intdiv($reservation->totalMoney()->minor * $rules['cancellation_percent'], 100),
            $reservation->currency,
        );

        return [
            'fee' => $fee->toDecimal(),
            'paid' => $paid->toDecimal(),
            'suggested_refund' => ($paid->greaterThan($fee) ? $paid->minus($fee) : Money::zero($reservation->currency))->toDecimal(),
        ];
    }

    private function authorize(User $actor, ?int $branchId): ?Branch
    {
        if (! $actor->hasPermission(Permission::BookingPoliciesManage) || ($branchId === null && ! $actor->isSuperAdmin())) {
            throw new AuthorizationException('Bạn không có quyền cấu hình quy tắc đặt phòng này.');
        }

        return $branchId === null ? null : BranchScope::resolve($actor, $branchId);
    }

    private function resolve(BookingPolicy $global, Branch $branch): array
    {
        return [
            'version' => $global->version,
            'rules' => array_replace([
                'check_in_time' => substr((string) $branch->check_in_time, 0, 5),
                'check_out_time' => substr((string) $branch->check_out_time, 0, 5),
                'min_nights' => 1,
                'max_nights' => (int) config('campe.reservations.max_nights'),
                'advance_hours' => 0,
                'advance_days' => (int) config('campe.reservations.max_advance_days'),
                'same_day' => true,
                'same_day_cutoff' => null,
                'blackout_dates' => [],
                'weekend_days' => [],
                'hold_minutes' => null,
                'pay_at_branch' => true,
                'no_show_cutoff' => null,
                'deposit_percent' => null,
                'deposit_fixed' => null,
                'cancellation_free_hours' => null,
                'cancellation_percent' => null,
                'arrival_grace_minutes' => 0,
                'early_arrival_fee' => 0,
                'late_departure_fee' => 0,
            ], $global->rules, Arr::except($branch->booking_policy_overrides ?? [], $global->locked_rules)),
        ];
    }

    private function validate(array $rules): array
    {
        if (array_diff_key($rules, self::LABELS)) {
            throw new InvalidAssignment('Có quy tắc không được hỗ trợ.');
        }

        $maxNights = (int) config('campe.reservations.max_nights');
        $maxAdvance = (int) config('campe.reservations.max_advance_days');
        $validator = Validator::make($rules, [
            'check_in_time' => ['sometimes', 'required', 'date_format:H:i'],
            'check_out_time' => ['sometimes', 'required', 'date_format:H:i'],
            'min_nights' => ['sometimes', 'required', 'integer', 'min:1', "max:{$maxNights}"],
            'max_nights' => ['sometimes', 'required', 'integer', 'min:1', "max:{$maxNights}"],
            'advance_hours' => ['sometimes', 'required', 'integer', 'min:0', 'max:8760'],
            'advance_days' => ['sometimes', 'required', 'integer', 'min:0', "max:{$maxAdvance}"],
            'same_day' => ['sometimes', 'required', 'boolean'],
            'same_day_cutoff' => ['nullable', 'date_format:H:i'],
            'blackout_dates' => ['sometimes', 'array', 'max:366'],
            'blackout_dates.*' => ['required', 'date_format:Y-m-d', 'distinct'],
            'weekend_days' => ['sometimes', 'array', 'max:7'],
            'weekend_days.*' => ['required', 'integer', 'between:0,6', 'distinct'],
            'hold_minutes' => ['sometimes', 'nullable', 'integer', 'between:1,1440'],
            'pay_at_branch' => ['sometimes', 'required', 'boolean'],
            'no_show_cutoff' => ['nullable', 'date_format:H:i'],
            'deposit_percent' => ['sometimes', 'nullable', 'integer', 'between:1,100'],
            'deposit_fixed' => ['sometimes', 'nullable', 'integer', 'between:1,999999999'],
            'cancellation_free_hours' => ['sometimes', 'nullable', 'integer', 'between:0,8760'],
            'cancellation_percent' => ['sometimes', 'nullable', 'integer', 'between:0,100'],
            'arrival_grace_minutes' => ['sometimes', 'required', 'integer', 'between:0,180'],
            'early_arrival_fee' => ['sometimes', 'required', 'integer', 'between:0,999999999'],
            'late_departure_fee' => ['sometimes', 'required', 'integer', 'between:0,999999999'],
        ], [], self::LABELS);

        if ($validator->fails()) {
            throw new InvalidAssignment($validator->errors()->first());
        }

        $clean = $validator->validated();
        foreach (Arr::only($clean, [
            'min_nights', 'max_nights', 'advance_hours', 'advance_days', 'hold_minutes', 'deposit_percent', 'deposit_fixed',
            'cancellation_free_hours', 'cancellation_percent', 'arrival_grace_minutes', 'early_arrival_fee', 'late_departure_fee',
        ]) as $key => $value) {
            $clean[$key] = $value === null ? null : (int) $value;
        }
        foreach (Arr::only($clean, ['same_day', 'pay_at_branch']) as $key => $value) {
            $clean[$key] = (bool) $value;
        }
        if (array_key_exists('weekend_days', $clean)) {
            $clean['weekend_days'] = array_values(array_map('intval', $clean['weekend_days']));
        }

        return $clean;
    }

    private function validateDuration(array $rules): void
    {
        if (isset($rules['deposit_percent'], $rules['deposit_fixed'])) {
            throw new InvalidAssignment('Chỉ chọn một cách tính tiền cọc cho mỗi chi nhánh.');
        }
        if (isset($rules['cancellation_free_hours']) !== isset($rules['cancellation_percent'])) {
            throw new InvalidAssignment('Cần cấu hình cả thời hạn hủy miễn phí và tỷ lệ phí hủy.');
        }

        if (($rules['min_nights'] ?? 1) > ($rules['max_nights'] ?? (int) config('campe.reservations.max_nights'))) {
            throw new InvalidAssignment('Số đêm tối thiểu phải nhỏ hơn hoặc bằng số đêm tối đa.');
        }
    }
}
