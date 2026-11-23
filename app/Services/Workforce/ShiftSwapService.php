<?php

declare(strict_types=1);

namespace App\Services\Workforce;

use App\Models\Branch;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ShiftSwapService
{
    public function __construct(private readonly WorkforceService $workforce, private readonly AuditLogger $audit) {}

    public function submit(User $actor, Branch $branch, int $offeredId, string $code, string $reason): void
    {
        $this->workforce->authorize($actor, $branch);
        DB::transaction(function () use ($actor, $branch, $offeredId, $code, $reason): void {
            $offered = DB::table('workforce_shifts')->where('branch_id', $branch->id)->where('user_id', $actor->id)
                ->where('id', $offeredId)->firstOrFail();
            $requested = DB::table('workforce_shifts')->where('branch_id', $branch->id)->where('swap_code', $code)
                ->where('user_id', '!=', $actor->id)->first();
            if ($requested === null || ! hash_equals($requested->swap_code, $code)) {
                throw ValidationException::withMessages(['swap_code' => 'Mã ca đổi không hợp lệ.']);
            }
            $pair = $this->lockPair($branch, $offered->id, $requested->id, $actor->id, $requested->user_id);
            $this->verifyAvailability($pair, $actor->id, $requested->user_id);
            $pending = DB::table('workforce_swaps')->where('branch_id', $branch->id)->whereNull('reviewer_id')
                ->where(fn ($query) => $query->whereNull('accepted')->orWhere('accepted', true))
                ->where(fn ($query) => $query->whereIn('offered_shift_id', $pair->keys())->orWhereIn('requested_shift_id', $pair->keys()))
                ->lockForUpdate()->first();
            $this->require($pending === null, 'Đã có đề nghị đổi cho một trong hai ca.');
            $id = DB::table('workforce_swaps')->insertGetId([
                'branch_id' => $branch->id, 'offered_shift_id' => $offered->id, 'requested_shift_id' => $requested->id,
                'requester_id' => $actor->id, 'recipient_id' => $requested->user_id, 'reason' => $reason, 'created_at' => now(),
            ]);
            $this->log('requested', $id, $actor, $branch);
        }, attempts: 3);
    }

    public function decide(User $actor, Branch $branch, int $id, bool $approved, bool $manage): void
    {
        $this->workforce->authorize($actor, $branch, $manage);
        DB::transaction(function () use ($actor, $branch, $id, $approved, $manage): void {
            $swap = DB::table('workforce_swaps')->where('branch_id', $branch->id)->where('id', $id)
                ->when(! $manage, fn ($query) => $query->where('recipient_id', $actor->id))->lockForUpdate()->firstOrFail();
            $this->require($swap->reviewer_id === null, 'Đề nghị đã được xử lý.');
            if (! $manage) {
                $this->require($swap->accepted === null, 'Bạn đã phản hồi đề nghị này.');
                DB::table('workforce_swaps')->where('id', $id)->update(['accepted' => $approved, 'updated_at' => now()]);
                $this->log($approved ? 'accepted' : 'declined', $id, $actor, $branch);

                return;
            }
            if ($approved) {
                $this->require((bool) $swap->accepted, 'Cần sự đồng ý của người được đề nghị.');
                $pair = $this->lockPair($branch, $swap->offered_shift_id, $swap->requested_shift_id, $swap->requester_id, $swap->recipient_id);
                $this->verifyAvailability($pair, $swap->requester_id, $swap->recipient_id);
                foreach ([$swap->offered_shift_id => $swap->recipient_id, $swap->requested_shift_id => $swap->requester_id] as $shiftId => $employeeId) {
                    DB::table('workforce_shifts')->where('id', $shiftId)->update([
                        'user_id' => $employeeId, 'swap_code' => Str::random(20), 'updated_at' => now(),
                    ]);
                }
            }
            DB::table('workforce_swaps')->where('id', $id)->update([
                'reviewer_id' => $actor->id, 'approved' => $approved, 'updated_at' => now(),
            ]);
            $this->log($approved ? 'approved' : 'rejected', $id, $actor, $branch);
        }, attempts: 3);
    }

    private function lockPair(Branch $branch, int $offered, int $requested, int $requester, int $recipient): Collection
    {
        $people = User::query()->whereKey([$requester, $recipient])->orderBy('id')->lockForUpdate()->get();
        foreach ($people as $person) {
            $this->workforce->authorize($person, $branch);
        }
        $pair = DB::table('workforce_shifts')->where('branch_id', $branch->id)->whereIn('id', [$offered, $requested])
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $this->require($pair->count() === 2 && (int) $pair[$offered]->user_id === $requester
            && (int) $pair[$requested]->user_id === $recipient, 'Phân công ca đã thay đổi.');
        foreach ($pair as $shift) {
            $this->require($shift->published_at !== null && CarbonImmutable::parse($shift->starts_at, 'UTC')->isFuture()
                && DB::table('workforce_attendance')->where('shift_id', $shift->id)->lockForUpdate()->first() === null
                && DB::table('workforce_requests')->where('shift_id', $shift->id)->lockForUpdate()->first() === null,
                'Chỉ đổi ca tương lai đã công bố, chưa chấm công hoặc phát sinh yêu cầu.');
        }

        return $pair;
    }

    private function verifyAvailability(Collection $pair, int $requester, int $recipient): void
    {
        foreach ($pair as $shift) {
            $newEmployee = (int) $shift->user_id === $requester ? $recipient : $requester;
            $conflict = DB::table('workforce_shifts')->where('user_id', $newEmployee)->whereNotIn('id', $pair->keys())
                ->where('starts_at', '<', $shift->ends_at)->where('ends_at', '>', $shift->starts_at)->lockForUpdate()->first();
            $this->require($conflict === null, 'Lịch mới trùng với ca khác của nhân viên.');
        }
    }

    private function log(string $action, int $id, User $actor, Branch $branch): void
    {
        $this->audit->log('workforce.swap_'.$action, properties: ['swap_id' => $id], actor: $actor, branchId: $branch->id);
    }

    private function require(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['swap' => $message]);
        }
    }
}
