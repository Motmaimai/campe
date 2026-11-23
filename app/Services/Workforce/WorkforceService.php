<?php

declare(strict_types=1);

namespace App\Services\Workforce;

use App\Enums\User\Permission;
use App\Enums\User\UserRole;
use App\Models\Branch;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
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

    public function assign(User $actor, Branch $branch, array $data): void
    {
        $this->authorize($actor, $branch, true);
        DB::transaction(function () use ($actor, $branch, $data): void {
            $employee = User::query()->lockForUpdate()->findOrFail($data['user_id']);
            $this->authorize($employee, $branch);
            $template = DB::table('workforce_templates')->where('id', $data['template_id'])
                ->where(fn ($query) => $query->whereNull('branch_id')->orWhere('branch_id', $branch->id))->firstOrFail();
            $start = CarbonImmutable::parse($data['date'].' '.$template->starts_at, $branch->timezone);
            $end = CarbonImmutable::parse($data['date'].' '.$template->ends_at, $branch->timezone);
            $this->require($start->ne($end), 'date', 'Giờ bắt đầu và kết thúc phải khác nhau.');
            if ($end->lt($start)) {
                $end = $end->addDay();
            }
            $start = $start->utc();
            $end = $end->utc();
            $this->require($start->diffInMinutes($end) > $template->break_minutes, 'date', 'Thời gian nghỉ phải ngắn hơn ca.');
            $conflict = DB::table('workforce_shifts')->where('user_id', $employee->id)
                ->where('starts_at', '<', $end)->where('ends_at', '>', $start)->lockForUpdate()->first();
            $this->require($conflict === null, 'date', 'Nhân viên đã có ca trùng thời gian.');
            $id = DB::table('workforce_shifts')->insertGetId([
                'branch_id' => $branch->id, 'user_id' => $employee->id, 'template_id' => $template->id,
                'swap_code' => Str::random(20), 'starts_at' => $start, 'ends_at' => $end, 'created_at' => now(),
            ]);
            $this->audit->log('workforce.shift_assigned', properties: ['shift_id' => $id], actor: $actor, branchId: $branch->id);
        });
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
        DB::transaction(function () use ($actor, $branch, $data): void {
            DB::table('workforce_policies')->upsert([['branch_id' => $branch->id] + $data], ['branch_id'], ['radius', 'accuracy']);
            $this->audit->log('workforce.geofence_updated', properties: $data, actor: $actor, branchId: $branch->id);
        });
    }

    public function qr(User $actor, Branch $branch, string $purpose): string
    {
        $this->authorize($actor, $branch, true);
        $this->require(in_array($purpose, ['in', 'out'], true), 'purpose', 'Thao tác không hợp lệ.');
        $token = Str::random(64);
        DB::table('workforce_qr')->upsert([[
            'branch_id' => $branch->id, 'purpose' => $purpose,
            'digest' => hash('sha256', $token), 'expires_at' => now()->addSeconds(60),
        ]], ['branch_id', 'purpose'], ['digest', 'expires_at']);

        return $token;
    }

    public function punch(User $actor, Branch $branch, int $id, string $purpose, array $proof): void
    {
        $this->authorize($actor, $branch);
        $this->require(in_array($purpose, ['in', 'out'], true), 'purpose', 'Thao tác không hợp lệ.');

        $failure = DB::transaction(function () use ($actor, $branch, $id, $purpose, $proof): ?array {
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
            $failure = $this->verificationFailure($actor, $branch, $purpose, $now, $proof);
            if ($failure !== null) {
                $this->audit->log('workforce.verification_failed', properties: [
                    'shift_id' => $id, 'purpose' => $purpose, 'reason' => $failure[1],
                ], actor: $actor, branchId: $branch->id);

                return $failure;
            }

            if ($purpose === 'in') {
                DB::table('workforce_attendance')->insert([
                    'shift_id' => $id, 'clock_in_at' => $now, 'method' => 'gps_qr', 'created_at' => $now,
                ]);
            } else {
                DB::table('workforce_attendance')->where('shift_id', $id)->update(['clock_out_at' => $now, 'updated_at' => $now]);
            }
            $this->audit->log('workforce.clock_'.$purpose, properties: ['shift_id' => $id], actor: $actor, branchId: $branch->id);

            return null;
        });
        if ($failure !== null) {
            throw ValidationException::withMessages([$failure[0] => $failure[1]]);
        }
    }

    /** @return array{string, string}|null */
    private function verificationFailure(User $actor, Branch $branch, string $purpose, CarbonImmutable $now, array $proof): ?array
    {
        $qr = DB::table('workforce_qr')->where('branch_id', $branch->id)->where('purpose', $purpose)->lockForUpdate()->first();
        if (! $qr || CarbonImmutable::parse($qr->expires_at, 'UTC')->lte($now) || ! hash_equals($qr->digest, hash('sha256', $proof['token']))) {
            return ['token', 'Mã QR đã hết hạn hoặc không hợp lệ.'];
        }
        $policy = DB::table('workforce_policies')->where('branch_id', $branch->id)->first();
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
        $uses = DB::table('workforce_qr_uses');
        if ((clone $uses)->where('digest', $qr->digest)->where('user_id', $actor->id)->exists()) {
            return ['token', 'Bạn đã sử dụng mã QR này.'];
        }
        $uses->insert(['digest' => $qr->digest, 'user_id' => $actor->id, 'expires_at' => $qr->expires_at]);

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

    public function review(User $actor, Branch $branch, int $id, bool $approved): void
    {
        $this->authorize($actor, $branch, true);
        DB::transaction(function () use ($actor, $branch, $id, $approved): void {
            $request = DB::table('workforce_requests as r')->join('workforce_shifts as s', 's.id', '=', 'r.shift_id')
                ->where('r.id', $id)->where('s.branch_id', $branch->id)->select('r.*', 's.starts_at', 's.ends_at')->lockForUpdate()->firstOrFail();
            $this->require($request->reviewer_id === null, 'approved', 'Yêu cầu đã được xử lý.');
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
            $this->audit->log('workforce.request_reviewed', properties: ['request_id' => $id, 'approved' => $approved], actor: $actor, branchId: $branch->id);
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
