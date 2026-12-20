{{-- Shift swap proposals: what needs a reply or a decision first, then the history. --}}
@php
    $actionable = fn ($swap) => $swap->reviewer_id === null && ($manage ? (bool) $swap->accepted : ($swap->accepted === null && (int) $swap->recipient_id === auth()->id()));
    $open = $swaps->filter($actionable);
    $local = fn (string $value) => \Carbon\CarbonImmutable::parse($value, 'UTC')->setTimezone($branch->timezone);
@endphp
<section class="overflow-hidden rounded-xl border border-forest-900/10 bg-white" aria-labelledby="swap-heading">
    <div class="flex items-center justify-between gap-3 border-b border-forest-900/10 px-4 py-3">
        <h2 id="swap-heading" class="flex items-center gap-2 font-semibold"><x-heroicon-o-arrows-right-left class="size-5 text-forest-700" /> Đề nghị đổi ca</h2>
        @if ($open->isNotEmpty())<x-staff.badge tone="warn">{{ $open->count() }} cần {{ $manage ? 'duyệt' : 'phản hồi' }}</x-staff.badge>@endif
    </div>
    <ul class="divide-y divide-forest-900/10">
        @foreach ($swaps->sortByDesc($actionable) as $swap)
            @php
                [$label, $tone] = match (true) {
                    $swap->reviewer_id !== null => $swap->approved ? ['Đã đổi ca', 'success'] : ['Quản lý từ chối', 'neutral'],
                    $swap->accepted === null => ['Chờ đồng nghiệp phản hồi', 'warn'],
                    (bool) $swap->accepted => ['Chờ quản lý duyệt', 'warn'],
                    default => ['Đồng nghiệp từ chối', 'neutral'],
                };
            @endphp
            <li @class(['p-4 text-sm', 'bg-ember-500/5' => $actionable($swap)])>
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <p class="font-semibold">{{ $swap->from_name }} <span class="text-forest-900/40">⇄</span> {{ $swap->to_name }}</p>
                    <x-staff.badge :tone="$tone">{{ $label }}</x-staff.badge>
                </div>
                <div class="mt-2 grid grid-cols-[1fr_auto_1fr] items-center gap-2 rounded-lg bg-ivory-50 p-2.5 text-center tabular-nums ring-1 ring-forest-900/8">
                    <span><span class="block text-xs text-forest-900/55">{{ $swap->from_name }}</span>{{ $local($swap->from_start)->format('d/m H:i') }}</span>
                    <x-heroicon-o-arrows-right-left class="size-4 text-forest-900/40" />
                    <span><span class="block text-xs text-forest-900/55">{{ $swap->to_name }}</span>{{ $local($swap->to_start)->format('d/m H:i') }}</span>
                </div>
                <p class="mt-2 break-words text-forest-900/75">{{ $swap->reason }}</p>
                @if ($actionable($swap) || ($manage && $swap->reviewer_id === null))
                    <form method="POST" action="{{ route('staff.attendance.change', ['action' => $manage ? 'swap-review' : 'swap-reply', 'branch' => $branch->id, 'month' => $month]) }}" class="mt-3 grid grid-cols-2 gap-2 sm:flex">
                        @csrf
                        <input type="hidden" name="swap_id" value="{{ $swap->id }}">
                        @if ($manage && ! $swap->accepted)
                            <p class="flex items-center text-xs text-forest-900/60">Duyệt được sau khi {{ $swap->to_name }} đồng ý.</p>
                        @else
                            <button class="btn btn-primary h-11" name="approved" value="1">
                                <x-heroicon-o-check class="size-4" /> {{ $manage ? 'Duyệt đổi ca' : 'Đồng ý đổi' }}
                            </button>
                        @endif
                        <button class="btn btn-secondary h-11" name="approved" value="0"><x-heroicon-o-x-mark class="size-4" /> Từ chối</button>
                    </form>
                @endif
            </li>
        @endforeach
    </ul>
</section>
