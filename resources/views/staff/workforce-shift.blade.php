{{-- One shift with its timesheet figures. Staff: shift sheet (punch, requests, swap). Manager: roster card. --}}
@php
    $overnight = ! $shift->start->isSameDay($shift->end);
    $tone = match (true) {
        $shift->tone === 'warn' => 'warn',
        $shift->tone === 'success' => 'dark',
        $shift->out !== null || $shift->adjusted => 'success',
        default => 'neutral',
    };
    $pending = $shift->requests->first(fn ($item) => $item->reviewer_id === null);
    $field = 'h-11 w-full rounded-lg border-0 bg-white px-3 text-base ring-1 ring-forest-900/15 focus:ring-2 focus:ring-forest-700/40 sm:text-sm';
    $kinds = ['leave' => 'Xin nghỉ', 'overtime' => 'Duyệt tăng ca', 'correction' => 'Điều chỉnh giờ'];
@endphp
<article class="overflow-hidden rounded-xl border border-forest-900/10 bg-white">
    <div class="flex items-start gap-3 p-4">
        @if ($manage)
            <span class="grid size-10 shrink-0 place-items-center rounded-full bg-forest-50 font-semibold text-forest-800" aria-hidden="true">{{ mb_substr($shift->employee, 0, 1) }}</span>
        @endif
        <div class="min-w-0 flex-1">
            <h4 class="font-semibold break-words">{{ $manage ? $shift->employee : $shift->template }}</h4>
            <p class="mt-0.5 text-sm text-forest-900/65 tabular-nums">
                @if ($manage){{ $shift->template }} · @endif
                {{ $shift->start->format('H:i') }} → {{ $shift->end->format('H:i') }}
                @if ($overnight)<span class="text-xs" title="Kết thúc ngày {{ $shift->end->format('d/m') }}">(+1 ngày)</span>@endif
            </p>
        </div>
        <x-staff.badge :tone="$tone" class="shrink-0">
            @if ($tone === 'dark')<span class="mr-1.5 size-1.5 animate-pulse rounded-full bg-emerald-300" aria-hidden="true"></span>@endif
            {{ $shift->status }}
        </x-staff.badge>
    </div>

    @if ($shift->published_at && ! $shift->leave)
        <dl class="grid grid-cols-2 divide-x divide-forest-900/10 border-t border-forest-900/10 text-center">
            <div class="px-3 py-2.5">
                <dt class="text-xs text-forest-900/60">Nhận ca</dt>
                <dd class="mt-0.5 text-lg font-semibold tabular-nums">{{ $shift->in?->format('H:i') ?? '—' }}</dd>
            </div>
            <div class="px-3 py-2.5">
                <dt class="text-xs text-forest-900/60">Trả ca</dt>
                <dd class="mt-0.5 text-lg font-semibold tabular-nums">{{ $shift->out?->format('H:i') ?? '—' }}</dd>
            </div>
        </dl>
        @php
            $chips = array_filter([
                [$shift->out ? vn_minutes($shift->worked).' công' : null, 'bg-forest-50 text-forest-800'],
                [$shift->late > 0 ? 'Muộn '.vn_minutes($shift->late) : null, 'bg-ember-500/12 text-ember-600'],
                [! $shift->in && $shift->published_at && now()->gt($shift->start->addMinutes($shift->grace_minutes)) && now()->lt($shift->end)
                    ? 'Chưa nhận ca, đã trễ '.vn_minutes((int) $shift->start->diffInMinutes(now())) : null, 'bg-red-50 text-red-700'],
                [$shift->earlyLeave > 0 ? 'Về sớm '.vn_minutes($shift->earlyLeave) : null, 'bg-ember-500/12 text-ember-600'],
                [$shift->overtime > 0 ? vn_minutes($shift->overtime).' sau ca' : null, 'bg-ivory-100'],
                [$shift->approvedOvertime > 0 ? 'Tăng ca đã duyệt '.vn_minutes($shift->approvedOvertime) : null, 'bg-forest-800 text-white'],
            ], fn ($chip) => $chip[0] !== null);
        @endphp
        @if ($chips !== [])
            <ul class="flex flex-wrap gap-1.5 border-t border-forest-900/10 px-4 py-3 text-xs" aria-label="Số liệu chấm công">
                @foreach ($chips as [$text, $classes])<li class="rounded-full px-2.5 py-1 font-medium {{ $classes }}">{{ $text }}</li>@endforeach
            </ul>
        @endif
    @endif

    @if (! $manage && ($shift->canIn || $shift->canOut))
        <div class="border-t border-forest-900/10 p-4">
            @include('staff.workforce-punch', ['from' => 'sheet', 'onDark' => false])
        </div>
    @endif

    @if ($shift->requests->isNotEmpty())
        <ul class="space-y-2 border-t border-forest-900/10 p-4">
            @foreach ($shift->requests as $item)
                <li class="rounded-lg bg-ivory-50 p-3 text-sm ring-1 ring-forest-900/8">
                    <p class="flex flex-wrap items-center justify-between gap-2">
                        <span class="font-semibold">{{ $item->kind === 'overtime' ? 'Duyệt '.$item->overtime_minutes.' phút tăng ca' : ($item->kind === 'leave' ? 'Xin nghỉ' : 'Điều chỉnh chấm công') }}</span>
                        <x-staff.badge :tone="$item->reviewer_id === null ? 'warn' : ($item->approved ? 'success' : 'neutral')">
                            {{ $item->reviewer_id === null ? 'Chờ duyệt' : ($item->approved ? 'Đã duyệt' : 'Đã từ chối') }}
                        </x-staff.badge>
                    </p>
                    @if ($item->proposed_in)
                        <p class="mt-1 tabular-nums text-forest-900/75">Đề xuất {{ Carbon\CarbonImmutable::parse($item->proposed_in, 'UTC')->setTimezone($branch->timezone)->format('d/m H:i') }}
                            → {{ Carbon\CarbonImmutable::parse($item->proposed_out, 'UTC')->setTimezone($branch->timezone)->format('d/m H:i') }}</p>
                    @endif
                    <p class="mt-1 break-words text-forest-900/75">{{ $item->reason }}</p>
                </li>
            @endforeach
        </ul>
    @endif

    @if (! $manage)
        @php
            $canRequest = ! $shift->leave && $pending === null;
            $canSwap = $shift->start->isFuture() && $shift->requests->isEmpty() && ! $shift->in;
        @endphp
        @if ($canRequest || $canSwap)
            <div class="divide-y divide-forest-900/10 border-t border-forest-900/10">
                @if ($canRequest)
                    <details class="group" x-data="{ kind: @js($shift->start->isFuture() ? 'leave' : 'correction') }">
                        <summary class="flex min-h-12 cursor-pointer list-none items-center gap-3 px-4 text-sm font-medium hover:bg-forest-50 [&::-webkit-details-marker]:hidden">
                            <x-heroicon-o-document-check class="size-5 text-forest-700" />
                            <span class="flex-1">Gửi yêu cầu cho quản lý</span>
                            <x-heroicon-m-chevron-right class="size-4 text-forest-900/45 transition group-open:rotate-90" />
                        </summary>
                        <form method="POST" action="{{ route('staff.attendance.change', ['action' => 'request', 'branch' => $branch->id, 'month' => $month]) }}" class="grid gap-3 px-4 pb-4">
                            @csrf
                            <input type="hidden" name="shift_id" value="{{ $shift->id }}">
                            <fieldset>
                                <legend class="mb-1.5 text-xs font-medium text-forest-900/70">Loại yêu cầu</legend>
                                <div class="grid grid-cols-2 gap-1 rounded-lg bg-ivory-100 p-1 text-sm sm:grid-cols-3">
                                    @foreach ($kinds as $value => $label)
                                        @continue($value === 'overtime' && $shift->overtime <= 0)
                                        <label class="cursor-pointer">
                                            <input class="peer sr-only" type="radio" name="kind" value="{{ $value }}" x-model="kind">
                                            <span class="flex h-10 items-center justify-center rounded-md px-2 text-center font-medium text-forest-900/70 peer-checked:bg-white peer-checked:text-forest-900 peer-checked:shadow-sm peer-focus-visible:ring-2 peer-focus-visible:ring-ember-500">{{ $label }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </fieldset>
                            <label x-show="kind === 'overtime'" x-cloak class="grid gap-1.5 text-xs font-medium text-forest-900/70">Số phút tăng ca (tối đa {{ max(1, $shift->overtime) }})
                                <input class="{{ $field }}" type="number" inputmode="numeric" name="overtime_minutes" min="1" max="{{ max(1, $shift->overtime) }}"
                                       value="{{ $shift->overtime > 0 ? $shift->overtime : '' }}" :required="kind === 'overtime'" :disabled="kind !== 'overtime'">
                            </label>
                            <div x-show="kind === 'correction'" class="grid gap-3 sm:grid-cols-2">
                                <label class="grid gap-1.5 text-xs font-medium text-forest-900/70">Giờ nhận thực tế
                                    <input type="datetime-local" class="{{ $field }}" name="proposed_in" value="{{ ($shift->in ?? $shift->start)->format('Y-m-d\TH:i') }}"
                                           :required="kind === 'correction'" :disabled="kind !== 'correction'">
                                </label>
                                <label class="grid gap-1.5 text-xs font-medium text-forest-900/70">Giờ trả thực tế
                                    <input type="datetime-local" class="{{ $field }}" name="proposed_out" value="{{ ($shift->out ?? $shift->end)->format('Y-m-d\TH:i') }}"
                                           :required="kind === 'correction'" :disabled="kind !== 'correction'">
                                </label>
                            </div>
                            <p x-show="kind === 'leave'" class="rounded-lg bg-ivory-100 px-3 py-2 text-xs text-forest-900/70">Chỉ duyệt được trước giờ bắt đầu ca. Quản lý có thể bố trí người làm thay.</p>
                            <label class="grid gap-1.5 text-xs font-medium text-forest-900/70">Lý do
                                <textarea class="{{ $field }} h-auto min-h-20 py-2" name="reason" maxlength="1000" rows="3" required placeholder="Ví dụ: quên trả ca do bàn giao khách muộn"></textarea>
                            </label>
                            <button class="btn btn-primary h-11 w-full sm:w-auto sm:justify-self-start">Gửi yêu cầu</button>
                        </form>
                    </details>
                @endif
                @if ($canSwap)
                    <details class="group">
                        <summary class="flex min-h-12 cursor-pointer list-none items-center gap-3 px-4 text-sm font-medium hover:bg-forest-50 [&::-webkit-details-marker]:hidden">
                            <x-heroicon-o-arrows-right-left class="size-5 text-forest-700" />
                            <span class="flex-1">Đổi ca với đồng nghiệp</span>
                            <x-heroicon-m-chevron-right class="size-4 text-forest-900/45 transition group-open:rotate-90" />
                        </summary>
                        <div class="grid gap-3 px-4 pb-4">
                            <ol class="grid gap-1 text-xs text-forest-900/70">
                                <li>1. Gửi mã ca của bạn cho đồng nghiệp, hoặc nhập mã ca của họ bên dưới.</li>
                                <li>2. Đồng nghiệp đồng ý, sau đó quản lý duyệt thì lịch mới có hiệu lực.</li>
                            </ol>
                            <div class="flex items-center gap-2 rounded-lg bg-ivory-100 p-2 pl-3">
                                <span class="min-w-0 flex-1">
                                    <span class="block text-xs text-forest-900/60">Mã ca của bạn</span>
                                    <code class="block truncate font-mono text-sm font-semibold tracking-wide">{{ $shift->swap_code }}</code>
                                </span>
                                <button type="button" class="btn btn-secondary btn-sm h-10" @click="copy(@js($shift->swap_code))">
                                    <x-heroicon-o-clipboard-document class="size-4" /><span x-text="copied ? 'Đã chép' : 'Sao chép'">Sao chép</span>
                                </button>
                            </div>
                            <form method="POST" action="{{ route('staff.attendance.change', ['action' => 'swap', 'branch' => $branch->id, 'month' => $month]) }}" class="grid gap-3">
                                @csrf
                                <input type="hidden" name="shift_id" value="{{ $shift->id }}">
                                <label class="grid gap-1.5 text-xs font-medium text-forest-900/70">Mã ca đồng nghiệp chia sẻ
                                    <input name="swap_code" class="{{ $field }} font-mono" minlength="20" maxlength="20" required autocomplete="off" autocapitalize="off" spellcheck="false">
                                </label>
                                <label class="grid gap-1.5 text-xs font-medium text-forest-900/70">Lý do
                                    <textarea name="reason" class="{{ $field }} h-auto min-h-20 py-2" maxlength="1000" rows="2" required></textarea>
                                </label>
                                <button class="btn btn-secondary h-11 w-full sm:w-auto sm:justify-self-start">Gửi đề nghị đổi ca</button>
                            </form>
                        </div>
                    </details>
                @endif
            </div>
        @endif
    @endif
</article>
