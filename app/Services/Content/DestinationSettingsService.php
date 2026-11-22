<?php

declare(strict_types=1);

namespace App\Services\Content;

use App\Enums\Content\DestinationMode;
use App\Enums\User\Permission;
use App\Exceptions\Domain\InvalidAssignment;
use App\Models\Branch;
use App\Models\DestinationSetting;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class DestinationSettingsService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function current(): DestinationSetting
    {
        return DestinationSetting::query()->findOrFail(DestinationSetting::ID);
    }

    /** @param array<string, mixed> $data */
    public function update(User $actor, array $data): void
    {
        if (! $actor->hasPermission(Permission::SettingsManage)) {
            throw new AuthorizationException('Chỉ Quản trị hệ thống được cấu hình trang điểm đến.');
        }

        $mode = $data['mode'] ?? null;
        $data['mode'] = $mode instanceof DestinationMode ? $mode->value : $mode;
        $single = $data['mode'] === DestinationMode::Single->value;

        $validator = Validator::make($data, [
            'mode' => ['required', Rule::enum(DestinationMode::class)],
            'featured_branch_id' => ['nullable', 'integer', Rule::requiredIf($single)],
        ], [
            'mode.required' => 'Vui lòng chọn chế độ hiển thị.',
            'mode.enum' => 'Chế độ hiển thị không hợp lệ.',
            'featured_branch_id.required' => 'Chế độ một cơ sở cần chọn cơ sở nổi bật.',
            'featured_branch_id.integer' => 'Cơ sở nổi bật không hợp lệ.',
        ]);

        if ($validator->fails()) {
            throw new InvalidAssignment($validator->errors()->first());
        }

        DB::transaction(function () use ($actor, $data, $single): void {
            $setting = DestinationSetting::query()->lockForUpdate()->findOrFail(DestinationSetting::ID);
            $branch = $single
                ? Branch::query()->publiclyVisible()->lockForUpdate()->find($data['featured_branch_id'])
                : null;

            if ($single && $branch === null) {
                throw new InvalidAssignment('Cơ sở nổi bật phải đang hiển thị công khai.');
            }

            $setting->forceFill([
                'mode' => DestinationMode::from($data['mode']),
                'featured_branch_id' => $branch?->id,
                'updated_by' => $actor->id,
            ])->save();

            $this->audit->log('destinations.settings_updated', $setting, [
                'mode' => $setting->mode->value,
                'featured_branch_id' => $setting->featured_branch_id,
            ], $actor);
        });
    }
}
