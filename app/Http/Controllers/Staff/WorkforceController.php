<?php

declare(strict_types=1);

namespace App\Http\Controllers\Staff;

use App\Enums\User\Permission;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Services\Workforce\ShiftSwapService;
use App\Services\Workforce\TimesheetService;
use App\Services\Workforce\WorkforceService;
use App\Support\StaffBranch;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class WorkforceController
{
    public function __construct(private readonly WorkforceService $workforce, private readonly ShiftSwapService $swaps) {}

    public function index(Request $request): View|StreamedResponse
    {
        $actor = $request->user();
        $branch = StaffBranch::current($actor);
        $manage = $actor->hasPermission(Permission::StaffManage);
        $this->workforce->authorize($actor, $branch, $manage);
        $filters = $request->validate(['month' => 'nullable|date_format:Y-m', 'day' => 'nullable|date_format:Y-m-d', 'open' => 'nullable|integer', 'export' => 'nullable|in:csv']);
        $day = $filters['day'] ?? null;
        $now = CarbonImmutable::now($branch->timezone);
        $month = $day ? substr($day, 0, 7) : ($filters['month'] ?? $now->format('Y-m'));
        $from = CarbonImmutable::parse($day ?? $month.'-01', $branch->timezone)->startOfDay();
        $until = $day ? $from->addDay() : $from->addMonth();
        $timesheets = app(TimesheetService::class);
        $shifts = $timesheets->forPeriod($actor, $branch, $from, $until, $manage);

        if (isset($filters['export'])) {
            return response()->streamDownload(function () use ($shifts): void {
                $output = fopen('php://output', 'wb');
                fwrite($output, "\xEF\xBB\xBF");
                fputcsv($output, ['Nhân viên', 'Mẫu ca', 'Bắt đầu', 'Kết thúc', 'Nhận ca', 'Trả ca', 'Trạng thái', 'Phút công', 'Phút muộn', 'Phút về sớm', 'Phút tăng ca đã duyệt'], escape: '');
                foreach ($shifts as $shift) {
                    fputcsv($output, [
                        $this->csvText($shift->employee), $this->csvText($shift->template),
                        $shift->start->format('d/m/Y H:i'), $shift->end->format('d/m/Y H:i'),
                        $shift->in?->format('d/m/Y H:i'), $shift->out?->format('d/m/Y H:i'),
                        $shift->leave ? 'Nghỉ đã duyệt' : ($shift->adjusted ? 'Điều chỉnh đã duyệt' : ($shift->out ? 'Đã trả ca' : 'Chưa đủ giờ')),
                        $shift->worked, $shift->late, $shift->earlyLeave, $shift->approvedOvertime,
                    ], escape: '');
                }
                fclose($output);
            }, 'bang-cong-'.($day ?? $month).'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
        }

        $first = $from->startOfMonth();
        $calendarStart = $first->startOfWeek(CarbonImmutable::MONDAY);
        $calendarLength = (int) $calendarStart->diffInDays($first->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY)->startOfDay()) + 1;
        // A failed punch from the shift card at the top stays there instead of reopening the shift sheet.
        $reopen = $request->old('from') === 'focus' ? null : $request->old('shift_id');
        $selectedShift = $manage ? null : $shifts->firstWhere('id', (int) ($filters['open'] ?? $reopen));
        $highlights = $manage ? collect() : $timesheets->highlights($actor, $branch, $now);
        // The shift the employee acts on now (current, else next), with its timesheet figures, whatever month is shown.
        $focus = $highlights->first();
        $focusShift = $focus === null ? null : $timesheets->forPeriod($actor, $branch, $focus->start, $focus->start->addMinute(), false)
            ->firstWhere('id', $focus->id);
        $calendarShifts = $shifts;
        if (! $manage) {
            $colleagues = DB::table('workforce_shifts as s')
                ->join('workforce_templates as t', 't.id', '=', 's.template_id')
                ->join('users as u', 'u.id', '=', 's.user_id')
                ->where('s.branch_id', $branch->id)->where('s.user_id', '!=', $actor->id)
                ->whereNotNull('s.published_at')->where('s.starts_at', '>=', $from->utc())->where('s.starts_at', '<', $until->utc())
                ->get(['s.starts_at', 's.ends_at', 't.name as template', 'u.name as employee'])
                ->map(function (object $shift) use ($branch): object {
                    $shift->mine = false;
                    $shift->start = $this->localTime($shift->starts_at, $branch->timezone);
                    $shift->end = $this->localTime($shift->ends_at, $branch->timezone);

                    return $shift;
                });
            $calendarShifts = $shifts->concat($colleagues)->sortBy('starts_at');
        }

        $policy = DB::table('workforce_policies')->where('branch_id', $branch->id)->first();

        return view('staff.workforce', [
            'branch' => $branch, 'manage' => $manage, 'month' => $month, 'day' => $day,
            'dayLabel' => $day ? vn_date($from) : null, 'shifts' => $shifts,
            'calendarDays' => array_map(fn (int $offset) => $calendarStart->addDays($offset), range(0, $calendarLength - 1)),
            'calendarShifts' => $calendarShifts->groupBy(fn ($shift) => $shift->start->toDateString()),
            'openDate' => $selectedShift?->start->toDateString(),
            'previousMonth' => $first->subMonth()->format('Y-m'), 'nextMonth' => $first->addMonth()->format('Y-m'),
            'today' => $now->toDateString(),
            'shiftHighlights' => $highlights, 'focusShift' => $focusShift, 'focusKind' => $highlights->keys()->first(),
            'pendingRequests' => $manage ? $shifts->flatMap(fn ($shift) => $shift->requests->whereNull('reviewer_id')
                ->map(fn ($item) => (object) ['request' => $item, 'shift' => $shift]))->values() : collect(),
            'policy' => $policy, 'gpsRequired' => (bool) ($policy->gps_required ?? true),
            'punchHistory' => $manage ? AuditLog::query()->with('user:id,name')->where('branch_id', $branch->id)
                ->whereIn('action', ['workforce.clock_in', 'workforce.clock_out'])
                ->where('created_at', '>=', $from->utc())->where('created_at', '<', $until->utc())
                ->latest('id')->limit(50)->get() : collect(),
            'verificationFailures' => $manage ? AuditLog::query()->where('branch_id', $branch->id)
                ->where('action', 'workforce.verification_failed')->latest('id')->limit(15)->get() : collect(),
            'swaps' => DB::table('workforce_swaps as x')
                ->join('workforce_shifts as offered', 'offered.id', '=', 'x.offered_shift_id')
                ->join('workforce_shifts as requested', 'requested.id', '=', 'x.requested_shift_id')
                ->join('users as sender', 'sender.id', '=', 'x.requester_id')
                ->join('users as receiver', 'receiver.id', '=', 'x.recipient_id')
                ->where('x.branch_id', $branch->id)
                ->when(! $manage, fn ($query) => $query->where(fn ($party) => $party->where('x.requester_id', $actor->id)->orWhere('x.recipient_id', $actor->id)))
                ->orderByRaw('CASE WHEN x.reviewer_id IS NULL AND (x.accepted IS NULL OR x.accepted = true) THEN 0 ELSE 1 END')
                ->latest('x.id')->limit(50)->get(['x.*', 'sender.name as from_name', 'receiver.name as to_name', 'offered.starts_at as from_start', 'requested.starts_at as to_start']),
        ]);
    }

    public function change(Request $request, string $action): RedirectResponse
    {
        $actor = $request->user();
        $branch = StaffBranch::current($actor);
        $manage = ! in_array($action, ['punch', 'request', 'swap', 'swap-reply'], true);
        $this->workforce->authorize($actor, $branch, $manage);
        $month = $request->validate(['month' => 'nullable|date_format:Y-m'])['month'] ?? null;

        $data = $request->validate(match ($action) {
            'punch' => [
                'shift_id' => 'required|integer', 'purpose' => 'required|in:in,out',
                'latitude' => 'nullable|numeric|between:-90,90', 'longitude' => 'nullable|numeric|between:-180,180',
                'accuracy' => 'nullable|numeric|gt:0',
            ],
            'request' => [
                'shift_id' => 'required|integer', 'kind' => 'required|in:correction,leave,overtime', 'reason' => 'required|string|max:1000',
                'overtime_minutes' => 'required_if:kind,overtime|nullable|integer|min:1|max:240',
                'proposed_in' => 'required_if:kind,correction|nullable|date_format:Y-m-d\TH:i',
                'proposed_out' => 'required_if:kind,correction|nullable|date_format:Y-m-d\TH:i',
            ],
            'review' => ['request_id' => 'required|integer', 'approved' => 'required|boolean'],
            'swap' => ['shift_id' => 'required|integer', 'swap_code' => 'required|alpha_num:ascii|size:20', 'reason' => 'required|string|max:1000'],
            'swap-review', 'swap-reply' => ['swap_id' => 'required|integer', 'approved' => 'required|boolean'],
        });

        match ($action) {
            'punch' => $this->punch($request, $branch, $data),
            'request' => $this->workforce->request($actor, $branch, (int) $data['shift_id'], Arr::except($data, 'shift_id')),
            'review' => $this->workforce->review($actor, $branch, (int) $data['request_id'], (bool) $data['approved']),
            'swap' => $this->swaps->submit($actor, $branch, (int) $data['shift_id'], $data['swap_code'], $data['reason']),
            'swap-review', 'swap-reply' => $this->swaps->decide($actor, $branch, (int) $data['swap_id'], (bool) $data['approved'], $manage),
        };

        $local = CarbonImmutable::now($branch->timezone)->format('H:i');
        $message = match ($action) {
            'punch' => ($data['purpose'] === 'in' ? 'Đã nhận ca lúc ' : 'Đã trả ca lúc ').$local.'.',
            'request' => 'Đã gửi yêu cầu. Quản lý sẽ xem và phản hồi.',
            'review' => (bool) $data['approved'] ? 'Đã duyệt yêu cầu.' : 'Đã từ chối yêu cầu.',
            'swap' => 'Đã gửi đề nghị đổi ca. Chờ đồng nghiệp đồng ý rồi quản lý duyệt.',
            'swap-reply' => (bool) $data['approved'] ? 'Đã đồng ý đổi ca. Chờ quản lý duyệt.' : 'Đã từ chối đề nghị đổi ca.',
            'swap-review' => (bool) $data['approved'] ? 'Đã duyệt đổi ca.' : 'Đã từ chối đổi ca.',
        };
        // After a punch the employee lands back on the shift card; other actions reopen the shift they concern.
        $open = $action === 'punch' ? null : ($data['shift_id'] ?? null);

        return redirect()->route('staff.attendance', ['branch' => $branch->id, 'month' => $month, 'open' => $open])
            ->with('workforce_status', $message);
    }

    private function punch(Request $request, Branch $branch, array $data): void
    {
        $browserId = $request->cookie('campe_workforce_browser');
        $existing = is_string($browserId) && Str::isUuid($browserId);
        $browserId = $existing ? $browserId : (string) Str::uuid();
        $this->workforce->punch(
            $request->user(), $branch, (int) $data['shift_id'], $data['purpose'], $data, $browserId, $request->userAgent(), $request->ip(),
        );
        if (! $existing) {
            Cookie::queue('campe_workforce_browser', $browserId, 525600, secure: $request->isSecure(), httpOnly: true, sameSite: 'lax');
        }
    }

    private function localTime(?string $value, string $timezone): ?CarbonImmutable
    {
        return $value === null ? null : CarbonImmutable::parse($value, 'UTC')->setTimezone($timezone);
    }

    private function csvText(string $value): string
    {
        return preg_match('/^[\s\p{C}]*[=+@\-]|^[\t\r\n]/u', $value) ? "'".$value : $value;
    }
}
