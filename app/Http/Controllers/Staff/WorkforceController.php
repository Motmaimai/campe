<?php

declare(strict_types=1);

namespace App\Http\Controllers\Staff;

use App\Enums\User\Permission;
use App\Enums\User\UserRole;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Workforce\ShiftSwapService;
use App\Services\Workforce\WorkforceService;
use App\Support\StaffBranch;
use App\Support\VietQr;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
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
        $filters = $request->validate(['month' => 'nullable|date_format:Y-m', 'day' => 'nullable|date_format:Y-m-d', 'export' => 'nullable|in:csv']);
        $day = $filters['day'] ?? null;
        $month = $day ? substr($day, 0, 7) : ($filters['month'] ?? CarbonImmutable::now($branch->timezone)->format('Y-m'));
        $from = CarbonImmutable::parse($day ?? $month.'-01', $branch->timezone)->startOfDay();
        $until = $day ? $from->addDay() : $from->addMonth();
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
        }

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

        return view('staff.workforce', [
            'branch' => $branch, 'manage' => $manage, 'month' => $month, 'day' => $day,
            'dayLabel' => $day ? vn_date($from) : null, 'shifts' => $shifts,
            'templates' => $manage ? DB::table('workforce_templates')->where(fn ($query) => $query->whereNull('branch_id')->orWhere('branch_id', $branch->id))->orderBy('name')->get() : collect(),
            'employees' => $manage ? User::query()->whereHas('branches', fn ($query) => $query->whereKey($branch->id))
                ->where('role', UserRole::BranchStaff->value)->where('is_active', true)->orderBy('name')->get() : collect(),
            'policy' => $manage ? DB::table('workforce_policies')->where('branch_id', $branch->id)->first() : null,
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

    public function change(Request $request, string $action): RedirectResponse|JsonResponse
    {
        $actor = $request->user();
        $branch = StaffBranch::current($actor);
        $manage = ! in_array($action, ['punch', 'request', 'swap', 'swap-reply'], true);
        $this->workforce->authorize($actor, $branch, $manage);
        $month = $request->validate(['month' => 'nullable|date_format:Y-m'])['month'] ?? null;

        $data = $request->validate(match ($action) {
            'template' => [
                'name' => 'required|string|max:100', 'starts_at' => 'required|date_format:H:i', 'ends_at' => 'required|date_format:H:i|different:starts_at',
                'break_minutes' => 'required|integer|min:0|max:720', 'paid_break' => 'required|boolean',
                'early_minutes' => 'required|integer|min:0|max:120', 'grace_minutes' => 'required|integer|min:0|max:60', 'global' => 'sometimes|boolean',
            ],
            'assign' => ['user_id' => 'required|integer', 'template_id' => 'required|integer', 'date' => 'required|date_format:Y-m-d'],
            'publish' => ['shift_id' => 'required|integer'],
            'settings' => ['radius' => 'required|integer|min:20|max:500', 'accuracy' => 'required|integer|min:5|max:100'],
            'qr' => ['purpose' => 'required|in:in,out'],
            'punch' => [
                'shift_id' => 'required|integer', 'purpose' => 'required|in:in,out', 'token' => 'required|alpha_num:ascii|size:64',
                'latitude' => 'required|numeric|between:-90,90', 'longitude' => 'required|numeric|between:-180,180',
                'accuracy' => 'required|numeric|gt:0',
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

        if ($action === 'qr') {
            $token = $this->workforce->qr($actor, $branch, $data['purpose']);

            return response()->json([
                'image' => 'data:image/svg+xml;base64,'.base64_encode(VietQr::svg(
                    route('staff.attendance', ['branch' => $branch->id]).'#workforce-qr='.$token,
                )),
                'token' => $token,
            ])->header('Cache-Control', 'private, no-store');
        }

        match ($action) {
            'template' => $this->workforce->template($actor, $branch, $data),
            'assign' => $this->workforce->assign($actor, $branch, $data),
            'publish' => $this->workforce->publish($actor, $branch, (int) $data['shift_id']),
            'settings' => $this->workforce->settings($actor, $branch, $data),
            'punch' => $this->workforce->punch($actor, $branch, (int) $data['shift_id'], $data['purpose'], $data),
            'request' => $this->workforce->request($actor, $branch, (int) $data['shift_id'], Arr::except($data, 'shift_id')),
            'review' => $this->workforce->review($actor, $branch, (int) $data['request_id'], (bool) $data['approved']),
            'swap' => $this->swaps->submit($actor, $branch, (int) $data['shift_id'], $data['swap_code'], $data['reason']),
            'swap-review', 'swap-reply' => $this->swaps->decide($actor, $branch, (int) $data['swap_id'], (bool) $data['approved'], $manage),
        };

        return redirect()->route('staff.attendance', ['branch' => $branch->id, 'month' => $month])
            ->with('workforce_status', 'Đã lưu thao tác.');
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
