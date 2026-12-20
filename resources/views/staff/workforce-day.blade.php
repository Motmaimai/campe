{{-- One day of the staff agenda (phones, and the single-day view). Expects $dateKey, $dayShifts. --}}
@php
    $date = \Carbon\CarbonImmutable::parse($dateKey);
    $mineToday = $dayShifts->where('mine', true);
    $team = $dayShifts->where('mine', false);
@endphp
<li @if ($dayShifts->where('mine', true)->isEmpty()) x-show="team" @endif @class(['px-4 py-3', 'bg-forest-50/40' => $dateKey === $today])>
    <h3 class="mb-2 flex items-center gap-2 text-xs font-semibold text-forest-900/65">
        <time datetime="{{ $dateKey }}">{{ vn_date($date, true) }}</time>
        @if ($dateKey === $today)<x-staff.badge tone="dark">Hôm nay</x-staff.badge>@endif
        @if ($mineToday->isEmpty())<span class="font-normal">· Bạn nghỉ</span>@endif
    </h3>
    <ul class="space-y-2">
        @foreach ($mineToday as $calendarShift)
            @php
                $isFocus = $focusShift && $focusShift->id === $calendarShift->id;
                $tone = match (true) {
                    $calendarShift->tone === 'warn' => 'warn',
                    $calendarShift->tone === 'success' => 'dark',
                    $calendarShift->out !== null || $calendarShift->adjusted => 'success',
                    default => 'neutral',
                };
            @endphp
            <li>
                <button type="button" aria-haspopup="dialog" @click="openDay(@js($dateKey))"
                        @class(['flex w-full items-center gap-3 rounded-xl bg-white p-3 text-left shadow-soft ring-1 transition hover:ring-forest-700/40',
                            'ring-ember-400 ring-2' => $isFocus, 'ring-forest-900/10' => ! $isFocus])>
                    <span @class(['w-1 self-stretch rounded-full', 'bg-ember-500' => $isFocus, 'bg-forest-700' => ! $isFocus]) aria-hidden="true"></span>
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold break-words">{{ $calendarShift->template }}</span>
                        <span class="block text-sm tabular-nums">{{ $calendarShift->start->format('H:i') }}–{{ $calendarShift->end->format('H:i') }}@if (! $calendarShift->start->isSameDay($calendarShift->end)) <span class="text-xs text-forest-900/55" title="Kết thúc ngày hôm sau">+1</span>@endif</span>
                        @if ($calendarShift->in || $calendarShift->start->isPast())
                            <span class="mt-0.5 block text-xs text-forest-900/60 tabular-nums">Nhận {{ $calendarShift->in?->format('H:i') ?? '—' }} · Trả {{ $calendarShift->out?->format('H:i') ?? '—' }}@if ($calendarShift->out) · {{ vn_minutes($calendarShift->worked) }} công @endif</span>
                        @endif
                        @if ($calendarShift->requests->where('kind', 'correction')->whereNull('reviewer_id')->isNotEmpty())
                            <span class="mt-0.5 block text-xs font-medium text-ember-600">Điều chỉnh chờ duyệt</span>
                        @elseif ($calendarShift->requests->whereNull('reviewer_id')->isNotEmpty())
                            <span class="mt-0.5 block text-xs font-medium text-ember-600">Có yêu cầu chờ duyệt</span>
                        @endif
                    </span>
                    <span class="flex shrink-0 flex-col items-end gap-1.5">
                        <x-staff.badge :tone="$tone">{{ $calendarShift->status }}</x-staff.badge>
                        <x-heroicon-m-chevron-right class="size-4 text-forest-900/40" />
                    </span>
                </button>
            </li>
        @endforeach
        @foreach ($team as $colleague)
            <li x-show="team" class="flex items-center gap-2.5 px-1 text-sm text-forest-900/75">
                <span class="grid size-7 shrink-0 place-items-center rounded-full bg-ivory-200 text-xs font-semibold" aria-hidden="true">{{ mb_substr($colleague->employee, 0, 1) }}</span>
                <span class="min-w-0 flex-1 truncate"><span class="font-medium text-forest-900">{{ $colleague->employee }}</span> · {{ $colleague->template }}</span>
                <span class="shrink-0 text-xs tabular-nums">{{ $colleague->start->format('H:i') }}–{{ $colleague->end->format('H:i') }}</span>
            </li>
        @endforeach
    </ul>
</li>
