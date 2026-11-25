<?php

declare(strict_types=1);

namespace App\Services\Workforce;

use App\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class TimesheetService
{
    public function __construct(private readonly WorkforceService $workforce) {}

    public function highlights(User $actor, Branch $branch, CarbonImmutable $now): Collection
    {
        $this->workforce->authorize($actor, $branch, false);
        $eligible = DB::table('workforce_shifts as s')
            ->join('workforce_templates as t', 't.id', '=', 's.template_id')
            ->leftJoin('workforce_attendance as a', 'a.shift_id', '=', 's.id')
            ->where('s.branch_id', $branch->id)
            ->where('s.user_id', $actor->id)
            ->whereNotNull('s.published_at')
            ->whereNull('a.clock_out_at')
            ->whereNotExists(fn ($query) => $query->from('workforce_requests as r')
                ->whereColumn('r.shift_id', 's.id')->where('r.approved', true)->whereIn('r.kind', ['leave', 'correction']));
        $columns = ['s.id', 's.starts_at', 's.ends_at', 't.name as template'];
        $current = (clone $eligible)->where(fn ($query) => $query
            ->where(fn ($scheduled) => $scheduled->where('s.starts_at', '<=', $now->utc())->where('s.ends_at', '>', $now->utc()))
            ->orWhere(fn ($punched) => $punched->whereNotNull('a.clock_in_at')->where('s.ends_at', '>=', $now->utc()->subHours(4))))
            ->orderByRaw('CASE WHEN a.clock_in_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('s.starts_at')->orderBy('s.id')->first($columns);
        $next = $eligible->where('s.starts_at', '>', $now->utc())->whereNull('a.clock_in_at')
            ->orderBy('s.starts_at')->orderBy('s.id')->first($columns);

        return collect(['current' => $current, 'next' => $next])->filter()->map(function (object $shift) use ($branch, $now): object {
            $shift->start = $this->localTime($shift->starts_at, $branch->timezone);
            $shift->end = $this->localTime($shift->ends_at, $branch->timezone);
            $shift->minutesUntil = (int) ceil($now->diffInMinutes($shift->start));

            return $shift;
        });
    }

    public function forPeriod(User $actor, Branch $branch, CarbonImmutable $from, CarbonImmutable $until, bool $manage): Collection
    {
        $this->workforce->authorize($actor, $branch, $manage);
        $shifts = DB::table('workforce_shifts as s')
            ->join('workforce_templates as t', 't.id', '=', 's.template_id')
            ->join('users as u', 'u.id', '=', 's.user_id')
            ->leftJoin('workforce_attendance as a', 'a.shift_id', '=', 's.id')
            ->where('s.branch_id', $branch->id)
            ->when(! $manage, fn ($query) => $query->where('s.user_id', $actor->id)->whereNotNull('s.published_at'))
            ->where('s.starts_at', '>=', $from->utc())->where('s.starts_at', '<', $until->utc())
            ->orderBy('s.starts_at')
            ->get(['s.*', 't.name as template', 't.break_minutes', 't.paid_break', 't.grace_minutes', 't.early_minutes',
                'u.name as employee', 'a.clock_in_at', 'a.clock_out_at']);
        $requests = DB::table('workforce_requests')->whereIn('shift_id', $shifts->pluck('id'))->latest('id')->get()->groupBy('shift_id');
        foreach ($shifts as $shift) {
            $shift->mine = ! $manage;
            $shift->requests = $requests->get($shift->id, collect());
            $approved = $shift->requests->first(fn ($item) => $item->approved && in_array($item->kind, ['leave', 'correction'], true));
            $overtimeApproval = $shift->requests->first(fn ($item) => $item->approved && $item->kind === 'overtime');
            $shift->leave = $approved?->kind === 'leave';
            $shift->adjusted = $approved?->kind === 'correction';
            $shift->start = CarbonImmutable::parse($shift->starts_at, 'UTC')->setTimezone($branch->timezone);
            $shift->end = CarbonImmutable::parse($shift->ends_at, 'UTC')->setTimezone($branch->timezone);
            $shift->in = $this->localTime($approved?->proposed_in ?? $shift->clock_in_at, $branch->timezone);
            $shift->out = $this->localTime($approved?->proposed_out ?? $shift->clock_out_at, $branch->timezone);
            $shift->late = $shift->in?->gt($shift->start->addMinutes($shift->grace_minutes))
                ? (int) $shift->start->diffInMinutes($shift->in) : 0;
            $shift->worked = $shift->out ? max(0, (int) $shift->in->diffInMinutes($shift->out) - ($shift->paid_break ? 0 : $shift->break_minutes)) : 0;
            $shift->overtime = $shift->out?->gt($shift->end) ? (int) $shift->end->diffInMinutes($shift->out) : 0;
            $shift->approvedOvertime = min($shift->overtime, $overtimeApproval?->overtime_minutes ?? 0);
            $shift->earlyLeave = $shift->out?->lt($shift->end) ? (int) $shift->out->diffInMinutes($shift->end) : 0;
            $shift->canIn = ! $approved && ! $shift->in && now()->gte($shift->start->subMinutes($shift->early_minutes)) && now()->lt($shift->end);
            $shift->canOut = ! $approved && $shift->in && ! $shift->out && now()->lte($shift->end->addHours(4));
            [$shift->status, $shift->tone] = match (true) {
                ! $shift->published_at => ['Nháp', 'neutral'],
                $shift->leave => ['Nghỉ đã duyệt', 'neutral'],
                $shift->adjusted => ['Điều chỉnh đã duyệt', 'neutral'],
                $shift->out !== null => ['Đã trả ca', 'neutral'],
                now()->gt($shift->end->addHours(4)) => ['Cần xác minh', 'warn'],
                $shift->in !== null => ['Đang làm', 'success'],
                default => ['Chưa nhận ca', 'neutral'],
            };
        }

        return $shifts;
    }

    private function localTime(?string $value, string $timezone): ?CarbonImmutable
    {
        return $value === null ? null : CarbonImmutable::parse($value, 'UTC')->setTimezone($timezone);
    }
}
