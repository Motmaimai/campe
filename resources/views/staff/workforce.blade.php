@use('Carbon\CarbonImmutable')
@php

    $pageTitle = $manage ? 'Ca làm & bảng công' : 'Ca làm & chấm công';
    $monthDate = CarbonImmutable::parse($month.'-01', $branch->timezone);
    $monthLabel = $monthDate->format('m/Y');
    $currentMonth = CarbonImmutable::now($branch->timezone)->format('Y-m');
    $field = 'h-10 rounded-full border-0 bg-white px-4 text-base ring-1 ring-forest-900/10 focus:ring-2 focus:ring-forest-700/40 sm:text-sm';
    $swapNeedsAction = $swaps->contains(fn ($swap) => $swap->reviewer_id === null
        && ($manage ? (bool) $swap->accepted : ($swap->accepted === null && (int) $swap->recipient_id === auth()->id())));
    $focus = $focusShift;
    $reloadAt = $focus && ! $focus->in && ! $focus->canIn && $focus->start->isFuture()
        ? $focus->start->subMinutes($focus->early_minutes)->toIso8601String() : '';
@endphp
<x-layouts.staff :title="$pageTitle">
    <x-staff.page-header :title="$pageTitle" :subtitle="$branch->name">
        <x-slot:actions>
            <a class="btn btn-secondary btn-sm h-10" href="{{ route('staff.attendance', ['branch' => $branch->id, 'month' => $month, 'day' => $day, 'export' => 'csv']) }}">
                <x-heroicon-o-arrow-down-tray class="size-4" /> <span @class(['hidden sm:inline' => ! $manage])>Tải CSV</span>
                @if (! $manage)<span class="sr-only sm:hidden">Tải CSV</span>@endif
            </a>
        </x-slot:actions>
    </x-staff.page-header>

    <div class="w-full min-w-0 space-y-5 px-4 pb-24 lg:px-6" x-data="attendance"
         data-open-date="{{ $openDate }}" data-reload-at="{{ $reloadAt }}">

        {{-- Feedback --}}
        @if (session('workforce_status'))
            <div role="status" x-data="{ show: true }" x-show="show"
                 class="flex items-start gap-3 rounded-xl bg-forest-800 px-4 py-3 text-sm text-ivory-50 shadow-soft">
                <x-heroicon-o-check-circle class="mt-0.5 size-5 shrink-0 text-emerald-300" />
                <p class="flex-1 font-medium">{{ session('workforce_status') }}</p>
                <button type="button" class="-m-1 rounded p-1 text-ivory-100/70 hover:text-white" @click="show = false" aria-label="Đóng thông báo"><x-heroicon-o-x-mark class="size-4" /></button>
            </div>
        @endif
        @if ($errors->any())
            <div role="alert" class="flex items-start gap-3 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-800 ring-1 ring-red-200">
                <x-heroicon-o-exclamation-triangle class="mt-0.5 size-5 shrink-0" />
                <ul class="space-y-1">
                    @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                </ul>
            </div>
        @endif
        <div x-show="error" x-cloak role="alert" class="flex items-start gap-3 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-800 ring-1 ring-red-200">
            <x-heroicon-o-exclamation-triangle class="mt-0.5 size-5 shrink-0" /><p x-text="error"></p>
        </div>

        {{-- The shift to act on now: one tap to clock in or out. --}}
        @if ($focus)
            @php
                $isCurrent = $focusKind === 'current';
                $opensAt = $focus->start->subMinutes($focus->early_minutes);
                $lateNow = ! $focus->in && now()->gt($focus->start->addMinutes($focus->grace_minutes)) ? (int) $focus->start->diffInMinutes(now()) : 0;
                $span = max(1, $focus->start->diffInMinutes($focus->end));
                $progress = $focus->in && ! $focus->out ? (int) round(min(100, max(0, $focus->start->diffInMinutes(now(), false) / $span * 100))) : null;
                $minutesUntil = $shiftHighlights->get($focusKind)->minutesUntil;
                $upcoming = $isCurrent ? $shiftHighlights->get('next') : null;
                $inMonth = $focus->start->format('Y-m') === $month && ! $day;
            @endphp
            <section aria-label="Ca làm cần chú ý" class="overflow-hidden rounded-2xl bg-forest-900 text-ivory-50 shadow-lift">
                <div class="p-5 sm:p-6">
                    <div class="flex items-center justify-between gap-3 text-sm">
                        <span @class(['inline-flex items-center gap-2 rounded-full px-3 py-1 font-semibold', 'bg-emerald-400/15 text-emerald-200' => $isCurrent, 'bg-ember-400/15 text-ember-300' => ! $isCurrent])>
                            <span @class(['size-2 rounded-full', 'animate-pulse bg-emerald-300' => $isCurrent, 'bg-ember-300' => ! $isCurrent]) aria-hidden="true"></span>
                            {{ $isCurrent ? 'Ca hiện tại' : 'Ca tiếp theo' }}
                        </span>
                        <span x-data="liveClock(@js($branch->timezone))" class="inline-flex items-center gap-1.5 tabular-nums text-ivory-100/75">
                            <x-heroicon-o-clock class="size-4" /><span x-text="time">{{ now($branch->timezone)->format('H:i') }}</span>
                        </span>
                    </div>

                    <div class="mt-4 sm:flex sm:items-end sm:justify-between sm:gap-6">
                        <div class="min-w-0">
                            <p class="text-sm text-ivory-100/65">{{ vn_date($focus->start) }}</p>
                            <h2 class="mt-0.5 text-xl font-bold break-words sm:text-2xl">{{ $focus->template }}</h2>
                            <p class="mt-1 flex flex-wrap items-baseline gap-x-2 text-3xl font-semibold tabular-nums sm:text-4xl">
                                <span>{{ $focus->start->format('H:i') }}</span><span class="text-ivory-100/35" aria-label="đến">→</span><span>{{ $focus->end->format('H:i') }}</span>
                                @if (! $focus->start->isSameDay($focus->end))<span class="text-sm font-medium text-ivory-100/60">+1 ngày</span>@endif
                            </p>
                        </div>
                        <div class="mt-3 text-sm sm:mt-0 sm:text-right">
                            @if ($focus->in && ! $focus->out)
                                <p class="text-ivory-100/80">Đã nhận lúc <strong class="text-white tabular-nums">{{ $focus->in->format('H:i') }}</strong>
                                    @if ($focus->late > 0)<span class="text-ember-300">· muộn {{ vn_minutes($focus->late) }}</span>@endif</p>
                            @elseif ($lateNow > 0 && $focus->canIn)
                                <p class="font-semibold text-ember-300">Bạn đang muộn {{ vn_minutes($lateNow) }}, hãy nhận ca ngay</p>
                            @elseif (! $isCurrent && $minutesUntil > 0 && $minutesUntil < 1440)
                                <p class="text-ivory-100/80">Còn {{ vn_minutes($minutesUntil) }}</p>
                            @endif
                        </div>
                    </div>

                    @if ($progress !== null)
                        <div class="mt-4" role="progressbar" aria-label="Tiến độ ca" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $progress }}">
                            <div class="h-1.5 overflow-hidden rounded-full bg-white/10"><div class="h-full rounded-full bg-emerald-300" style="width: {{ $progress }}%"></div></div>
                            <p class="mt-1.5 flex justify-between text-xs text-ivory-100/60 tabular-nums"><span>{{ $focus->start->format('H:i') }}</span><span>{{ $focus->end->format('H:i') }}</span></p>
                        </div>
                    @endif

                    <div class="mt-5">
                        @if ($focus->canIn || $focus->canOut)
                            @include('staff.workforce-punch', ['shift' => $focus, 'from' => 'focus', 'onDark' => true])
                        @elseif (! $focus->in && $opensAt->isFuture())
                            <button type="button" disabled class="flex h-14 w-full items-center justify-center gap-2 rounded-xl bg-white/8 text-base font-semibold text-ivory-100/60">
                                <x-heroicon-o-clock class="size-5" /> Mở nhận ca lúc {{ $opensAt->format('H:i') }}{{ $opensAt->isToday() ? '' : ', '.$opensAt->format('d/m') }}
                            </button>
                            <p class="mt-2 text-center text-xs text-ivory-100/60">Được nhận ca sớm tối đa {{ $focus->early_minutes }} phút. Trang tự làm mới khi đến giờ.</p>
                        @else
                            <p class="rounded-xl bg-white/8 px-4 py-3 text-center text-sm text-ivory-100/80">{{ $focus->status }}</p>
                        @endif
                    </div>

                    <div class="mt-3 text-center">
                        @if ($inMonth)
                            <button type="button" aria-haspopup="dialog" @click="openDay(@js($focus->start->toDateString()))"
                                    class="inline-flex min-h-10 items-center gap-1 px-2 text-sm font-medium text-ivory-100/80 underline-offset-4 hover:text-white hover:underline">
                                Chi tiết ca, xin nghỉ, điều chỉnh <x-heroicon-m-chevron-right class="size-4" />
                            </button>
                        @else
                            <a href="{{ route('staff.attendance', ['branch' => $branch->id, 'month' => $focus->start->format('Y-m'), 'open' => $focus->id]) }}"
                               class="inline-flex min-h-10 items-center gap-1 px-2 text-sm font-medium text-ivory-100/80 underline-offset-4 hover:text-white hover:underline">
                                Chi tiết ca, xin nghỉ, điều chỉnh <x-heroicon-m-chevron-right class="size-4" />
                            </a>
                        @endif
                    </div>
                </div>
                @if ($upcoming)
                    <a href="{{ route('staff.attendance', ['branch' => $branch->id, 'month' => $upcoming->start->format('Y-m'), 'open' => $upcoming->id]) }}"
                       class="flex items-center gap-3 border-t border-white/10 bg-black/10 px-5 py-3 text-sm hover:bg-black/20 sm:px-6">
                        <span class="font-semibold text-ember-300">Ca tiếp theo</span>
                        <span class="min-w-0 flex-1 truncate text-ivory-100/80">{{ vn_date($upcoming->start, true) }} · {{ $upcoming->template }} · <span class="tabular-nums">{{ $upcoming->start->format('H:i') }} → {{ $upcoming->end->format('H:i') }}</span></span>
                        <x-heroicon-m-chevron-right class="size-4 shrink-0" />
                    </a>
                @endif
            </section>
        @elseif (! $manage)
            <section class="flex items-center gap-4 rounded-2xl border border-dashed border-forest-900/20 bg-white p-5">
                <span class="grid size-12 shrink-0 place-items-center rounded-full bg-forest-50 text-forest-700"><x-heroicon-o-sun class="size-6" /></span>
                <div>
                    <h2 class="font-semibold">Bạn chưa có ca sắp tới</h2>
                    <p class="mt-0.5 text-sm text-forest-900/65">Khi quản lý công bố lịch, ca của bạn sẽ hiện ở đây để nhận ca bằng một chạm.</p>
                </div>
            </section>
        @endif

        @if ($swapNeedsAction)
            @include('staff.workforce-swaps')
        @endif

        {{-- Period --}}
        <div class="flex flex-wrap items-center gap-2" role="toolbar" aria-label="Chọn kỳ xem">
            <div class="flex items-center rounded-full bg-white p-0.5 ring-1 ring-forest-900/10">
                <a class="grid size-10 place-items-center rounded-full hover:bg-forest-50" href="{{ route('staff.attendance', ['branch' => $branch->id, 'month' => $previousMonth]) }}" aria-label="Tháng trước">
                    <x-heroicon-o-chevron-left class="size-4" />
                </a>
                <form action="{{ route('staff.attendance') }}" class="relative">
                    <input type="hidden" name="branch" value="{{ $branch->id }}">
                    <span class="flex h-10 items-center gap-1.5 px-2 text-sm font-semibold tabular-nums" aria-hidden="true"><x-heroicon-o-calendar class="size-4 text-forest-700" /> Tháng {{ $monthLabel }}</span>
                    <input type="month" name="month" value="{{ $month }}" required aria-label="Chọn tháng" onchange="this.form.submit()"
                           @click="$el.showPicker?.()" class="absolute inset-0 cursor-pointer opacity-0">
                </form>
                <a class="grid size-10 place-items-center rounded-full hover:bg-forest-50" href="{{ route('staff.attendance', ['branch' => $branch->id, 'month' => $nextMonth]) }}" aria-label="Tháng sau">
                    <x-heroicon-o-chevron-right class="size-4" />
                </a>
            </div>
            @if ($month !== $currentMonth || $day)
                <a class="btn btn-ghost btn-sm h-10" href="{{ route('staff.attendance', ['branch' => $branch->id]) }}">Tháng này</a>
            @endif
            @if ($manage)
                <form action="{{ route('staff.attendance') }}" class="flex items-center gap-2">
                    <input type="hidden" name="branch" value="{{ $branch->id }}">
                    <label class="text-sm font-medium text-forest-900/65" for="attendance-day">Xem ngày</label>
                    <input id="attendance-day" class="{{ $field }}" name="day" type="date" value="{{ $day }}" required onchange="this.form.submit()">
                </form>
            @endif
            @if ($day)
                <a href="{{ route('staff.attendance', ['branch' => $branch->id, 'month' => $month]) }}"
                   class="inline-flex h-10 items-center gap-1.5 rounded-full bg-forest-800 pr-3 pl-4 text-sm font-medium text-white" aria-label="Bỏ lọc ngày, xem cả tháng">
                    {{ $dayLabel }} <x-heroicon-o-x-mark class="size-4" />
                </a>
            @endif
        </div>

        {{-- Totals --}}
        <section class="overflow-hidden rounded-xl border border-forest-900/10 bg-white" aria-labelledby="workforce-overview">
            <div class="flex items-center justify-between gap-3 border-b border-forest-900/10 px-4 py-3">
                <h2 id="workforce-overview" class="font-semibold">{{ $manage ? 'Tổng quan bảng công' : 'Bảng công của bạn' }}</h2>
                <span class="text-sm text-forest-900/60">{{ $day ? $dayLabel : 'Tháng '.$monthLabel }}</span>
            </div>
            @php
                $late = $shifts->where('late', '>', 0);
                $totals = [
                    ['Số ca', number_format($shifts->whereNotNull('published_at')->count(), 0, ',', '.'), $shifts->whereNotNull('out')->count().' ca đã trả'],
                    ['Giờ công', vn_minutes((int) $shifts->sum('worked')), 'đã trừ giờ nghỉ không lương'],
                    ['Đi muộn', $late->isEmpty() ? '0' : vn_minutes((int) $late->sum('late')), $late->count().' lần'],
                    ['Tăng ca đã duyệt', vn_minutes((int) $shifts->sum('approvedOvertime')), null],
                ];
            @endphp
            <dl class="grid grid-cols-2 divide-forest-900/10 sm:grid-cols-4 sm:divide-x">
                @foreach ($totals as [$label, $value, $hint])
                    <div @class(['p-4', 'border-t border-forest-900/10 sm:border-t-0' => $loop->index >= 2, 'border-l border-forest-900/10 sm:border-l-0' => $loop->odd])>
                        <dt class="text-xs font-medium text-forest-900/60">{{ $label }}</dt>
                        <dd class="mt-1 text-lg font-bold tabular-nums sm:text-xl">{{ $value }}</dd>
                        @if ($hint)<dd class="text-xs text-forest-900/55">{{ $hint }}</dd>@endif
                    </div>
                @endforeach
            </dl>
        </section>

        @if (! $manage)
            {{-- Schedule: agenda on phones (and for a single day), month grid from lg up. --}}
            @php
                $upcomingDays = $calendarShifts->filter(fn ($list, $key) => $key >= $today);
                $pastDays = $calendarShifts->filter(fn ($list, $key) => $key < $today)->reverse();
                $hasTeam = $calendarShifts->flatten(1)->contains(fn ($shift) => ! $shift->mine);
            @endphp
            <section class="overflow-hidden rounded-xl border border-forest-900/10 bg-white" aria-labelledby="work-calendar-heading">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-forest-900/10 px-4 py-3">
                    <div>
                        <h2 id="work-calendar-heading" class="font-semibold">Lịch làm việc · {{ $day ? $dayLabel : $monthLabel }}</h2>
                        <p class="mt-1 flex items-center gap-3 text-xs text-forest-900/60">
                            <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-forest-800"></span>Ca của bạn</span>
                            <span x-show="team" class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-ivory-200"></span>Đồng nghiệp</span>
                        </p>
                    </div>
                    @if ($hasTeam)
                        <button type="button" role="switch" :aria-checked="team.toString()" @click="team = !team"
                                class="inline-flex min-h-10 items-center gap-2 rounded-full px-1 text-sm font-medium text-forest-900/75">
                            <x-heroicon-o-users class="size-4" /> Đồng nghiệp
                            <span :class="team ? 'bg-forest-700' : 'bg-forest-900/20'" class="relative h-6 w-10 rounded-full transition">
                                <span :class="team ? 'translate-x-4' : 'translate-x-0'" class="absolute top-0.5 left-0.5 size-5 rounded-full bg-white shadow transition"></span>
                            </span>
                        </button>
                    @endif
                </div>

                @if ($calendarShifts->isEmpty())
                    <div class="flex flex-col items-center gap-2 px-4 py-10 text-center text-sm text-forest-900/65">
                        <x-heroicon-o-calendar class="size-8 text-forest-900/30" />
                        Chi nhánh chưa có ca đã công bố trong khoảng thời gian đã chọn.
                    </div>
                @else
                    <div @class(['lg:hidden' => ! $day])>
                        @if ($day)
                            <ul class="divide-y divide-forest-900/10">
                                @foreach ($calendarShifts as $dateKey => $dayShifts)
                                    @include('staff.workforce-day')
                                @endforeach
                            </ul>
                        @else
                            @if ($upcomingDays->isNotEmpty())
                                <ul class="divide-y divide-forest-900/10">
                                    @foreach ($upcomingDays as $dateKey => $dayShifts)
                                        @include('staff.workforce-day')
                                    @endforeach
                                </ul>
                            @else
                                <p class="px-4 py-4 text-sm text-forest-900/65">Không còn ca nào trong tháng này.</p>
                            @endif
                            @if ($pastDays->isNotEmpty())
                                <details class="group border-t border-forest-900/10">
                                    <summary class="flex min-h-12 cursor-pointer list-none items-center gap-2 px-4 text-sm font-medium text-forest-900/70 hover:bg-forest-50 [&::-webkit-details-marker]:hidden">
                                        <x-heroicon-m-chevron-right class="size-4 transition group-open:rotate-90" /> Các ngày đã qua ({{ $pastDays->count() }})
                                    </summary>
                                    <ul class="divide-y divide-forest-900/10 border-t border-forest-900/10">
                                        @foreach ($pastDays as $dateKey => $dayShifts)
                                            @include('staff.workforce-day')
                                        @endforeach
                                    </ul>
                                </details>
                            @endif
                        @endif
                    </div>

                    @if (! $day)
                        <div class="hidden lg:block">
                            <div class="grid grid-cols-7 bg-forest-50/60 text-center text-xs font-semibold text-forest-900/65">
                                @foreach (['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'] as $weekday)<div class="py-2">{{ $weekday }}</div>@endforeach
                            </div>
                            <div class="grid grid-cols-7">
                                @foreach ($calendarDays as $date)
                                    @php
                                        $dateKey = $date->toDateString();
                                        $dayShifts = $calendarShifts->get($dateKey, collect());
                                    @endphp
                                    <div @class(['relative min-h-28 min-w-0 border-t border-r border-forest-900/10 p-1.5 [&:nth-child(7n)]:border-r-0',
                                        'bg-ivory-50 text-forest-900/45' => $date->format('Y-m') !== $month, 'bg-forest-50/50' => $dateKey === $today])>
                                        <time datetime="{{ $dateKey }}" @class(['inline-flex size-6 items-center justify-center rounded-full text-xs font-semibold', 'bg-forest-800 text-white' => $dateKey === $today]) @if ($dateKey === $today) aria-current="date" @endif>{{ $date->day }}</time>
                                        @if ($dayShifts->isNotEmpty())
                                            <button type="button" aria-haspopup="dialog" @click="openDay(@js($dateKey))"
                                                    class="mt-1 block w-full space-y-1 text-left text-xs after:absolute after:inset-0 after:rounded-sm hover:after:bg-forest-900/3">
                                                <span class="sr-only">Xem ca ngày {{ $date->format('d/m') }}</span>
                                                @foreach ($dayShifts as $calendarShift)
                                                    @php $isFocus = $calendarShift->mine && $focus && $focus->id === $calendarShift->id; @endphp
                                                    <span @if (! $calendarShift->mine) x-show="team" @endif
                                                          @class(['block truncate rounded-md px-1.5 py-1',
                                                              'bg-forest-800 text-white' => $calendarShift->mine,
                                                              'ring-2 ring-ember-400 ring-inset' => $isFocus,
                                                              'bg-ivory-100 text-forest-900/80' => ! $calendarShift->mine])>
                                                        @if ($calendarShift->mine && $calendarShift->tone !== 'neutral')
                                                            <span aria-hidden="true" @class(['mr-0.5 inline-block size-1.5 rounded-full align-middle', 'bg-ember-400' => $calendarShift->tone === 'warn', 'bg-emerald-300' => $calendarShift->tone === 'success'])></span>
                                                            <span class="sr-only">{{ $calendarShift->status }}</span>
                                                        @endif
                                                        <span class="font-semibold">{{ $calendarShift->mine ? $calendarShift->template : $calendarShift->employee }}</span>
                                                        <span class="block tabular-nums opacity-80">{{ $calendarShift->start->format('H:i') }}–{{ $calendarShift->end->format('H:i') }}@if (! $calendarShift->start->isSameDay($calendarShift->end)) +1 @endif</span>
                                                    </span>
                                                @endforeach
                                            </button>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                @endif
            </section>
        @endif

        @if ($manage)
            {{-- Decisions first: requests waiting for the manager. --}}
            <section class="overflow-hidden rounded-xl border border-forest-900/10 bg-white" aria-labelledby="pending-heading">
                <div class="flex items-center justify-between gap-3 border-b border-forest-900/10 px-4 py-3">
                    <h2 id="pending-heading" class="flex items-center gap-2 font-semibold"><x-heroicon-o-inbox class="size-5 text-forest-700" /> Yêu cầu chờ duyệt</h2>
                    <x-staff.badge :tone="$pendingRequests->isEmpty() ? 'neutral' : 'warn'">{{ $pendingRequests->count() }}</x-staff.badge>
                </div>
                @forelse ($pendingRequests as $entry)
                    @php [$item, $shift] = [$entry->request, $entry->shift]; @endphp
                    <article class="border-b border-forest-900/10 p-4 text-sm last:border-b-0">
                        <div class="flex items-start gap-3">
                            <span class="grid size-10 shrink-0 place-items-center rounded-full bg-forest-50 font-semibold text-forest-800" aria-hidden="true">{{ mb_substr($shift->employee, 0, 1) }}</span>
                            <div class="min-w-0 flex-1">
                                <p class="flex flex-wrap items-center gap-2">
                                    <span class="font-semibold">{{ $shift->employee }}</span>
                                    <x-staff.badge tone="warn">{{ $item->kind === 'overtime' ? 'Tăng ca '.vn_minutes((int) $item->overtime_minutes) : ($item->kind === 'leave' ? 'Xin nghỉ' : 'Điều chỉnh chấm công') }}</x-staff.badge>
                                </p>
                                <p class="mt-0.5 text-forest-900/65 tabular-nums">{{ vn_date($shift->start, true) }} · {{ $shift->template }} · {{ $shift->start->format('H:i') }} → {{ $shift->end->format('H:i') }}</p>
                                @if ($item->proposed_in)
                                    <dl class="mt-2 grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 rounded-lg bg-ivory-50 px-3 py-2 tabular-nums ring-1 ring-forest-900/8">
                                        <dt class="text-forest-900/60">Ghi nhận</dt>
                                        <dd>{{ $shift->clock_in_at ? CarbonImmutable::parse($shift->clock_in_at, 'UTC')->setTimezone($branch->timezone)->format('d/m H:i') : '—' }}
                                            → {{ $shift->clock_out_at ? CarbonImmutable::parse($shift->clock_out_at, 'UTC')->setTimezone($branch->timezone)->format('d/m H:i') : '—' }}</dd>
                                        <dt class="text-forest-900/60">Đề xuất</dt>
                                        <dd class="font-semibold">{{ CarbonImmutable::parse($item->proposed_in, 'UTC')->setTimezone($branch->timezone)->format('d/m H:i') }}
                                            → {{ CarbonImmutable::parse($item->proposed_out, 'UTC')->setTimezone($branch->timezone)->format('d/m H:i') }}</dd>
                                    </dl>
                                @endif
                                <p class="mt-2 break-words text-forest-900/80">“{{ $item->reason }}”</p>
                                @if ($item->kind === 'leave')
                                    <p class="mt-1 text-xs text-forest-900/55">Cần bố trí người làm thay? Duyệt tại Trang quản trị › Lịch làm việc.</p>
                                @endif
                                <form method="POST" action="{{ route('staff.attendance.change', ['action' => 'review', 'branch' => $branch->id, 'month' => $month]) }}" class="mt-3 grid grid-cols-2 gap-2 sm:flex">
                                    @csrf
                                    <input type="hidden" name="request_id" value="{{ $item->id }}">
                                    <button class="btn btn-primary h-11" name="approved" value="1"><x-heroicon-o-check class="size-4" /> Duyệt</button>
                                    <button class="btn btn-secondary h-11" name="approved" value="0"><x-heroicon-o-x-mark class="size-4" /> Từ chối</button>
                                </form>
                            </div>
                        </div>
                    </article>
                @empty
                    <p class="flex items-center gap-2 px-4 py-4 text-sm text-forest-900/65"><x-heroicon-o-check-circle class="size-5 text-forest-600" /> Không có yêu cầu nào đang chờ trong kỳ này.</p>
                @endforelse
            </section>
        @endif

        @if ($swaps->isNotEmpty() && ! $swapNeedsAction)
            @include('staff.workforce-swaps')
        @endif

        @if ($manage)
            <section class="space-y-3" aria-label="Danh sách ca">
                <h2 class="text-lg font-semibold">{{ $day ? 'Lịch ca ngày '.$dayLabel : 'Lịch ca tháng '.$monthLabel }}</h2>
                @php
                    $roster = $shifts->groupBy(fn ($shift) => $shift->start->toDateString());
                    $rosterPast = $day ? collect() : $roster->filter(fn ($list, $key) => $key < $today);
                @endphp
                @if ($rosterPast->isNotEmpty())
                    <details class="group rounded-xl border border-forest-900/10 bg-white">
                        <summary class="flex min-h-12 cursor-pointer list-none items-center gap-2 px-4 text-sm font-medium text-forest-900/70 hover:bg-forest-50 [&::-webkit-details-marker]:hidden">
                            <x-heroicon-m-chevron-right class="size-4 transition group-open:rotate-90" />
                            Các ngày đã qua ({{ $rosterPast->count() }} ngày · {{ $rosterPast->flatten(1)->count() }} ca)
                        </summary>
                        <div class="space-y-4 border-t border-forest-900/10 p-4">
                            @foreach ($rosterPast as $dateKey => $dayList)
                                <div>
                                    <h3 class="text-sm font-semibold">{{ vn_date($dayList->first()->start) }} <span class="font-normal text-forest-900/55">· {{ $dayList->count() }} ca</span></h3>
                                    <div class="mt-2 grid gap-3 md:grid-cols-2">
                                        @foreach ($dayList as $shift)
                                            @include('staff.workforce-shift')
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </details>
                @endif
                @forelse ($roster->diffKeys($rosterPast) as $dateKey => $dayList)
                    <div>
                        <h3 class="sticky top-0 z-[1] -mx-4 flex items-center gap-2 bg-ivory-50/95 px-4 py-2 text-sm font-semibold backdrop-blur lg:-mx-6 lg:px-6">
                            {{ vn_date($dayList->first()->start) }}
                            @if ($dateKey === $today)<x-staff.badge tone="dark">Hôm nay</x-staff.badge>@endif
                            <span class="font-normal text-forest-900/55">· {{ $dayList->count() }} ca</span>
                        </h3>
                        <div class="mt-1 grid gap-3 md:grid-cols-2">
                            @foreach ($dayList as $shift)
                                @include('staff.workforce-shift')
                            @endforeach
                        </div>
                    </div>
                @empty
                    <p class="rounded-xl border border-dashed border-forest-900/20 bg-white p-6 text-center text-sm text-forest-900/65">Chưa có ca làm trong khoảng thời gian đã chọn.</p>
                @endforelse
            </section>

            <details class="group overflow-hidden rounded-xl border border-forest-900/10 bg-white">
                <summary class="flex min-h-12 cursor-pointer list-none items-center gap-3 px-4 font-semibold hover:bg-forest-50 [&::-webkit-details-marker]:hidden">
                    <x-heroicon-o-device-phone-mobile class="size-5 text-forest-700" />
                    <span class="flex-1">Lịch sử thiết bị chấm công</span>
                    @php $changed = $punchHistory->filter(fn ($entry) => $entry->properties['device_changed'] ?? false)->count(); @endphp
                    @if ($changed)<x-staff.badge tone="warn">{{ $changed }} lần đổi trình duyệt</x-staff.badge>@endif
                    <x-heroicon-m-chevron-right class="size-4 text-forest-900/45 transition group-open:rotate-90" />
                </summary>
                <p class="border-t border-forest-900/10 px-4 py-2 text-xs text-forest-900/60">Tối đa 50 lượt gần nhất trong kỳ đang xem. Đổi trình duyệt cũng có thể do xóa cookie hoặc dùng chế độ riêng tư.</p>
                <ul class="divide-y divide-forest-900/10">
                    @forelse ($punchHistory as $entry)
                        <li class="px-4 py-3 text-sm">
                            <p class="flex flex-wrap items-center gap-2">
                                <span class="font-semibold">{{ $entry->user?->name ?? 'Nhân viên' }}</span>
                                <x-staff.badge :tone="$entry->action === 'workforce.clock_in' ? 'success' : 'neutral'">{{ $entry->action === 'workforce.clock_in' ? 'Nhận ca' : 'Trả ca' }}</x-staff.badge>
                                <span class="tabular-nums text-forest-900/65">{{ $entry->created_at->copy()->setTimezone($branch->timezone)->format('d/m H:i') }}</span>
                                @if ($entry->properties['device_changed'] ?? false)<x-staff.badge tone="warn">Trình duyệt khác lần trước</x-staff.badge>@endif
                            </p>
                            <p class="mt-1 text-xs text-forest-900/60">
                                Ca #{{ $entry->properties['shift_id'] ?? '—' }} · IP {{ $entry->properties['browser_ip'] ?? $entry->ip_address ?? '—' }} · Mã trình duyệt {{ substr($entry->properties['device'] ?? '—', 0, 12) }}
                                @if (isset($entry->properties['gps_checked'])) · {{ $entry->properties['gps_checked'] ? 'GPS đã xác minh' : 'GPS tắt tại thời điểm chấm công' }}@endif
                            </p>
                            <p class="mt-0.5 break-all text-xs text-forest-900/50">{{ ($entry->properties['browser_agent'] ?? $entry->user_agent) ?: 'Chưa ghi nhận thông tin trình duyệt' }}</p>
                        </li>
                    @empty
                        <li class="px-4 py-3 text-sm text-forest-900/65">Chưa có lượt chấm công trong khoảng đã chọn.</li>
                    @endforelse
                </ul>
            </details>

            @if ($verificationFailures->isNotEmpty())
                <details class="group overflow-hidden rounded-xl border border-forest-900/10 bg-white">
                    <summary class="flex min-h-12 cursor-pointer list-none items-center gap-3 px-4 font-semibold hover:bg-forest-50 [&::-webkit-details-marker]:hidden">
                        <x-heroicon-o-exclamation-triangle class="size-5 text-ember-600" />
                        <span class="flex-1">Lần xác minh chưa đạt gần đây</span>
                        <x-staff.badge tone="warn">{{ $verificationFailures->count() }}</x-staff.badge>
                        <x-heroicon-m-chevron-right class="size-4 text-forest-900/45 transition group-open:rotate-90" />
                    </summary>
                    <ul class="divide-y divide-forest-900/10 border-t border-forest-900/10 text-sm">
                        @foreach ($verificationFailures as $failure)
                            <li class="px-4 py-2.5"><span class="tabular-nums text-forest-900/60">{{ $failure->created_at->copy()->setTimezone($branch->timezone)->format('d/m H:i') }}</span>
                                · {{ $failure->user?->name ?? 'Nhân viên' }} · Ca #{{ $failure->properties['shift_id'] }} · {{ $failure->properties['reason'] }}</li>
                        @endforeach
                    </ul>
                </details>
            @endif
        @elseif ($calendarShifts->isNotEmpty())
            {{-- Shift sheet: slides up from the bottom on phones, centred dialog on larger screens. --}}
            <dialog x-ref="shiftDialog" aria-labelledby="workforce-dialog-title" @click.self="closeDay()"
                    class="mx-0 mt-auto mb-0 max-h-[92dvh] w-full max-w-none overflow-y-auto overscroll-contain rounded-t-2xl bg-ivory-50 p-0 text-forest-900 shadow-lift backdrop:bg-forest-950/55 sm:m-auto sm:max-w-lg sm:rounded-2xl">
                <header class="sticky top-0 z-10 border-b border-forest-900/10 bg-ivory-50/95 px-4 pt-2 pb-3 backdrop-blur sm:pt-3">
                    <span class="mx-auto mb-2 block h-1 w-10 rounded-full bg-forest-900/20 sm:hidden" aria-hidden="true"></span>
                    <div class="flex items-center justify-between gap-3">
                        <h2 id="workforce-dialog-title" class="text-lg font-semibold">Chi tiết ca làm</h2>
                        <button type="button" class="grid size-10 place-items-center rounded-full hover:bg-forest-900/5" @click="closeDay()" aria-label="Đóng" autofocus>
                            <x-heroicon-o-x-mark class="size-5" />
                        </button>
                    </div>
                </header>
                <div class="space-y-3 p-4 pb-[max(1rem,env(safe-area-inset-bottom))]">
                    <div x-show="error" x-cloak role="alert" class="rounded-xl bg-red-50 px-3 py-2.5 text-sm text-red-800 ring-1 ring-red-200" x-text="error"></div>
                    @if ($errors->any())
                        <ul class="space-y-1 rounded-xl bg-red-50 px-3 py-2.5 text-sm text-red-800 ring-1 ring-red-200" role="alert">
                            @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                        </ul>
                    @endif
                    @foreach ($calendarShifts as $dateKey => $dayShifts)
                        <template x-if="selectedDate === @js($dateKey)">
                            <section class="space-y-3">
                                <h3 class="text-sm font-semibold text-forest-900/70">{{ vn_date($dayShifts->first()->start) }}</h3>
                                @foreach ($dayShifts->where('mine', true) as $shift)
                                    @include('staff.workforce-shift')
                                @endforeach
                                @if ($dayShifts->where('mine', false)->isNotEmpty())
                                    <div class="rounded-xl bg-white p-4 ring-1 ring-forest-900/10">
                                        <h4 class="flex items-center gap-2 text-sm font-semibold"><x-heroicon-o-users class="size-4 text-forest-700" /> Đồng nghiệp cùng ngày</h4>
                                        <ul class="mt-2 space-y-2">
                                            @foreach ($dayShifts->where('mine', false) as $shift)
                                                <li class="flex items-center gap-2.5 text-sm">
                                                    <span class="grid size-8 shrink-0 place-items-center rounded-full bg-ivory-200 text-xs font-semibold" aria-hidden="true">{{ mb_substr($shift->employee, 0, 1) }}</span>
                                                    <span class="min-w-0 flex-1"><span class="block truncate font-medium">{{ $shift->employee }}</span><span class="block truncate text-xs text-forest-900/60">{{ $shift->template }}</span></span>
                                                    <span class="shrink-0 text-xs tabular-nums">{{ $shift->start->format('d/m H:i') }} → {{ $shift->end->format('H:i') }}</span>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif
                            </section>
                        </template>
                    @endforeach
                </div>
            </dialog>
        @endif
    </div>
</x-layouts.staff>
