<?php

declare(strict_types=1);

namespace App\Services\Performance;

use App\Enums\Reservation\ReservationStatus;
use App\Enums\Staff\CommissionSource;
use App\Enums\Staff\CommissionStatus;
use App\Enums\Staff\ReferralChannel;
use App\Enums\User\Permission;
use App\Enums\User\UserRole;
use App\Exceptions\Domain\InvalidAssignment;
use App\Exceptions\Domain\InvalidStateTransition;
use App\Models\Branch;
use App\Models\Commission;
use App\Models\ReferralLink;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Staff referral links and the commission they earn on bookings.
 *
 * A booking is attributed once (commissions.reservation_id is unique), to a
 * staff member of the booking's own branch, never to the guest themself. The
 * base is the reservation total computed by the server; the rate is the
 * branch policy at the time of attribution. A commission is approved by a
 * manager only after the guest checked out, and rejected automatically if
 * the booking is cancelled, expires or the guest does not show.
 *
 * @see docs/STAFF_PERFORMANCE.md
 */
final class ReferralService
{
    /** Session key holding the referral code of the link this visitor arrived through. */
    public const SESSION_KEY = 'campe_ref';

    private const MAX_ACTIVE_LINKS = 20;

    public function __construct(
        private readonly StaffIncentivePolicyService $policies,
        private readonly AuditLogger $audit,
    ) {}

    /** Staff members (branch staff and branch admins) who may earn commission at this branch. */
    public function isEarner(User $user, Branch|int $branch): bool
    {
        $branchId = $branch instanceof Branch ? $branch->id : $branch;

        return $user->is_active
            && in_array($user->role, [UserRole::BranchStaff, UserRole::BranchAdmin], true)
            && in_array($branchId, $user->accessibleBranchIds(), true);
    }

    /** @return Collection<int, User> */
    public function earners(Branch $branch): Collection
    {
        return User::query()
            ->where('is_active', true)
            ->whereIn('role', [UserRole::BranchStaff->value, UserRole::BranchAdmin->value])
            ->whereHas('branches', fn ($query) => $query->whereKey($branch->id))
            ->orderBy('name')->get();
    }

    public function createLink(User $actor, Branch $branch, ReferralChannel $channel, ?string $label): ReferralLink
    {
        $this->assertEarner($actor, $branch);
        if (! $this->policies->effective($branch)['commission_enabled']) {
            throw new InvalidAssignment('Chi nhánh đang tạm dừng chương trình hoa hồng giới thiệu.');
        }
        $active = ReferralLink::query()->where('user_id', $actor->id)->where('branch_id', $branch->id)->whereNull('archived_at')->count();
        if ($active >= self::MAX_ACTIVE_LINKS) {
            throw new InvalidAssignment('Bạn đã có '.self::MAX_ACTIVE_LINKS.' link đang hoạt động. Hãy ngừng bớt link cũ trước khi tạo link mới.');
        }

        $link = new ReferralLink;
        $link->forceFill([
            'code' => $this->uniqueCode(),
            'branch_id' => $branch->id,
            'user_id' => $actor->id,
            'channel' => $channel,
            'label' => filled($label) ? Str::limit(trim((string) $label), 80, '') : null,
        ])->save();

        $this->audit->log('referral_link.created', $link, ['code' => $link->code, 'channel' => $channel->value], $actor);

        return $link;
    }

    public function archiveLink(User $actor, ReferralLink $link): void
    {
        if ($link->user_id !== $actor->id && ! $this->manages($actor, $link->branch_id)) {
            throw new AuthorizationException('Bạn không thể thay đổi link này.');
        }
        if ($link->archived_at === null) {
            $link->forceFill(['archived_at' => now()])->save();
            $this->audit->log('referral_link.archived', $link, ['code' => $link->code], $actor);
        }
    }

    /** A visitor opened the link: count it and return it (null if unknown or no longer active). */
    public function visit(string $code): ?ReferralLink
    {
        $link = $this->findActive($code);
        if ($link !== null) {
            ReferralLink::query()->whereKey($link->id)->increment('clicks');
        }

        return $link;
    }

    public function findActive(?string $code): ?ReferralLink
    {
        $code = strtoupper(trim((string) $code));
        if ($code === '' || ! preg_match('/^[A-Z0-9]{4,16}$/', $code)) {
            return null;
        }

        return ReferralLink::query()->where('code', $code)->whereNull('archived_at')->with('user')->first();
    }

    /**
     * Credit a booking made through a link or a typed code. Silently ignores
     * anything that does not qualify: a guest must never see a booking fail
     * because of a referral code.
     */
    public function attributeBooking(Reservation $reservation, ?string $code): ?Commission
    {
        $link = $this->findActive($code);
        if ($link === null || $link->branch_id !== $reservation->branch_id || ! $this->isEarner($link->user, $reservation->branch_id)) {
            return null;
        }
        if ($this->isOwnBooking($link->user, $reservation) || ! $this->policies->effective($reservation->branch)['commission_enabled']) {
            return null;
        }

        try {
            return $this->create($reservation, $link->user, CommissionSource::Link, $link->channel, $link, null, null);
        } catch (InvalidAssignment) {
            return null;
        }
    }

    /** The staff member says a guest booked because of them but did not use the link. A manager decides. */
    public function claim(User $actor, Branch $branch, string $reservationCode, ReferralChannel $channel, string $note): Commission
    {
        $this->assertEarner($actor, $branch);
        $policy = $this->policies->effective($branch);
        if (! $policy['commission_enabled']) {
            throw new InvalidAssignment('Chi nhánh đang tạm dừng chương trình hoa hồng giới thiệu.');
        }
        $reservation = Reservation::query()->where('branch_id', $branch->id)
            ->where('code', strtoupper(trim($reservationCode)))->first();
        if ($reservation === null) {
            throw new InvalidAssignment('Không tìm thấy đặt chỗ có mã này tại chi nhánh của bạn.');
        }
        if ($reservation->created_at->lt(now()->subDays($policy['attribution_days']))) {
            throw new InvalidAssignment("Chỉ khai báo được đặt chỗ tạo trong {$policy['attribution_days']} ngày gần đây.");
        }
        if (trim($note) === '') {
            throw new InvalidAssignment('Hãy mô tả ngắn cách bạn giới thiệu khách (kênh, bài đăng, tin nhắn…).');
        }

        return $this->create($reservation, $actor, CommissionSource::Claim, $channel, null, $note, $actor);
    }

    /** A manager credits a booking to a staff member (e.g. the guest booked by phone after chatting with them). */
    public function assign(User $manager, Reservation $reservation, User $employee, ReferralChannel $channel, string $note): Commission
    {
        $this->assertManages($manager, $reservation->branch_id);
        if (! $this->isEarner($employee, $reservation->branch_id)) {
            throw new InvalidAssignment('Người được ghi nhận phải là nhân viên đang làm việc tại chi nhánh của đặt chỗ.');
        }
        if (trim($note) === '') {
            throw new InvalidAssignment('Hãy ghi lý do ghi nhận hoa hồng.');
        }

        return $this->create($reservation, $employee, CommissionSource::Manual, $channel, null, $note, $manager);
    }

    /** Keep a commission in line with its booking. Called after every reservation activity. */
    public function sync(Reservation $reservation): void
    {
        DB::transaction(function () use ($reservation): void {
            /** @var Commission|null $commission */
            $commission = Commission::query()->where('reservation_id', $reservation->id)->lockForUpdate()->first();
            if ($commission === null) {
                return;
            }
            $reservation->refresh();
            $lost = in_array($reservation->status, [ReservationStatus::Cancelled, ReservationStatus::Expired, ReservationStatus::NoShow], true);

            if ($lost && $commission->status->canTransitionTo(CommissionStatus::Rejected) && $commission->status !== CommissionStatus::Approved) {
                $commission->forceFill([
                    'status' => CommissionStatus::Rejected,
                    'decided_at' => now(),
                    'decision_note' => 'Tự động: đặt chỗ '.mb_strtolower($reservation->status->getLabel()).'.',
                ])->save();
                $this->audit->log('commission.auto_rejected', $commission, ['reservation_status' => $reservation->status->value], null);

                return;
            }

            if ($commission->status === CommissionStatus::Pending) {
                $base = Money::of((string) $reservation->total);
                if (! $base->equals($commission->baseMoney())) {
                    $commission->forceFill([
                        'base_amount' => $base->toDecimal(),
                        'amount' => $this->amountFor($base, (string) $commission->rate)->toDecimal(),
                    ])->save();
                }
            }
        });
    }

    /** Pending commissions whose booking was lost (no-shows and holds that expired quietly). */
    public function reconcile(Branch $branch): int
    {
        $ids = Commission::query()->where('commissions.branch_id', $branch->id)
            ->where('commissions.status', CommissionStatus::Pending->value)
            ->join('reservations', 'reservations.id', '=', 'commissions.reservation_id')
            ->whereIn('reservations.status', [ReservationStatus::Cancelled->value, ReservationStatus::Expired->value, ReservationStatus::NoShow->value])
            ->pluck('commissions.reservation_id');
        foreach ($ids as $reservationId) {
            $this->sync(Reservation::query()->findOrFail($reservationId));
        }

        return $ids->count();
    }

    public function approve(User $manager, Commission $commission, ?string $note = null): Commission
    {
        return $this->decide($manager, $commission, CommissionStatus::Approved, $note, function (Commission $locked): void {
            if ($locked->reservation->status !== ReservationStatus::CheckedOut) {
                throw new InvalidAssignment('Chỉ duyệt hoa hồng khi khách đã trả phòng (đặt chỗ đang ở trạng thái "'.$locked->reservation->status->getLabel().'").');
            }
        });
    }

    public function reject(User $manager, Commission $commission, string $reason): Commission
    {
        if (trim($reason) === '') {
            throw new InvalidAssignment('Hãy ghi lý do không duyệt để nhân viên biết.');
        }

        return $this->decide($manager, $commission, CommissionStatus::Rejected, $reason);
    }

    public function markPaid(User $manager, Commission $commission, string $reference): Commission
    {
        if (trim($reference) === '') {
            throw new InvalidAssignment('Hãy ghi mã chứng từ chi (kỳ lương, phiếu chi…).');
        }

        return $this->decide($manager, $commission, CommissionStatus::Paid, null, null, ['payout_reference' => Str::limit(trim($reference), 64, ''), 'paid_at' => now(), 'paid_by' => $manager->id]);
    }

    /**
     * Totals for one staff member at a branch.
     *
     * @return array{pending: Money, approved: Money, paid: Money, rejected: int, bookings: int}
     */
    public function summary(User $employee, Branch $branch): array
    {
        $rows = Commission::query()->where('branch_id', $branch->id)->where('user_id', $employee->id)
            ->get(['status', 'amount']);
        $sum = fn (CommissionStatus $status): Money => $rows->where('status', $status)
            ->reduce(fn (Money $carry, Commission $c): Money => $carry->plus($c->amountMoney()), Money::zero());

        return [
            'pending' => $sum(CommissionStatus::Pending),
            'approved' => $sum(CommissionStatus::Approved),
            'paid' => $sum(CommissionStatus::Paid),
            'rejected' => $rows->where('status', CommissionStatus::Rejected)->count(),
            'bookings' => $rows->whereIn('status', CommissionStatus::countingCases())->count(),
        ];
    }

    public function amountFor(Money $base, string $rate): Money
    {
        [$whole, $fraction] = array_pad(explode('.', $rate, 2), 2, '0');
        $basisPoints = ((int) $whole) * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');
        // Whole đồng, rounded half up: minor units are 1/100.
        $minor = intdiv($base->minor * $basisPoints + 500_000, 1_000_000) * 100;

        return Money::ofMinor($minor, $base->currency);
    }

    public function manages(User $user, int $branchId): bool
    {
        return $user->hasPermission(Permission::StaffPerformanceManage) && $user->canAccessBranch($branchId);
    }

    private function create(Reservation $reservation, User $earner, CommissionSource $source, ReferralChannel $channel, ?ReferralLink $link, ?string $note, ?User $actor): Commission
    {
        if ($this->isOwnBooking($earner, $reservation)) {
            throw new InvalidAssignment('Không ghi nhận hoa hồng cho đặt chỗ của chính nhân viên.');
        }
        if (in_array($reservation->status, [ReservationStatus::Cancelled, ReservationStatus::Expired, ReservationStatus::NoShow], true)) {
            throw new InvalidAssignment('Đặt chỗ này đã '.mb_strtolower($reservation->status->getLabel()).', không thể ghi nhận hoa hồng.');
        }

        $rate = $this->policies->effective($reservation->branch)['commission_rate'];
        $base = Money::of((string) $reservation->total);

        try {
            $commission = DB::transaction(function () use ($reservation, $earner, $source, $channel, $link, $note, $actor, $rate, $base): Commission {
                if (Commission::query()->where('reservation_id', $reservation->id)->lockForUpdate()->exists()) {
                    throw new InvalidAssignment('Đặt chỗ này đã được ghi nhận hoa hồng cho một nhân viên.');
                }
                $commission = new Commission;
                $commission->forceFill([
                    'branch_id' => $reservation->branch_id,
                    'user_id' => $earner->id,
                    'reservation_id' => $reservation->id,
                    'referral_link_id' => $link?->id,
                    'source' => $source,
                    'channel' => $channel,
                    'status' => CommissionStatus::Pending,
                    'base_amount' => $base->toDecimal(),
                    'rate' => $rate,
                    'amount' => $this->amountFor($base, $rate)->toDecimal(),
                    'note' => $note !== null ? Str::limit(trim($note), 1000, '') : null,
                    'created_by' => $actor?->id,
                ])->save();

                return $commission;
            });
        } catch (UniqueConstraintViolationException) {
            throw new InvalidAssignment('Đặt chỗ này đã được ghi nhận hoa hồng cho một nhân viên.');
        }

        $this->audit->log('commission.created', $commission, [
            'reservation' => $reservation->code, 'staff_id' => $earner->id, 'source' => $source->value,
            'channel' => $channel->value, 'base' => $commission->base_amount, 'rate' => $rate,
        ], $actor);

        return $commission;
    }

    /** @param  array<string, mixed>  $extra */
    private function decide(User $manager, Commission $commission, CommissionStatus $target, ?string $note, ?\Closure $guard = null, array $extra = []): Commission
    {
        $this->assertManages($manager, $commission->branch_id);
        if ($commission->user_id === $manager->id) {
            throw new AuthorizationException('Bạn không thể tự duyệt hoặc chi hoa hồng của chính mình.');
        }

        return DB::transaction(function () use ($manager, $commission, $target, $note, $guard, $extra): Commission {
            /** @var Commission $locked */
            $locked = Commission::query()->whereKey($commission->id)->lockForUpdate()->with('reservation')->firstOrFail();
            if (! $locked->status->canTransitionTo($target)) {
                throw InvalidStateTransition::between('commission', $locked->status, $target);
            }
            $guard?->__invoke($locked);
            $from = $locked->status;
            $locked->forceFill($extra + ($target === CommissionStatus::Paid ? [] : [
                'decided_by' => $manager->id,
                'decided_at' => now(),
                'decision_note' => $note !== null && trim($note) !== '' ? Str::limit(trim($note), 500, '') : null,
            ]) + ['status' => $target])->save();

            $this->audit->log('commission.'.$target->value, $locked, [
                'from' => $from->value, 'amount' => $locked->amount, 'note' => $note, 'payout_reference' => $locked->payout_reference,
            ], $manager);

            return $locked;
        });
    }

    private function isOwnBooking(User $earner, Reservation $reservation): bool
    {
        return $reservation->user_id === $earner->id
            || ($earner->email !== null && strcasecmp((string) $reservation->guest_email, (string) $earner->email) === 0);
    }

    private function assertEarner(User $actor, Branch $branch): void
    {
        if (! $this->isEarner($actor, $branch)) {
            throw new AuthorizationException('Chỉ nhân viên của chi nhánh mới tham gia chương trình giới thiệu.');
        }
    }

    private function assertManages(User $manager, int $branchId): void
    {
        if (! $this->manages($manager, $branchId)) {
            throw new AuthorizationException('Bạn không quản lý hoa hồng của chi nhánh này.');
        }
    }

    private function uniqueCode(): string
    {
        do {
            $code = strtoupper(Str::random(8));
            $code = preg_replace('/[^A-Z0-9]/', '', strtr($code, ['O' => 'X', '0' => '7', 'I' => 'K', '1' => '9']));
        } while (strlen($code) < 8 || ReferralLink::query()->where('code', $code)->exists());

        return $code;
    }
}
