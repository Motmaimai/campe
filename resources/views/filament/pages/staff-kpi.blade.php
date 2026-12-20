@php
    use App\Enums\Staff\KpiMetric;
    use App\Enums\Staff\KpiScorecardStatus;
@endphp
<x-filament-panels::page>
    <x-filament::section icon="heroicon-o-map-pin">
        <x-slot name="heading">Chi nhánh</x-slot>
        @if ($branch)
            <x-slot name="afterHeader">{{ $this->settingsAction }}</x-slot>
        @endif
        <x-filament.branch-picker :options="$branches" model="branchId" :value="$branchId" :locked="count($branches) === 1 && (bool) $branch" />
    </x-filament::section>

    @if ($branch)
        <x-filament::section icon="heroicon-o-calendar">
            <x-slot name="heading">Tháng {{ $periodLabel }}</x-slot>
            <x-slot name="description">
                {{ $isCurrent ? 'Tháng đang diễn ra: điểm tạm tính, cập nhật theo dữ liệu thực tế.' : ($finalized ? 'Đã chốt. Điểm được lưu cố định.' : 'Tháng đã kết thúc, chờ chốt.') }}
            </x-slot>
            <x-slot name="afterHeader">
                <x-filament::button size="sm" color="gray" icon="heroicon-m-chevron-left" wire:click="shiftMonth(-1)">Tháng trước</x-filament::button>
                @unless ($isCurrent)
                    <x-filament::button size="sm" color="gray" icon="heroicon-m-chevron-right" icon-position="after" wire:click="shiftMonth(1)">Tháng sau</x-filament::button>
                @endunless
                @unless ($finalized || $isCurrent)
                    {{ $this->finalizeAction }}
                @endunless
            </x-slot>

            <div class="grid gap-3 sm:grid-cols-4">
                <div class="rounded-xl bg-gray-50 p-4 dark:bg-white/5">
                    <p class="text-sm text-gray-500">Nhân viên</p>
                    <p class="text-2xl font-bold">{{ $rows->count() }}</p>
                </div>
                <div class="rounded-xl bg-gray-50 p-4 dark:bg-white/5">
                    <p class="text-sm text-gray-500">Điểm trung bình</p>
                    <p class="text-2xl font-bold">{{ $average === null ? '—' : number_format($average, 1, ',', '') }}</p>
                </div>
                <div class="rounded-xl bg-gray-50 p-4 dark:bg-white/5">
                    <p class="text-sm text-gray-500">Chưa chấm điểm quản lý</p>
                    <p @class(['text-2xl font-bold', 'text-warning-600' => $unrated > 0])>{{ $unrated }}</p>
                </div>
                <div class="rounded-xl bg-gray-50 p-4 dark:bg-white/5">
                    <p class="text-sm text-gray-500">Xếp loại</p>
                    <p class="mt-1 flex flex-wrap gap-1">
                        @foreach (\App\Enums\Staff\KpiGrade::cases() as $g)
                            @php $n = $rows->filter(fn ($r) => $r['grade'] === $g)->count(); @endphp
                            <x-filament::badge :color="$n ? $g->getColor() : 'gray'">{{ $g->value }}: {{ $n }}</x-filament::badge>
                        @endforeach
                    </p>
                </div>
            </div>

            <div class="mt-5 overflow-x-auto rounded-xl ring-1 ring-gray-950/5 dark:ring-white/10">
                <table class="w-full min-w-[56rem] divide-y divide-gray-200 text-sm dark:divide-white/5">
                    <thead class="bg-gray-50 dark:bg-white/5">
                        <tr class="text-left text-xs font-semibold text-gray-500">
                            <th class="px-3 py-2.5">Nhân viên</th>
                            @foreach (KpiMetric::cases() as $metric)
                                <th class="px-3 py-2.5 text-right" title="{{ $metric->description() }}">{{ $metric->getLabel() }}<br><span class="font-normal">{{ $policy['weights'][$metric->value] }}%</span></th>
                            @endforeach
                            <th class="px-3 py-2.5 text-right">Tổng</th>
                            <th class="px-3 py-2.5">Xếp loại</th>
                            <th class="px-3 py-2.5"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-white/5">
                        @forelse ($rows as $row)
                            <tr wire:key="kpi-{{ $row['user']->id }}" class="align-top">
                                <td class="px-3 py-3">
                                    <p class="font-semibold">{{ $row['user']->name }}</p>
                                    <p class="text-xs text-gray-500">{{ $row['status']->getLabel() }}{{ $row['user']->is_active ? '' : ' · đã khóa' }}</p>
                                    @if ($row['note'])<p class="mt-1 max-w-56 text-xs text-gray-500 italic">“{{ \Illuminate\Support\Str::limit($row['note'], 90) }}”</p>@endif
                                </td>
                                @foreach (KpiMetric::cases() as $metric)
                                    @php $m = $row['metrics'][$metric->value] ?? ['score' => null, 'detail' => '']; @endphp
                                    <td class="px-3 py-3 text-right">
                                        <p @class(['font-semibold tabular-nums', 'text-gray-400' => $m['score'] === null, 'text-danger-600' => $m['score'] !== null && $m['score'] < 60])>{{ $m['score'] === null ? '—' : number_format($m['score'], 0) }}</p>
                                        <p class="ml-auto max-w-40 text-[0.7rem] leading-snug text-gray-500">{{ $m['detail'] }}</p>
                                    </td>
                                @endforeach
                                <td class="px-3 py-3 text-right text-lg font-bold tabular-nums">{{ $row['score'] === null ? '—' : number_format($row['score'], 1, ',', '') }}</td>
                                <td class="px-3 py-3">
                                    @if ($row['grade'])<x-filament::badge :color="$row['grade']->getColor()">{{ $row['grade']->value }} · {{ $row['grade']->getLabel() }}</x-filament::badge>@else<span class="text-gray-400">—</span>@endif
                                </td>
                                <td class="px-3 py-3 text-right">
                                    @if ($row['status'] === KpiScorecardStatus::Draft && $row['user']->id !== auth()->id())
                                        {{ ($this->rateAction)(['employee' => $row['user']->id, 'rating' => $row['rating']]) }}
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="px-3 py-8 text-center text-gray-500">Chi nhánh chưa có nhân viên.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <p class="mt-3 text-xs text-gray-500">Hạng mục chưa có dữ liệu (—) không tính, các hạng mục còn lại được quy đổi về 100%. Xếp loại: A ≥ 90 · B ≥ 75 · C ≥ 60 · D &lt; 60. Rê chuột vào tên hạng mục để xem cách tính.</p>
        </x-filament::section>
    @endif

</x-filament-panels::page>
