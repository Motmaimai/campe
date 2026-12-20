<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\User\Permission;
use App\Enums\User\UserRole;
use App\Filament\NavigationGroup;
use App\Models\Branch;
use App\Models\User;
use App\Services\Workforce\TimesheetService;
use App\Services\Workforce\WorkforceService;
use App\Support\BranchScope;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use UnitEnum;

final class WorkforceSchedule extends Page
{
    protected static ?string $slug = 'workforce-schedule';

    protected static ?string $title = 'Lịch làm việc';

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Operations;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected string $view = 'filament.pages.workforce-schedule';

    public ?string $branchId = null;

    public ?string $employeeId = null;

    #[Locked]
    public bool $showTimesheet = false;

    #[Locked]
    public ?string $month = null;

    public function mount(): void
    {
        $this->branchId = (string) (BranchScope::defaultBranchId(auth()->user()) ?? '');
    }

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission(Permission::StaffManage);
    }

    public function updatedBranchId(): void
    {
        $this->month = null;
        $this->employeeId = null;
    }

    public function toggleTimesheet(): void
    {
        $this->showTimesheet = ! $this->showTimesheet;
    }

    public function reviewCorrectionAction(): Action
    {
        return Action::make('reviewCorrection')->requiresConfirmation()
            ->label(fn (array $arguments): string => ($arguments['approved'] ?? false) === true ? 'Duyệt điều chỉnh' : 'Từ chối')
            ->size('xs')->color(fn (array $arguments): string => ($arguments['approved'] ?? false) === true ? 'success' : 'gray')
            ->action(fn (array $arguments) => app(WorkforceService::class)->review(
                auth()->user(), $this->branch(), (int) ($arguments['request'] ?? 0), ($arguments['approved'] ?? false) === true,
            ))
            ->successNotificationTitle('Đã ghi nhận quyết định');
    }

    public function approveLeaveAction(): Action
    {
        return Action::make('approveLeave')->label('Duyệt nghỉ')->icon(Heroicon::OutlinedCheck)
            ->modalHeading('Duyệt yêu cầu xin nghỉ')
            ->modalDescription('Nếu chọn người làm thay, hệ thống sẽ công bố ca cho người đó với cùng khung giờ.')
            ->schema(fn (array $arguments): array => [
                Select::make('replacement_id')->label('Người làm thay')->placeholder('Chưa bố trí người thay')
                    ->options(fn (): array => array_diff_key($this->employees(), [(int) ($arguments['employee'] ?? 0) => true]))
                    ->searchable(),
            ])
            ->action(fn (array $data, array $arguments, Action $action) => $this->reviewLeave($arguments, true, $action,
                filled($data['replacement_id'] ?? null) ? (int) $data['replacement_id'] : null))
            ->successNotificationTitle('Đã duyệt nghỉ');
    }

    public function rejectLeaveAction(): Action
    {
        return Action::make('rejectLeave')->label('Từ chối')->color('gray')->requiresConfirmation()
            ->action(fn (array $arguments, Action $action) => $this->reviewLeave($arguments, false, $action))
            ->successNotificationTitle('Đã từ chối yêu cầu xin nghỉ');
    }

    private function reviewLeave(array $arguments, bool $approved, Action $action, ?int $replacementId = null): void
    {
        $branch = $this->branch();
        $id = (int) ($arguments['request'] ?? 0);
        abort_unless($this->leaveRequests($branch)->where('r.id', $id)->exists(), 404);

        try {
            app(WorkforceService::class)->review(auth()->user(), $branch, $id, $approved, $replacementId);
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();
            $action->halt();
        }
        $action->success();
    }

    public function navigateMonth(string $direction): void
    {
        $branch = $this->branch();
        $first = $this->firstOfMonth($branch);
        $this->month = match ($direction) {
            'previous' => $first->subMonth()->format('Y-m'),
            'next' => $first->addMonth()->format('Y-m'),
            default => null,
        };
    }

    public function reschedule(int $shift, string $date): bool
    {
        try {
            app(WorkforceService::class)->move(auth()->user(), $this->branch(), $shift, $date);
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title('Chưa thể đổi ngày ca')->body($exception->validator->errors()->first())->send();

            return false;
        }

        $this->month = substr($date, 0, 7);
        Notification::make()->success()->title('Đã đổi ngày ca')->send();

        return true;
    }

    public function moveShiftAction(): Action
    {
        return Action::make('moveShift')->label('Đổi ngày')->size('xs')->color('gray')
            ->fillForm(fn (array $arguments): array => ['date' => $arguments['date'] ?? null])
            ->schema([DatePicker::make('date')->label('Ngày mới')->native(false)->displayFormat('d/m/Y')->required()])
            ->action(function (array $data, array $arguments, Action $action): void {
                if (! $this->reschedule((int) ($arguments['shift'] ?? 0), $data['date'])) {
                    $action->halt();
                }
            });
    }

    public function gpsSettingsAction(): Action
    {
        return Action::make('gpsSettings')->label('Cấu hình GPS')
            ->visible(fn (): bool => (bool) auth()->user()?->isSuperAdmin())
            ->fillForm(function (): array {
                $policy = DB::table('workforce_policies')->where('branch_id', $this->branch()->id)->first();

                return [
                    'gps_required' => (bool) ($policy->gps_required ?? true),
                    'radius' => $policy->radius ?? 100,
                    'accuracy' => $policy->accuracy ?? 50,
                ];
            })
            ->schema([
                Toggle::make('gps_required')->label('Kiểm tra GPS khi nhận và trả ca'),
                TextInput::make('radius')->label('Bán kính GPS (m)')->integer()->minValue(20)->maxValue(500)->required(),
                TextInput::make('accuracy')->label('Sai số GPS tối đa (m)')->integer()->minValue(5)->maxValue(100)->required(),
            ])
            ->action(fn (array $data) => app(WorkforceService::class)->settings(auth()->user(), $this->branch(), $data))
            ->successNotificationTitle('Đã lưu cấu hình GPS');
    }

    public function createTemplateAction(): Action
    {
        return Action::make('createTemplate')->label('Tạo mẫu ca')
            ->schema([
                ...$this->templateFields(),
                Toggle::make('global')->label('Dùng cho mọi chi nhánh')->visible(fn (): bool => auth()->user()->isSuperAdmin()),
            ])
            ->action(fn (array $data) => app(WorkforceService::class)->template(auth()->user(), $this->branch(), $data))
            ->successNotificationTitle('Đã tạo mẫu ca');
    }

    public function editTemplateAction(): Action
    {
        return Action::make('editTemplate')->label('Sửa')->color('gray')->size('sm')
            ->icon('heroicon-o-pencil-square')->modalHeading('Sửa mẫu ca')
            ->modalDescription('Thay đổi áp dụng khi phân ca mới. Các ca đã phân giữ mẫu cũ.')
            ->fillForm(function (array $arguments): array {
                $template = $this->templates()->where('id', $arguments['template'] ?? 0)->first();
                abort_if($template === null, 404);
                abort_if($template->branch_id === null && ! auth()->user()->isSuperAdmin(), 403);

                return (array) $template;
            })
            ->schema($this->templateFields())
            ->action(fn (array $data, array $arguments) => app(WorkforceService::class)->changeTemplate(
                auth()->user(), $this->branch(), (int) ($arguments['template'] ?? 0), $data,
            ))
            ->successNotificationTitle('Đã cập nhật mẫu ca');
    }

    public function deleteTemplateAction(): Action
    {
        return Action::make('deleteTemplate')->label('Xóa')->color('danger')->size('sm')
            ->icon('heroicon-o-trash')->requiresConfirmation()->modalHeading('Xóa mẫu ca')
            ->modalDescription('Mẫu sẽ biến mất khỏi danh sách phân ca. Lịch và bảng công đã có vẫn được giữ.')
            ->action(fn (array $arguments) => app(WorkforceService::class)->changeTemplate(
                auth()->user(), $this->branch(), (int) ($arguments['template'] ?? 0), null,
            ))
            ->successNotificationTitle('Đã xóa mẫu ca khỏi danh sách');
    }

    private function templateFields(): array
    {
        return [
            TextInput::make('name')->label('Tên mẫu')->required()->maxLength(100),
            TimePicker::make('starts_at')->label('Giờ bắt đầu')->displayFormat('H:i')->format('H:i')->seconds(false)->required(),
            TimePicker::make('ends_at')->label('Giờ kết thúc')->displayFormat('H:i')->format('H:i')->seconds(false)->required()->different('starts_at'),
            TextInput::make('break_minutes')->label('Phút nghỉ')->integer()->minValue(0)->maxValue(720)->default(0)->required(),
            Toggle::make('paid_break')->label('Tính giờ nghỉ vào giờ công')->default(false),
            TextInput::make('early_minutes')->label('Phút được nhận ca sớm')->integer()->minValue(0)->maxValue(120)->default(15)->required(),
            TextInput::make('grace_minutes')->label('Dung sai đi muộn (phút)')->integer()->minValue(0)->maxValue(60)->default(5)->required(),
        ];
    }

    public function assignShiftAction(): Action
    {
        return Action::make('assignShift')->label('Phân ca')
            ->fillForm(fn (array $arguments): array => ['date' => $arguments['date'] ?? null, 'end_date' => $arguments['date'] ?? null])
            ->schema([
                Select::make('user_id')->label('Nhân viên')->options(fn (): array => $this->employees())->searchable()->required(),
                Select::make('template_id')->label('Mẫu ca')->options(fn (): array => $this->templateOptions())->searchable()->required(),
                DatePicker::make('date')->label('Ngày bắt đầu')->native(false)->displayFormat('d/m/Y')->required(),
                DatePicker::make('end_date')->label('Ngày kết thúc')->native(false)->displayFormat('d/m/Y')->required()
                    ->helperText('Tạo một ca theo mẫu cho mỗi ngày, tính cả ngày kết thúc.'),
            ])
            ->action(function (array $data): void {
                try {
                    app(WorkforceService::class)->assign(auth()->user(), $this->branch(), $data);
                    $this->month = substr($data['date'], 0, 7);
                } catch (ValidationException $exception) {
                    $path = $this->getMountedActionSchema()->getStatePath();
                    throw ValidationException::withMessages(
                        collect($exception->errors())->mapWithKeys(fn (array $messages, string $field) => ["{$path}.{$field}" => $messages])->all(),
                    );
                }
            })
            ->modalSubmitActionLabel('Lưu lịch phân ca')
            ->successNotificationTitle('Đã lưu lịch phân ca nháp');
    }

    public function publishShiftAction(): Action
    {
        return Action::make('publishShift')->label('Công bố')->size('xs')->requiresConfirmation()
            ->action(fn (array $arguments) => app(WorkforceService::class)->publish(auth()->user(), $this->branch(), (int) ($arguments['shift'] ?? 0)))
            ->successNotificationTitle('Đã công bố ca');
    }

    protected function getViewData(): array
    {
        $branches = BranchScope::options(auth()->user());
        $branch = $this->branchId !== null && $this->branchId !== '' ? $this->branch() : null;
        if (! $branch) {
            return ['branches' => $branches, 'branch' => null];
        }

        $first = $this->firstOfMonth($branch);
        $gridStart = $first->startOfWeek(CarbonImmutable::MONDAY);
        $gridEnd = $first->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY)->startOfDay();
        $shifts = $this->showTimesheet
            ? app(TimesheetService::class)->forPeriod(auth()->user(), $branch, $gridStart, $gridEnd->addDay(), true)
                ->filter(fn ($shift) => $shift->published_at && (! $this->employeeId || (string) $shift->user_id === $this->employeeId))
            : DB::table('workforce_shifts as s')
                ->join('workforce_templates as t', 't.id', '=', 's.template_id')
                ->join('users as u', 'u.id', '=', 's.user_id')
                ->where('s.branch_id', $branch->id)
                ->where('s.starts_at', '>=', $gridStart->utc())->where('s.starts_at', '<', $gridEnd->addDay()->utc())
                ->orderBy('s.starts_at')->orderBy('u.name')->orderBy('s.id')
                ->select('s.id', 's.starts_at', 's.ends_at', 's.published_at', 't.name as template', 'u.name as employee')
                ->selectSub(DB::table('workforce_requests as leave_request')->selectRaw('count(*)')
                    ->whereColumn('leave_request.shift_id', 's.id')->where('leave_request.kind', 'leave')->where('leave_request.approved', true), 'approved_leave')
                ->get();
        $monthShifts = $this->showTimesheet ? $shifts->filter(fn ($shift) => $shift->start->isSameMonth($first)) : collect();
        $shifts = $shifts->groupBy(function (object $shift) use ($branch): string {
            $shift->start ??= CarbonImmutable::parse($shift->starts_at, 'UTC')->setTimezone($branch->timezone);
            $shift->end ??= CarbonImmutable::parse($shift->ends_at, 'UTC')->setTimezone($branch->timezone);

            return $shift->start->toDateString();
        });

        return [
            'branches' => $branches, 'branch' => $branch, 'shifts' => $shifts,
            'calendarMonth' => $first, 'today' => $branch->today()->toDateString(),
            'days' => array_map(fn (int $offset) => $gridStart->addDays($offset), range(0, (int) $gridStart->diffInDays($gridEnd))),
            'templates' => $this->templates()->orderBy('name')->get(),
            'employees' => $this->showTimesheet ? $this->employees() : [],
            'monthShifts' => $monthShifts,
            'leaveRequests' => $this->showTimesheet ? collect() : $this->leaveRequests($branch)
                ->whereNull('r.reviewer_id')->orderBy('r.created_at')->orderBy('r.id')
                ->get(['r.id', 'r.shift_id', 'r.reason', 's.user_id', 's.starts_at', 's.ends_at', 'u.name as employee',
                    't.name as template', 'a.clock_in_at'])->keyBy('shift_id'),
        ];
    }

    private function leaveRequests(Branch $branch): Builder
    {
        return DB::table('workforce_requests as r')
            ->join('workforce_shifts as s', 's.id', '=', 'r.shift_id')
            ->join('workforce_templates as t', 't.id', '=', 's.template_id')
            ->join('users as u', 'u.id', '=', 's.user_id')
            ->leftJoin('workforce_attendance as a', 'a.shift_id', '=', 's.id')
            ->where('s.branch_id', $branch->id)->where('r.kind', 'leave');
    }

    private function firstOfMonth(Branch $branch): CarbonImmutable
    {
        return $this->month === null
            ? CarbonImmutable::now($branch->timezone)->startOfMonth()
            : CarbonImmutable::parse($this->month.'-01', $branch->timezone);
    }

    private function branch(): Branch
    {
        abort_unless(self::canAccess(), 403);

        return BranchScope::resolve(auth()->user(), $this->branchId);
    }

    private function templates(): Builder
    {
        $branch = $this->branch();

        return DB::table('workforce_templates')->whereNull('archived_at')
            ->where(fn ($query) => $query->whereNull('branch_id')->orWhere('branch_id', $branch->id));
    }

    /** Template options labelled with their hours, e.g. "CA 1 · 05:25–11:25" or "Ca đêm · 22:00–06:00 (hôm sau)". */
    private function templateOptions(): array
    {
        return $this->templates()->orderBy('starts_at')->orderBy('name')->get(['id', 'name', 'starts_at', 'ends_at'])
            ->mapWithKeys(function (object $template): array {
                $hours = substr($template->starts_at, 0, 5).'–'.substr($template->ends_at, 0, 5);
                $overnight = $template->ends_at < $template->starts_at ? ' (hôm sau)' : '';

                return [$template->id => "{$template->name} · {$hours}{$overnight}"];
            })->all();
    }

    private function employees(): array
    {
        $branch = $this->branch();

        return User::query()->whereHas('branches', fn ($query) => $query->whereKey($branch->id))
            ->where('role', UserRole::BranchStaff->value)->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }
}
