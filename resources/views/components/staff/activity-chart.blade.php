@props(['title', 'days', 'first', 'second', 'firstLabel', 'secondLabel'])
@php
    $peak = max(1, ...array_map(fn ($day) => max($day[$first], $day[$second]), $days));
    $hasActivity = array_sum(array_column($days, $first)) + array_sum(array_column($days, $second)) > 0;
@endphp
<section class="min-w-0 rounded-xl border border-forest-900/10 bg-white p-4 sm:p-5">
    <h2 class="font-semibold">{{ $title }}</h2>
    <div class="mt-2 flex flex-wrap gap-3 text-xs text-forest-900/70">
        <span><span class="mr-1 inline-block size-2 rounded-full bg-forest-700"></span>{{ $firstLabel }}</span>
        <span><span class="mr-1 inline-block size-2 rounded-full bg-ember-500"></span>{{ $secondLabel }}</span>
    </div>
    @if ($hasActivity)
        <div class="mt-4 overflow-x-auto" tabindex="0" role="region" aria-label="{{ $title }}">
            <div class="grid gap-1" style="grid-template-columns: repeat({{ count($days) }}, minmax(2rem,1fr))" aria-hidden="true">
                @foreach ($days as $day)
                    <div class="min-w-0 text-center" title="{{ $day['label'] }} · {{ $firstLabel }} {{ $day[$first] }} · {{ $secondLabel }} {{ $day[$second] }}">
                        <div class="flex h-32 items-end justify-center gap-0.5 border-b border-forest-900/15">
                            <span class="w-2.5 rounded-t bg-forest-700" style="height: {{ $day[$first] / $peak * 100 }}%"></span>
                            <span class="w-2.5 rounded-t bg-ember-500" style="height: {{ $day[$second] / $peak * 100 }}%"></span>
                        </div>
                        <span class="block pt-1 text-[0.65rem] tabular-nums">{{ $day['label'] }}</span>
                    </div>
                @endforeach
            </div>
        </div>
        <details class="mt-3 text-sm">
            <summary class="cursor-pointer font-medium">Số liệu từng ngày</summary>
            <table class="mt-2 w-full text-left tabular-nums">
                <thead><tr><th scope="col">Ngày</th><th scope="col">{{ $firstLabel }}</th><th scope="col">{{ $secondLabel }}</th></tr></thead>
                <tbody>
                    @foreach ($days as $day)
                        <tr class="border-t border-forest-900/10"><td class="py-1">{{ $day['label'] }}</td><td>{{ $day[$first] }}</td><td>{{ $day[$second] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </details>
    @else
        <p class="mt-4 rounded-lg bg-forest-50 p-4 text-sm text-forest-900/70">Chưa ghi nhận hoạt động trong kỳ đã chọn.</p>
    @endif
</section>
