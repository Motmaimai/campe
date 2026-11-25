<x-filament-panels::page>
    <x-filament::section icon="heroicon-o-map-pin">
        <x-slot name="heading">Chi nhánh phụ trách</x-slot>
        @if ($branch && auth()->user()->isSuperAdmin())
            <x-slot name="afterHeader">{{ $this->gpsSettingsAction }}</x-slot>
        @endif
        <div class="campe-workforce-branch">
        <x-filament.branch-picker :options="$branches" model="branchId" :value="$branchId" :locked="count($branches) === 1 && (bool) $branch"
            :hint="$branch && $this->showTimesheet ? $monthShifts->count().' ca trong tháng' : null" />
        <p wire:loading wire:target="branchId" role="status">Đang tải lịch…</p>
        </div>
    </x-filament::section>

    @if ($branch && ! $this->showTimesheet)
        <x-filament::section icon="heroicon-o-inbox">
            <x-slot name="heading">Yêu cầu xin nghỉ</x-slot>
            <x-slot name="afterHeader">
                <x-filament::badge :color="$leaveRequests->isEmpty() ? 'gray' : 'warning'">{{ $leaveRequests->count() }} chờ xử lý</x-filament::badge>
                <x-filament::button size="sm" color="gray" icon="heroicon-o-arrow-path" wire:click="$refresh">Tải lại</x-filament::button>
            </x-slot>
            <div class="campe-workforce-templates">
                @forelse ($leaveRequests as $leave)
                    @php
                        $leaveStart = \Carbon\CarbonImmutable::parse($leave->starts_at, 'UTC')->setTimezone($branch->timezone);
                        $leaveEnd = \Carbon\CarbonImmutable::parse($leave->ends_at, 'UTC')->setTimezone($branch->timezone);
                    @endphp
                    <article id="leave-request-{{ $leave->id }}" class="campe-workforce-template" wire:key="leave-request-{{ $leave->id }}">
                        <h3>{{ $leave->employee }} · {{ $leave->template }}</h3>
                        <p class="campe-workforce-meta">{{ $leaveStart->format('d/m/Y H:i') }} → {{ $leaveEnd->format('d/m/Y H:i') }}</p>
                        <p style="overflow-wrap: anywhere">{{ $leave->reason }}</p>
                        <footer>
                            @if ($leaveStart->isFuture() && ! $leave->clock_in_at)
                                {{ ($this->approveLeaveAction)(['request' => $leave->id, 'employee' => $leave->user_id]) }}
                            @else
                                <x-filament::badge color="gray">Ca đã bắt đầu hoặc đã chấm công</x-filament::badge>
                            @endif
                            {{ ($this->rejectLeaveAction)(['request' => $leave->id]) }}
                        </footer>
                    </article>
                @empty
                    <p class="campe-workforce-meta">Chi nhánh hiện không có yêu cầu xin nghỉ chờ xử lý.</p>
                @endforelse
            </div>
        </x-filament::section>
        <x-filament::section>
            <x-slot name="heading">Mẫu ca</x-slot>
            <x-slot name="afterHeader">{{ $this->createTemplateAction }}</x-slot>
            <div class="campe-workforce-templates">
                @forelse ($templates as $template)
                    <article class="campe-workforce-template" wire:key="workforce-template-{{ $template->id }}">
                        <header>
                            <h3>{{ $template->name }}</h3>
                            <x-filament::badge :color="$template->branch_id ? 'gray' : 'info'">
                                {{ $template->branch_id ? 'Chi nhánh' : 'Toàn hệ thống' }}
                            </x-filament::badge>
                        </header>
                        <p class="campe-workforce-time">{{ substr($template->starts_at, 0, 5) }}–{{ substr($template->ends_at, 0, 5) }} @if ($template->ends_at < $template->starts_at)<small>Hôm sau</small>@endif</p>
                        <p class="campe-workforce-meta">{{ $template->break_minutes ? 'Nghỉ '.$template->break_minutes.' phút' : 'Không có giờ nghỉ' }} · Cho nhận sớm {{ $template->early_minutes }} phút</p>
                        @if ($template->branch_id || auth()->user()->isSuperAdmin())
                            <footer>
                                {{ ($this->editTemplateAction)(['template' => $template->id]) }}
                                {{ ($this->deleteTemplateAction)(['template' => $template->id]) }}
                            </footer>
                        @endif
                    </article>
                @empty
                    <p>Chưa có mẫu ca. Tạo mẫu để bắt đầu phân ca.</p>
                @endforelse
            </div>
        </x-filament::section>

    @endif
    @if ($branch)
        <x-filament::section>
            <x-slot name="heading">{{ $this->showTimesheet ? 'Bảng công' : 'Lịch phân ca' }}</x-slot>
            @if (! $this->showTimesheet)
            <x-slot name="description">Kéo thẻ ca sang ngày khác để đổi lịch. Bạn cũng có thể dùng nút Đổi ngày.</x-slot>
            @endif
            <x-slot name="afterHeader">
                <div class="campe-calendar-actions">
                    <x-filament::button color="gray" icon="heroicon-o-calendar-days" wire:click="toggleTimesheet">{{ $this->showTimesheet ? 'Xem lịch phân ca' : 'Xem bảng công' }}</x-filament::button>
                    @unless ($this->showTimesheet) {{ $this->assignShiftAction }} @endunless
                </div>
            </x-slot>
            @if ($this->showTimesheet)
                <dl class="campe-workforce-totals">
                    @foreach ([
                        'Ca có đủ giờ' => $monthShifts->whereNotNull('out')->count(),
                        'Phút công' => $monthShifts->sum('worked'),
                        'Ca cần xác minh' => $monthShifts->where('tone', 'warn')->count(),
                    ] as $label => $value)
                        <div><dt>{{ $label }}</dt><dd>{{ number_format($value, 0, ',', '.') }}</dd></div>
                    @endforeach
                </dl>
            @endif
            <div class="campe-calendar-toolbar campe-workforce-toolbar">
                <h3>Tháng {{ $calendarMonth->format('m/Y') }}</h3>
                @if ($this->showTimesheet)
                    <div class="campe-workforce-employee">
                        <label for="workforce-employee">Nhân viên</label>
                        <x-filament::input.wrapper>
                            <x-filament::input.select id="workforce-employee" wire:model.live="employeeId">
                                <option value="">Tất cả nhân viên</option>
                                @foreach ($employees as $id => $name)
                                    <option value="{{ $id }}">{{ $name }}</option>
                                @endforeach
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                    </div>
                @endif
                <nav aria-label="{{ $this->showTimesheet ? 'Điều hướng bảng công' : 'Điều hướng lịch phân ca' }}">
                    <x-filament::icon-button icon="heroicon-o-chevron-left" label="Tháng trước" wire:click="navigateMonth('previous')" />
                    <x-filament::button color="gray" size="sm" wire:click="navigateMonth('current')">Tháng này</x-filament::button>
                    <x-filament::icon-button icon="heroicon-o-chevron-right" label="Tháng sau" wire:click="navigateMonth('next')" />
                </nav>
            </div>
            <p wire:loading wire:target="reschedule,navigateMonth,employeeId,toggleTimesheet" role="status">Đang cập nhật lịch…</p>
            @if ($shifts->isEmpty())
                <p>Chưa có lịch phân ca.</p>
            @endif
            <div class="campe-scroll" tabindex="0" role="region" aria-label="Lịch phân ca theo tháng">
                <div class="campe-calendar-grid" x-data="{ dragging: null, target: null }" wire:key="calendar-{{ $branch->id }}-{{ $calendarMonth->format('Y-m') }}">
                    @foreach (['Thứ Hai', 'Thứ Ba', 'Thứ Tư', 'Thứ Năm', 'Thứ Sáu', 'Thứ Bảy', 'Chủ nhật'] as $weekday)
                        <div class="campe-calendar-weekday">{{ $weekday }}</div>
                    @endforeach
                    @foreach ($days as $day)
                        @php
                            $date = $day->toDateString();
                        @endphp
                        <div wire:key="calendar-day-{{ $date }}"
                             @class(['campe-calendar-day', 'campe-calendar-other-month' => $day->month !== $calendarMonth->month])
                             :class="{ 'campe-calendar-target': target === @js($date) }"
                             x-on:dragover="if (dragging !== null) { $event.preventDefault(); target = @js($date) }"
                             x-on:dragleave="if (! $el.contains($event.relatedTarget) && target === @js($date)) target = null"
                             x-on:drop.prevent="const shift = dragging; dragging = target = null; if (shift !== null) $wire.reschedule(shift, @js($date))">
                            <div class="campe-calendar-date">
                                <time datetime="{{ $date }}" @if ($date === $today) aria-current="date" @endif>{{ $day->format('d/m') }}</time>
                                @unless ($this->showTimesheet)
                                <x-filament::icon-button icon="heroicon-o-plus" size="sm" label="Phân ca ngày {{ $day->format('d/m') }}"
                                                       wire:click="mountAction('assignShift', { date: '{{ $date }}' })" />
                                @endunless
                            </div>
                            @foreach ($shifts->get($date, []) as $shift)
                                @php
                                    $pendingLeave = $leaveRequests->get($shift->id);
                                    $approvedLeave = (bool) ($shift->approved_leave ?? false);
                                    $movable = ! $this->showTimesheet && ! $pendingLeave && ! $approvedLeave && (! $shift->published_at || $shift->start->isFuture());
                                @endphp
                                <article wire:key="calendar-shift-{{ $shift->id }}" class="campe-calendar-shift"
                                         @if ($movable)
                                             draggable="true"
                                             x-on:dragstart="dragging = {{ $shift->id }}; $event.dataTransfer.setData('text/plain', '{{ $shift->id }}'); $event.dataTransfer.effectAllowed = 'move'"
                                             x-on:dragend="dragging = target = null"
                                         @endif>
                                    <strong>{{ $shift->employee }}</strong>
                                    <span>{{ $shift->template }}</span>
                                    <span class="campe-calendar-hours">{{ $shift->start->format('H:i') }}–{{ $shift->end->format('H:i') }}@if (! $shift->start->isSameDay($shift->end)) <span title="Kết thúc ngày hôm sau">+1</span>@endif</span>
                                    @if ($this->showTimesheet)
                                        <span>Nhận {{ $shift->in?->format('H:i') ?? '—' }} · Trả {{ $shift->out?->format('H:i') ?? '—' }}</span>
                                        <span>{{ $shift->status }} @if ($shift->out) · {{ $shift->worked }} phút công @endif</span>
                                        @foreach ($shift->requests->where('kind', 'correction')->whereNull('reviewer_id') as $request)
                                            <details>
                                                <summary>Điều chỉnh chờ duyệt</summary>
                                                <p>{{ $request->reason }}</p>
                                                <p>{{ \Carbon\CarbonImmutable::parse($request->proposed_in, 'UTC')->setTimezone($branch->timezone)->format('d/m H:i') }}
                                                    → {{ \Carbon\CarbonImmutable::parse($request->proposed_out, 'UTC')->setTimezone($branch->timezone)->format('d/m H:i') }}</p>
                                                {{ ($this->reviewCorrectionAction)(['request' => $request->id, 'approved' => true]) }}
                                                {{ ($this->reviewCorrectionAction)(['request' => $request->id, 'approved' => false]) }}
                                            </details>
                                        @endforeach
                                    @else
                                    <div class="campe-calendar-actions">
                                        @if ($pendingLeave)
                                            <a href="#leave-request-{{ $pendingLeave->id }}"><x-filament::badge color="warning">Xin nghỉ · Chờ duyệt</x-filament::badge></a>
                                        @elseif ($approvedLeave)
                                            <x-filament::badge color="gray">Nghỉ đã duyệt</x-filament::badge>
                                        @elseif ($shift->published_at)
                                            <x-filament::badge color="success" size="sm">Đã công bố</x-filament::badge>
                                        @else
                                            {{ ($this->publishShiftAction)(['shift' => $shift->id]) }}
                                        @endif
                                        @if ($movable)
                                            {{ ($this->moveShiftAction)(['shift' => $shift->id, 'date' => $date]) }}
                                        @endif
                                    </div>
                                    @endif
                                </article>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>

