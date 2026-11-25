<?php

declare(strict_types=1);

namespace App\Services\Workforce;

use App\Enums\User\Permission;
use App\Enums\User\UserRole;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class WorkforceService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function authorize(User $actor, Branch $branch, bool $manage = false): void
    {
        abort_unless($actor->is_active && $actor->canAccessBranch($branch) && (
            $manage ? $actor->hasPermission(Permission::StaffManage) : $actor->role === UserRole::BranchStaff
        ), 403);
    }

    public function template(User $actor, Branch $branch, array $data): void
    {
        $this->authorize($actor, $branch, true);
        abort_if(($data['global'] ?? false) && ! $actor->isSuperAdmin(), 403);
        $branchId = ($data['global'] ?? false) ? null : $branch->id;
        unset($data['global']);

        DB::transaction(function () use ($data, $actor, $branch, $branchId): void {
            $id = DB::table('workforce_templates')->insertGetId($data + ['branch_id' => $branchId, 'created_at' => now()]);
            $this->audit->log('workforce.template_created', properties: ['template_id' => $id], actor: $actor, branchId: $branch->id);
        });
    }

    public function changeTemplate(User $actor, Branch $branch, int $id, ?array $data): void
    {
        $this->authorize($actor, $branch, true);
        $data = $data === null ? null : Arr::only($data, [
            'name', 'starts_at', 'ends_at', 'break_minutes', 'paid_break', 'early_minutes', 'grace_minutes',
        ]);

        DB::transaction(function () use ($actor, $branch, $id, $data): void {
            $query = DB::table('workforce_templates')->where('id', $id)->whereNull('archived_at')
                ->where(fn ($query) => $query->where('branch_id', $branch->id)->orWhereNull('branch_id'));
            $template = (clone $query)->lockForUpdate()->first();
            abort_if($template === null, 404);
            abort_if($template->branch_id === null && ! $actor->isSuperAdmin(), 403);

            $used = DB::table('workforce_shifts')->where('template_id', $id)->lockForUpdate()->first() !== null;
            $replacement = null;
            if ($data !== null && ! $used) {
                $query->update($data + ['updated_at' => now()]);
            } elseif ($used) {
                $query->update(['archived_at' => now(), 'updated_at' => now()]);
                if ($data !== null) {
                    $replacement = DB::table('workforce_templates')->insertGetId($data + [
                        'branch_id' => $template->branch_id, 'created_at' => now(),
                    ]);
                }
            } else {
                $query->delete();
            }

            $this->audit->log($data === null ? 'workforce.template_deleted' : 'workforce.template_updated',
                properties: ['template_id' => $id, 'replacement_id' => $replacement], actor: $actor, branchId: $branch->id);
        }, attempts: 3);
    }

    public function assign(User $actor, Branch $branch, array $data): void
    {
        $this->authorize($actor, $branch, true);
        $dates = Validator::make($data, [
            'date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:date'],
        ], [
            'end_date.after_or_equal' => 'Ngày kết thúc phải từ ngày bắt đầu trở đi.',
        ])->validate();
        $first = CarbonImmutable::parse($dates['date'], $branch->timezone);
        $last = CarbonImmutable::parse($dates['end_date'], $branch->timezone);

        DB::transaction(function () use ($actor, $branch, $data, $first, $last): void {
            $employee = User::query()->lockForUpdate()->findOrFail($data['user_id']);
            $this->authorize($employee, $branch);
            $template = DB::table('workforce_templates')->where('id', $data['template_id'])->whereNull('archived_at')
                ->where(fn ($query) => $query->whereNull('branch_id')->orWhere('branch_id', $branch->id))->lockForUpdate()->first();
            $this->require($template !== null, 'template_id', 'Mẫu ca không còn khả dụng. Hãy chọn lại mẫu.');
            for ($date = $first; $date->lte($last); $date = $date->addDay()) {
                $start = CarbonImmutable::parse($date->toDateString().' '.$template->starts_at, $branch->timezone);
                $end = CarbonImmutable::parse($date->toDateString().' '.$template->ends_at, $branch->timezone);
                $this->require($start->ne($end), 'date', 'Giờ bắt đầu và kết thúc phải khác nhau.');
                if ($end->lt($start)) {
                    $end = $end->addDay();
                }
                $start = $start->utc();
                $end = $end->utc();
                $this->require($start->diffInMinutes($end) > $template->break_minutes, 'date', 'Thời gian nghỉ phải ngắn hơn ca.');
                $conflict = DB::table('workforce_shifts')->where('user_id', $employee->id)
                    ->where('starts_at', '<', $end)->where('ends_at', '>', $start)->lockForUpdate()->first();
                $this->require($conflict === null, 'date', 'Nhân viên đã có ca trùng thời gian vào ngày '.$date->format('d/m/Y').'.');
                $id = DB::table('workforce_shifts')->insertGetId([
                    'branch_id' => $branch->id, 'user_id' => $employee->id, 'template_id' => $template->id,
                    'swap_code' => Str::random(20), 'starts_at' => $start, 'ends_at' => $end, 'created_at' => now(),
                ]);
                $this->audit->log('workforce.shift_assigned', properties: ['shift_id' => $id], actor: $actor, branchId: $branch->id);
            }
        }, attempts: 3);
    }

    public function move(User $actor, Branch $branch, int $id, string $date): void
    {
        $this->authorize($actor, $branch, true);
        Validator::make(['date' => $date], ['date' => 'required|date_format:Y-m-d'])->validate();

        DB::transaction(function () use ($actor, $branch, $id, $date): void {
            $query = DB::table('workforce_shifts')->where('branch_id', $branch->id)->where('id', $id);
            $original = (clone $query)->first();
            abort_if($original === null, 404);
            $employee = User::query()->lockForUpdate()->findOrFail($original->user_id);
            $this->authorize($employee, $branch);
            $shift = $query->lockForUpdate()->firstOrFail();
            $this->require($shift->user_id === $original->user_id, 'date', 'Ca vừa được phân lại. Hãy tải lại lịch.');
            $previousStart = CarbonImmutable::parse($shift->starts_at, 'UTC')->setTimezone($branch->timezone);
            if ($previousStart->toDateString() === $date) {
                return;
            }

            $previousEnd = CarbonImmutable::parse($shift->ends_at, 'UTC')->setTimezone($branch->timezone);
            $offset = (int) $previousStart->startOfDay()->diffInDays($previousEnd->startOfDay());
            $start = CarbonImmutable::parse($date.' '.$previousStart->format('H:i:s'), $branch->timezone)->utc();
            $end = CarbonImmutable::parse($date.' '.$previousEnd->format('H:i:s'), $branch->timezone)->addDays($offset)->utc();
            $this->require($shift->published_at === null || ($previousStart->isFuture() && $start->isFuture()),
                'date', 'Chỉ có thể di chuyển ca đã công bố khi cả ngày cũ và ngày mới đều chưa đến giờ làm.');

            $attendance = DB::table('workforce_attendance')->where('shift_id', $id)->lockForUpdate()->first();
            $request = DB::table('workforce_requests')->where('shift_id', $id)->lockForUpdate()->first();
            $swap = DB::table('workforce_swaps')->where('branch_id', $branch->id)->whereNull('reviewer_id')
                ->where(fn ($q) => $q->whereNull('accepted')->orWhere('accepted', true))
                ->where(fn ($q) => $q->where('offered_shift_id', $id)->orWhere('requested_shift_id', $id))
                ->lockForUpdate()->first();
            $this->require($attendance === null && $request === null && $swap === null,
                'date', 'Ca đã có chấm công, yêu cầu xử lý hoặc đang chờ đổi ca.');

            $conflict = DB::table('workforce_shifts')->where('user_id', $employee->id)->where('id', '!=', $id)
                ->where('starts_at', '<', $end)->where('ends_at', '>', $start)->lockForUpdate()->first();
            $this->require($conflict === null, 'date', 'Nhân viên đã có ca trùng thời gian vào ngày '.$start->setTimezone($branch->timezone)->format('d/m/Y').'.');
            $query->update(['starts_at' => $start, 'ends_at' => $end, 'swap_code' => Str::random(20), 'updated_at' => now()]);
            $this->audit->log('workforce.shift_moved', properties: [
                'shift_id' => $id, 'from' => $previousStart->toDateString(), 'to' => $date,
            ], actor: $actor, branchId: $branch->id);
        }, attempts: 3);
    }

    public function publish(User $actor, Branch $branch, int $id): void
    {
        $this->authorize($actor, $branch, true);
        DB::transaction(function () use ($actor, $branch, $id): void {
            $shift = DB::table('workforce_shifts')->where('branch_id', $branch->id)->where('id', $id)->lockForUpdate()->firstOrFail();
            if ($shift->published_at === null) {
                DB::table('workforce_shifts')->where('id', $id)->update(['published_at' => now()]);
                $this->audit->log('workforce.shift_published', properties: ['shift_id' => $id], actor: $actor, branchId: $branch->id);
            }
        });
    }

    public function settings(User $actor, Branch $branch, array $data): void
    {
        $this->authorize($actor, $branch, true);
        abort_unless($actor->isSuperAdmin(), 403);
        DB::transaction(function () use ($actor, $branch, $data): void {
            DB::table('workforce_policies')->upsert([['branch_id' => $branch->id] + $data], ['branch_id'], ['radius', 'accuracy', 'gps_required']);
            $this->audit->log('workforce.geofence_updated', properties: $data, actor: $actor, branchId: $branch->id);
        });
    }

    public function punch(User $actor, Branch $branch, int $id, string $purpose, array $proof, string $browserId, ?string $userAgent, ?string $ip): void
    {
        $this->authorize($actor, $branch);
        $this->require(in_array($purpose, ['in', 'out'], true), 'purpose', 'Thao tác không hợp lệ.');

        $failure = DB::transaction(function () use ($actor, $branch, $id, $purpose, $proof, $browserId, $userAgent, $ip): ?array {
            User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $shift = DB::table('workforce_shifts')->where('id', $id)->where('branch_id', $branch->id)
                ->where('user_id', $actor->id)->whereNotNull('published_at')->lockForUpdate()->firstOrFail();
            $attendance = DB::table('workforce_attendance')->where('shift_id', $id)->lockForUpdate()->first();
            $approved = DB::table('workforce_requests')->where('shift_id', $id)->where('approved', true)
                ->whereIn('kind', ['leave', 'correction'])->latest('id')->lockForUpdate()->first();
            $this->require($approved === null, 'purpose', 'Ca đã được quản lý xử lý.');
            $now = CarbonImmutable::now('UTC');
            $end = CarbonImmutable::parse($shift->ends_at, 'UTC');
            if ($purpose === 'in') {
                $template = DB::table('workforce_templates')->find($shift->template_id);
                $open = CarbonImmutable::parse($shift->starts_at, 'UTC')->subMinutes($template->early_minutes);
                $this->require($attendance === null && $now->gte($open) && $now->lt($end), 'purpose', 'Ngoài giờ nhận ca hoặc ca đã được chấm công.');
                $active = DB::table('workforce_attendance as a')->join('workforce_shifts as s', 's.id', '=', 'a.shift_id')
                    ->where('s.user_id', $actor->id)->whereNull('a.clock_out_at')
                    ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('workforce_requests as r')
                        ->whereColumn('r.shift_id', 's.id')->where('r.kind', 'correction')->where('r.approved', true))
                    ->lockForUpdate()->first();
                $this->require($active === null, 'purpose', 'Còn ca chưa trả. Hãy gửi yêu cầu điều chỉnh nếu đã hết thời hạn chấm công.');
            } else {
                $this->require($attendance !== null && $attendance->clock_out_at === null && $now->lte($end->addHours(4)),
                    'purpose', 'Ca chưa nhận, đã trả hoặc đã hết thời hạn trả ca.');
            }
            $policy = DB::table('workforce_policies')->where('branch_id', $branch->id)->first();
            $gpsRequired = (bool) ($policy->gps_required ?? true);
            $failure = $gpsRequired ? $this->verificationFailure($branch, $policy, $proof) : null;
            if ($failure !== null) {
                $this->audit->log('workforce.verification_failed', properties: [
                    'shift_id' => $id, 'purpose' => $purpose, 'reason' => $failure[1],
                ], actor: $actor, branchId: $branch->id);

                return $failure;
            }

            if ($purpose === 'in') {
                DB::table('workforce_attendance')->insert([
                    'shift_id' => $id, 'clock_in_at' => $now, 'method' => $gpsRequired ? 'gps' : 'account', 'created_at' => $now,
                ]);
            } else {
                DB::table('workforce_attendance')->where('shift_id', $id)->update(['clock_out_at' => $now, 'updated_at' => $now]);
            }
            $device = hash('sha256', $actor->id.':'.$branch->id.':'.$browserId);
            $previous = AuditLog::query()->where('branch_id', $branch->id)->where('user_id', $actor->id)
                ->whereIn('action', ['workforce.clock_in', 'workforce.clock_out'])->latest('id')->first();
            $previousDevice = $previous?->properties['device'] ?? null;
            $this->audit->log('workforce.clock_'.$purpose, properties: [
                'shift_id' => $id, 'gps_checked' => $gpsRequired, 'device' => $device,
                'device_changed' => $previousDevice !== null && $previousDevice !== $device,
                'browser_agent' => mb_substr($userAgent ?? '', 0, 255), 'browser_ip' => $ip,
            ], actor: $actor, branchId: $branch->id);

            return null;
        });
        if ($failure !== null) {
            throw ValidationException::withMessages([$failure[0] => $failure[1]]);
        }
    }

    /** @return array{string, string}|null */
    private function verificationFailure(Branch $branch, ?object $policy, array $proof): ?array
    {
        if (! isset($proof['latitude'], $proof['longitude'], $proof['accuracy'])) {
            return ['location', 'Chi nhánh yêu cầu vị trí GPS khi chấm công. Hãy tải lại trang và cấp quyền vị trí.'];
        }
        if ($branch->latitude === null || $branch->longitude === null) {
            return ['location', 'Chi nhánh chưa có tọa độ chấm công.'];
        }
        if ($proof['accuracy'] > ($policy->accuracy ?? 50)) {
            return ['location', 'Độ chính xác của vị trí chưa đạt yêu cầu.'];
        }
        $lat = deg2rad((float) $proof['latitude']);
        $baseLat = deg2rad((float) $branch->latitude);
        $deltaLon = deg2rad($proof['longitude'] - $branch->longitude);
        $haversine = sin(($lat - $baseLat) / 2) ** 2 + cos($lat) * cos($baseLat) * sin($deltaLon / 2) ** 2;
        $distance = 12742000 * asin(sqrt(min(1, $haversine)));
        if ($distance > ($policy->radius ?? 100)) {
            return ['location', 'Bạn đang ngoài vùng chấm công.'];
        }

        return null;
    }

    public function request(User $actor, Branch $branch, int $id, array $data): void
    {
        $this->authorize($actor, $branch);
        DB::transaction(function () use ($actor, $branch, $id, $data): void {
            $shift = DB::table('workforce_shifts')->where('id', $id)->where('branch_id', $branch->id)
                ->where('user_id', $actor->id)->whereNotNull('published_at')->lockForUpdate()->firstOrFail();
            $existing = DB::table('workforce_requests')->where('shift_id', $id)->whereNull('reviewer_id')->lockForUpdate()->first();
            $this->require($existing === null, 'reason', 'Ca đang có yêu cầu chờ duyệt.');
            if ($data['kind'] === 'correction') {
                $in = CarbonImmutable::parse($data['proposed_in'], $branch->timezone)->utc();
                $out = CarbonImmutable::parse($data['proposed_out'], $branch->timezone)->utc();
                $start = CarbonImmutable::parse($shift->starts_at, 'UTC');
                $end = CarbonImmutable::parse($shift->ends_at, 'UTC');
                $this->require($in->gte($start->subHours(4)) && $out->lte($end->addHours(4)) && $out->gt($in) && $out->lte(now()),
                    'proposed_out', 'Giờ đề xuất phải hợp lệ, gần ca được phân và đã diễn ra.');
                $data['proposed_in'] = $in;
                $data['proposed_out'] = $out;
            } else {
                unset($data['proposed_in'], $data['proposed_out']);
            }
            if ($data['kind'] === 'overtime') {
                $this->verifyOvertime($shift, (int) $data['overtime_minutes']);
            } else {
                unset($data['overtime_minutes']);
            }
            $requestId = DB::table('workforce_requests')->insertGetId($data + ['shift_id' => $id, 'created_at' => now()]);
            $this->audit->log('workforce.request_submitted', properties: ['request_id' => $requestId], actor: $actor, branchId: $branch->id);
        });
    }

    public function review(User $actor, Branch $branch, int $id, bool $approved, ?int $replacementId = null): void
    {
        $this->authorize($actor, $branch, true);
        DB::transaction(function () use ($actor, $branch, $id, $approved, $replacementId): void {
            $replacement = $replacementId === null ? null : User::query()->lockForUpdate()->find($replacementId);
            if ($replacementId !== null) {
                $this->require($replacement !== null && $replacement->is_active && $replacement->role === UserRole::BranchStaff
                    && $replacement->canAccessBranch($branch), 'replacement_id', 'Hãy chọn nhân viên đang làm việc tại chi nhánh này.');
            }
            $request = DB::table('workforce_requests as r')->join('workforce_shifts as s', 's.id', '=', 'r.shift_id')
                ->where('r.id', $id)->where('s.branch_id', $branch->id)
                ->select('r.*', 's.starts_at', 's.ends_at', 's.user_id', 's.template_id')->lockForUpdate()->firstOrFail();
            $this->require($request->reviewer_id === null, 'approved', 'Yêu cầu đã được xử lý.');
            $this->require($replacement === null || ($approved && $request->kind === 'leave' && $replacement->id !== (int) $request->user_id),
                'replacement_id', 'Hãy chọn một nhân viên khác để làm thay ca xin nghỉ.');
            if ($approved && $request->kind === 'leave') {
                $punch = DB::table('workforce_attendance')->where('shift_id', $request->shift_id)->lockForUpdate()->first();
                $this->require($punch === null && CarbonImmutable::parse($request->starts_at, 'UTC')->isFuture(),
                    'approved', 'Chỉ duyệt nghỉ cho ca chưa bắt đầu và chưa chấm công.');
            }
            if ($approved && $request->kind === 'overtime') {
                $this->verifyOvertime((object) ['id' => $request->shift_id, 'ends_at' => $request->ends_at], $request->overtime_minutes);
            } elseif ($approved) {
                $prior = DB::table('workforce_requests')->where('shift_id', $request->shift_id)->where('approved', true)
                    ->whereIn('kind', ['leave', 'correction'])->latest('id')->lockForUpdate()->first();
                $this->require($prior === null || ($prior->kind === 'correction' && $request->kind === 'correction'),
                    'approved', 'Ca đã có quyết định duyệt khác.');
            }
            DB::table('workforce_requests')->where('id', $id)->update(['approved' => $approved, 'reviewer_id' => $actor->id, 'updated_at' => now()]);
            $replacementShiftId = null;
            if ($replacement !== null) {
                $conflict = DB::table('workforce_shifts')->where('user_id', $replacement->id)
                    ->where('starts_at', '<', $request->ends_at)->where('ends_at', '>', $request->starts_at)->lockForUpdate()->first();
                $this->require($conflict === null, 'replacement_id', 'Nhân viên đã có ca trùng khung giờ này.');
                $replacementShiftId = DB::table('workforce_shifts')->insertGetId([
                    'branch_id' => $branch->id, 'user_id' => $replacement->id, 'template_id' => $request->template_id,
                    'starts_at' => $request->starts_at, 'ends_at' => $request->ends_at,
                    'swap_code' => Str::random(20), 'published_at' => now(), 'created_at' => now(),
                ]);
            }
            $this->audit->log('workforce.request_reviewed', properties: array_filter([
                'request_id' => $id, 'approved' => $approved, 'replacement_shift_id' => $replacementShiftId,
            ], fn ($value) => $value !== null), actor: $actor, branchId: $branch->id);
        }, attempts: 3);
    }

    private function verifyOvertime(object $shift, int $minutes): void
    {
        $correction = DB::table('workforce_requests')->where('shift_id', $shift->id)
            ->where('kind', 'correction')->where('approved', true)->latest('id')->lockForUpdate()->first();
        $punch = DB::table('workforce_attendance')->where('shift_id', $shift->id)->lockForUpdate()->first();
        $clockOut = $correction?->proposed_out ?? $punch?->clock_out_at;
        $end = CarbonImmutable::parse($shift->ends_at, 'UTC');
        $this->require($clockOut !== null && $minutes > 0 && $minutes <= $end->diffInMinutes(CarbonImmutable::parse($clockOut, 'UTC')),
            'overtime_minutes', 'Số phút xin duyệt phải nằm trong thời gian làm sau ca đã ghi nhận.');
    }

    private function require(bool $condition, string $field, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
