<x-layouts.staff :title="$manage ? 'Ca làm & bảng công' : 'Ca làm & chấm công'">
    <x-staff.page-header :title="$manage ? 'Ca làm & bảng công' : 'Ca làm & chấm công'" :subtitle="$branch->name">
        <x-slot:actions>
            <a class="btn btn-secondary btn-sm" href="{{ route('staff.attendance', ['branch' => $branch->id, 'month' => $month, 'day' => $day, 'export' => 'csv']) }}">
                <x-heroicon-o-arrow-down-tray class="size-4" /> Tải CSV
            </a>
        </x-slot:actions>
    </x-staff.page-header>
    <div class="w-full min-w-0 space-y-5 px-4 pb-10 lg:px-6" data-open-date="{{ $openDate }}"
         x-data="{
             busy: false, error: '', selectedDate: null,
             init() {
                 const date = this.$el.dataset.openDate;
                 if (date) this.$nextTick(() => this.openDay(date));
             },
             openDay(date) {
                 this.selectedDate = date;
                 this.error = '';
                 this.$nextTick(() => this.$refs.shiftDialog?.showModal());
             },
             punch(form) {
                 this.error = '';
                 if (!navigator.geolocation) {
                     this.error = 'Trình duyệt cần kết nối HTTPS và quyền truy cập vị trí.'; return;
                 }
                 this.busy = true;
                 navigator.geolocation.getCurrentPosition(({ coords }) => {
                     for (const field of ['latitude', 'longitude', 'accuracy']) form.elements.namedItem(field).value = coords[field];
                     form.submit();
                 }, () => {
                     this.busy = false;
                     this.error = 'Không lấy được vị trí. Kiểm tra quyền GPS hoặc gửi yêu cầu điều chỉnh.';
                 }, { enableHighAccuracy: true, maximumAge: 0, timeout: 15000 });
             }
         }">
        @php
            $highlightLabels = ['current' => 'Ca hiện tại', 'next' => 'Ca tiếp theo'];
        @endphp
        @if ($shiftHighlights->isNotEmpty())
            <section aria-label="Ca làm cần chú ý" class="grid gap-3 sm:grid-cols-2">
                @foreach ($shiftHighlights as $kind => $shift)
                    <a href="{{ route('staff.attendance', ['branch' => $branch->id, 'month' => $shift->start->format('Y-m'), 'open' => $shift->id]) }}"
                       @class(['flex min-w-0 items-center justify-between gap-3 rounded-xl border p-4 focus-visible:ring-2',
                           'border-emerald-600 bg-forest-800 text-white' => $kind === 'current',
                           'border-amber-400 bg-amber-50 text-forest-900' => $kind === 'next'])>
                        <span class="min-w-0">
                            <span class="block text-xs font-semibold">{{ $highlightLabels[$kind] }}</span>
                            <span class="mt-1 block break-words font-semibold">{{ $shift->template }}</span>
                            <span class="mt-1 block text-sm tabular-nums">
                                {{ $shift->start->format('d/m H:i') }}–{{ $shift->end->format($shift->start->isSameDay($shift->end) ? 'H:i' : 'd/m H:i') }}
                                @if ($kind === 'next' && $shift->minutesUntil <= 60)
                                    · Còn {{ $shift->minutesUntil }} phút
                                @endif
                            </span>
                        </span>
                        <x-heroicon-o-chevron-right class="size-5 shrink-0" />
                    </a>
                @endforeach
            </section>
        @endif
        @if (session('workforce_status'))
            <p class="rounded-lg bg-forest-100 p-3 text-sm" role="status">{{ session('workforce_status') }}</p>
        @endif
        @if ($errors->any())
            <ul class="rounded-lg border bg-white p-4 text-sm" role="alert">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif
        <p x-show="error" x-text="error" x-cloak role="alert" class="rounded-lg border bg-white p-3 text-sm"></p>
        <section class="overflow-hidden rounded-xl border border-forest-900/10 bg-white" aria-labelledby="workforce-overview">
            <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-4 border-b border-forest-900/10 p-4 sm:px-5">
                <div class="flex items-center gap-3">
                    <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-forest-100 text-forest-800"><x-heroicon-o-calendar-days class="size-5" /></span>
                    <div>
                        <h2 id="workforce-overview" class="font-semibold">{{ $manage ? 'Tổng quan bảng công' : 'Bảng công của bạn' }}</h2>
                        <p class="mt-0.5 text-sm text-forest-900/65">{{ $day ? $dayLabel : 'Tháng '.substr($month, 5, 2).'/'.substr($month, 0, 4) }}</p>
                    </div>
                </div>
                <div class="flex flex-wrap items-end gap-x-4 gap-y-3">
            <form class="flex flex-wrap items-end gap-2" action="{{ route('staff.attendance') }}">
                <input type="hidden" name="branch" value="{{ $branch->id }}">
                <label class="grid gap-1.5 text-xs font-medium">Theo tháng
                    <input class="h-9 rounded-lg border border-forest-900/20 bg-white px-2 text-sm focus-visible:ring-2 focus-visible:ring-forest-700" name="month" type="month" value="{{ $month }}" required>
                </label>
                <button class="btn btn-secondary btn-sm h-9">Xem tháng</button>
            </form>
            <form class="flex flex-wrap items-end gap-2" action="{{ route('staff.attendance') }}">
                <input type="hidden" name="branch" value="{{ $branch->id }}">
                <label class="grid gap-1.5 text-xs font-medium">Theo ngày
                    <input class="h-9 rounded-lg border border-forest-900/20 bg-white px-2 text-sm focus-visible:ring-2 focus-visible:ring-forest-700" name="day" type="date" value="{{ $day }}" required>
                </label>
                <button class="btn btn-secondary btn-sm h-9">Xem ngày</button>
            </form>
                </div>
            </div>
            <dl class="grid grid-cols-2 gap-3 p-4 sm:grid-cols-4 sm:px-5">
                @foreach (['Số ca' => $shifts->count(), 'Phút làm việc' => $shifts->sum('worked'), 'Phút đi muộn' => $shifts->sum('late'), 'Phút tăng ca đã duyệt' => $shifts->sum('approvedOvertime')] as $label => $value)
                    <div class="rounded-lg bg-forest-50 p-3 sm:p-4"><dt class="text-sm text-forest-900/70">{{ $label }}</dt><dd class="mt-1 text-2xl font-bold tabular-nums">{{ number_format($value, 0, ',', '.') }}</dd></div>
                @endforeach
            </dl>
        </section>

        @if ($manage)
            <details class="rounded-xl border border-forest-900/10 bg-white p-4">
                <summary class="cursor-pointer font-semibold">Lịch sử thiết bị chấm công</summary>
                <p class="mt-2 text-sm">Tối đa 50 lượt gần nhất trong kỳ đang xem. Dấu hiệu đổi trình duyệt cũng có thể do xóa cookie hoặc dùng chế độ riêng tư.</p>
                <ul class="mt-3 space-y-2">
                    @forelse ($punchHistory as $entry)
                        <li class="rounded-lg border border-forest-900/10 p-3 text-sm">
                            <p class="font-semibold">{{ $entry->user?->name ?? 'Nhân viên' }} · {{ $entry->action === 'workforce.clock_in' ? 'Nhận ca' : 'Trả ca' }} · {{ $entry->created_at->copy()->setTimezone($branch->timezone)->format('d/m H:i') }}</p>
                            <p>Ca #{{ $entry->properties['shift_id'] ?? '—' }} · IP {{ $entry->properties['browser_ip'] ?? $entry->ip_address ?? '—' }} · Trình duyệt {{ substr($entry->properties['device'] ?? '—', 0, 12) }}</p>
                            @if (isset($entry->properties['gps_checked']))
                                <p>{{ $entry->properties['gps_checked'] ? 'GPS đã xác minh' : 'GPS tắt tại thời điểm chấm công' }}</p>
                            @endif
                            @if ($entry->properties['device_changed'] ?? false)
                                <p class="font-semibold">Trình duyệt khác lần trước</p>
                            @endif
                            <p class="break-all">{{ ($entry->properties['browser_agent'] ?? $entry->user_agent) ?: 'Chưa ghi nhận thông tin trình duyệt' }}</p>
                        </li>
                    @empty
                        <li class="text-sm">Chưa có lượt chấm công trong khoảng đã chọn.</li>
                    @endforelse
                </ul>
            </details>
        @endif

        @if ($manage && $verificationFailures->isNotEmpty())
            <details class="rounded-xl border border-forest-900/10 bg-white p-4">
                <summary class="cursor-pointer font-semibold">Lần xác minh chưa đạt gần đây</summary>
                <ul class="mt-3 space-y-2 text-sm">
                    @foreach ($verificationFailures as $failure)
                        <li>{{ $failure->created_at->copy()->setTimezone($branch->timezone)->format('d/m H:i') }}
                            · Ca #{{ $failure->properties['shift_id'] }} · {{ $failure->properties['reason'] }}</li>
                    @endforeach
                </ul>
            </details>
        @endif

        @if (! $manage)
            <section class="overflow-hidden rounded-xl border border-forest-900/10 bg-white" aria-labelledby="work-calendar-heading">
                <div class="flex flex-wrap items-center justify-between gap-3 p-4">
                    <div>
                        <h2 id="work-calendar-heading" class="text-lg font-semibold">Lịch làm việc · {{ substr($month, 5, 2) }}/{{ substr($month, 0, 4) }}</h2>
                        <p class="mt-1 text-xs">Lịch chi nhánh <span class="ml-1 rounded bg-forest-800 px-2 py-0.5 font-semibold text-white">Bảng công của bạn</span></p>
                    </div>
                    <nav class="flex flex-wrap items-center gap-2" aria-label="Điều hướng lịch làm việc">
                        <a class="btn btn-secondary btn-sm" href="{{ route('staff.attendance', ['branch' => $branch->id, 'month' => $previousMonth]) }}" aria-label="Tháng trước">
                            <x-heroicon-o-chevron-left class="size-4" />
                        </a>
                        <a class="btn btn-secondary btn-sm" href="{{ route('staff.attendance', ['branch' => $branch->id]) }}">Tháng này</a>
                        <a class="btn btn-secondary btn-sm" href="{{ route('staff.attendance', ['branch' => $branch->id, 'month' => $nextMonth]) }}" aria-label="Tháng sau">
                            <x-heroicon-o-chevron-right class="size-4" />
                        </a>
                    </nav>
                </div>
                @if (! $day)
                    <div class="overflow-x-auto" tabindex="0" role="region" aria-label="Lịch ca theo tháng">
                    <div class="min-w-[48rem]">
                    <div class="grid grid-cols-7 border-t border-forest-900/10 bg-forest-50 text-center text-xs font-semibold">
                        @foreach (['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'] as $weekday)
                            <div class="py-2">{{ $weekday }}</div>
                        @endforeach
                    </div>
                    <div class="grid grid-cols-7">
                        @foreach ($calendarDays as $date)
                            @php
                                $dateKey = $date->toDateString();
                                $currentMonth = $date->format('Y-m') === $month;
                                $dayShifts = $calendarShifts->get($dateKey, collect());
                            @endphp
                            <div @class(['relative min-h-16 min-w-0 border-t border-r border-forest-900/10 p-1 sm:min-h-24 sm:p-2', 'bg-forest-50/50 text-forest-900/50' => ! $currentMonth])>
                                <time datetime="{{ $dateKey }}" @class(['inline-flex size-6 items-center justify-center rounded-full text-xs font-semibold', 'bg-forest-800 text-white' => $dateKey === $today]) @if ($dateKey === $today) aria-current="date" @endif>{{ $date->day }}</time>
                                @if ($dayShifts->isNotEmpty())
                                    <button type="button" aria-haspopup="dialog" @click="openDay(@js($dateKey))"
                                            class="mt-1 block w-full rounded-md px-1 text-left text-xs text-forest-900 after:absolute after:inset-0 focus-visible:ring-2">
                                        <span class="sr-only">{{ $date->format('d/m') }}</span>
                                        <span class="space-y-1">
                                            @foreach ($dayShifts as $calendarShift)
                                                @php
                                                    $highlight = $calendarShift->mine ? $shiftHighlights->search(fn ($shift) => $shift->id === $calendarShift->id) : false;
                                                @endphp
                                                <span @class(['block rounded-md px-2 py-1.5',
                                                    'bg-forest-800 text-white' => $calendarShift->mine && $highlight !== 'next',
                                                    'ring-2 ring-inset ring-emerald-400' => $highlight === 'current',
                                                    'bg-amber-50 text-forest-900 ring-2 ring-inset ring-amber-400' => $highlight === 'next',
                                                    'bg-forest-50 text-forest-900' => ! $calendarShift->mine])>
                                                    @if ($calendarShift->mine && $calendarShift->tone !== 'neutral')
                                                        <span class="sr-only">{{ $calendarShift->status }}</span>
                                                        <span aria-hidden="true" @class(['inline-block size-1.5 rounded-full', 'bg-amber-500' => $calendarShift->tone === 'warn', 'bg-emerald-600' => $calendarShift->tone === 'success'])></span>
                                                    @endif
                                                    <span @class(['block', 'font-bold' => $highlight !== false])>{{ $highlightLabels[$highlight] ?? ($calendarShift->mine ? 'Ca của bạn' : $calendarShift->employee) }}</span>
                                                    <span class="font-semibold">{{ $calendarShift->template }}</span>
                                                    <span class="block tabular-nums">{{ $calendarShift->start->format('H:i') }}–{{ $calendarShift->end->format('H:i') }}@if (! $calendarShift->start->isSameDay($calendarShift->end)) <span title="Kết thúc ngày hôm sau">+1</span>@endif</span>
                                                    @if ($calendarShift->mine)
                                                        <span class="mt-1 block">Nhận {{ $calendarShift->in?->format('H:i') ?? '—' }} · Trả {{ $calendarShift->out?->format('H:i') ?? '—' }}</span>
                                                        <span class="block">{{ $calendarShift->status }} @if ($calendarShift->out) · {{ $calendarShift->worked }} phút công @endif</span>
                                                        @if ($calendarShift->requests->where('kind', 'correction')->whereNull('reviewer_id')->isNotEmpty())
                                                            <span class="block">Điều chỉnh chờ duyệt</span>
                                                        @endif
                                                    @endif
                                                </span>
                                            @endforeach
                                        </span>
                                    </button>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    </div>
                    </div>
                @else
                    @if ($calendarShifts->isNotEmpty())
                        <button type="button" aria-haspopup="dialog" @click="openDay(@js($day))" class="btn btn-primary btn-sm m-4">Xem ca · {{ $dayLabel }}</button>
                    @endif
                    <a class="btn btn-secondary btn-sm m-4" href="{{ route('staff.attendance', ['branch' => $branch->id, 'month' => $month]) }}">Xem cả tháng</a>
                @endif
                @if ($calendarShifts->isEmpty())
                    <p class="border-t border-forest-900/10 px-4 py-3 text-sm">Chi nhánh chưa có ca đã công bố trong khoảng thời gian đã chọn.</p>
                @endif
            </section>
        @endif

        @if ($swaps->isNotEmpty())
            <section class="space-y-2 rounded-xl border border-forest-900/10 bg-white p-4">
                <h2 class="font-semibold">Đề nghị đổi ca</h2>
                @foreach ($swaps as $swap)
                    <article class="rounded-lg border border-forest-900/10 p-3 text-sm">
                        <p class="font-semibold">{{ $swap->from_name }} ↔ {{ $swap->to_name }}</p>
                        <p>{{ \Carbon\CarbonImmutable::parse($swap->from_start, 'UTC')->setTimezone($branch->timezone)->format('d/m H:i') }}
                            ↔ {{ \Carbon\CarbonImmutable::parse($swap->to_start, 'UTC')->setTimezone($branch->timezone)->format('d/m H:i') }}</p>
                        <p class="break-words">{{ $swap->reason }}</p>
                        <p>{{ match (true) {
                            $swap->reviewer_id !== null => $swap->approved ? 'Đã đổi ca' : 'Quản lý từ chối',
                            $swap->accepted === null => 'Chờ đồng nghiệp phản hồi',
                            (bool) $swap->accepted => 'Chờ quản lý duyệt',
                            default => 'Đồng nghiệp từ chối',
                        } }}</p>
                        @if ($swap->reviewer_id === null && ($manage || ($swap->accepted === null && (int) $swap->recipient_id === auth()->id())))
                            <form method="POST" action="{{ route('staff.attendance.change', ['action' => $manage ? 'swap-review' : 'swap-reply', 'branch' => $branch->id, 'month' => $month]) }}" class="mt-2 flex gap-2">
                                @csrf
                                <input type="hidden" name="swap_id" value="{{ $swap->id }}">
                                <button class="btn btn-primary btn-sm" name="approved" value="1" @disabled($manage && ! $swap->accepted)>{{ $manage ? 'Duyệt đổi ca' : 'Đồng ý đổi' }}</button>
                                <button class="btn btn-secondary btn-sm" name="approved" value="0">Từ chối</button>
                            </form>
                        @endif
                    </article>
                @endforeach
            </section>
        @endif

        @if ($manage)
            <section class="space-y-3" aria-label="Danh sách ca">
                <h2 class="text-lg font-semibold">{{ $day ? 'Lịch ca ngày '.$dayLabel : 'Lịch ca tháng '.$month }}</h2>
                @forelse ($shifts as $shift)
                    @include('staff.workforce-shift')
                @empty
                    <p class="rounded-xl border border-dashed p-6 text-sm">Chưa có ca làm trong khoảng thời gian đã chọn.</p>
                @endforelse
            </section>
        @elseif ($calendarShifts->isNotEmpty())
            <dialog x-ref="shiftDialog" aria-labelledby="workforce-dialog-title"
                    class="m-auto max-h-[90dvh] w-[94vw] max-w-none overflow-y-auto rounded-xl border border-forest-900/10 bg-white p-0 text-forest-900 shadow-xl backdrop:bg-forest-900/60"
                    @click.self="$el.close()">
                <header class="sticky top-0 z-10 flex items-center justify-between gap-3 border-b border-forest-900/10 bg-white px-4 py-3 sm:px-6">
                    <h2 id="workforce-dialog-title" class="text-lg font-semibold">Chi tiết ca làm</h2>
                    <button type="button" class="btn btn-secondary btn-sm" @click="$refs.shiftDialog.close()" autofocus>Đóng</button>
                </header>
                <div class="space-y-3 p-4 sm:p-6">
                    <p x-show="error" x-text="error" x-cloak role="alert" class="rounded-lg border p-3 text-sm"></p>
                    @if ($errors->any())
                        <ul class="rounded-lg border p-3 text-sm" role="alert">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    @endif
                    @if (session('workforce_status'))
                        <p class="rounded-lg bg-forest-100 p-3 text-sm" role="status">{{ session('workforce_status') }}</p>
                    @endif
                    @foreach ($calendarShifts as $dateKey => $dayShifts)
                        <template x-if="selectedDate === @js($dateKey)">
                            <section class="space-y-3">
                                <h3 class="font-semibold">{{ vn_date($dayShifts->first()->start) }}</h3>
                                @foreach ($dayShifts as $shift)
                                    @if ($shift->mine)
                                        @include('staff.workforce-shift')
                                    @else
                                        <article class="rounded-xl border border-forest-900/10 bg-forest-50 p-4">
                                            <h4 class="font-semibold">{{ $shift->employee }} · {{ $shift->template }}</h4>
                                            <p class="text-sm">{{ $shift->start->format('d/m H:i') }} → {{ $shift->end->format('d/m H:i') }}</p>
                                        </article>
                                    @endif
                                @endforeach
                            </section>
                        </template>
                    @endforeach
                </div>
            </dialog>
        @endif
    </div>
</x-layouts.staff>

