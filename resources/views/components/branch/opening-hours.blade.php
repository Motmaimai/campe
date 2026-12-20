{{-- Weekly opening hours card, Monday first, today highlighted. --}}
@props(['branch', 'today' => null])
@php $weekHours = $branch->openingHours->sortBy(fn ($h) => ($h->day_of_week + 6) % 7); @endphp
@if ($weekHours->isNotEmpty())
    <div {{ $attributes->class(['card p-5 sm:p-6']) }}>
        <h3 class="flex items-center gap-2 text-sm font-semibold"><x-heroicon-o-clock class="h-5 w-5 text-ember-500" /> {{ __('Giờ mở cửa trong tuần') }}</h3>
        <table class="mt-3 w-full text-sm">
            <caption class="sr-only">{{ __('Giờ mở cửa trong tuần') }}</caption>
            <tbody class="divide-y divide-forest-900/8">
                @foreach ($weekHours as $hours)
                    @php $isToday = $today && $today->is($hours); @endphp
                    <tr @class(['font-semibold text-forest-950' => $isToday, 'text-forest-900/80' => ! $isToday])>
                        <th scope="row" class="py-2 text-left font-medium">
                            {{ $hours->localDayName() }}
                            @if ($isToday)<span class="ml-1.5 rounded-full bg-ember-400/15 px-2 py-0.5 text-[0.6875rem] font-semibold text-ember-600">{{ __('Hôm nay') }}</span>@endif
                        </th>
                        <td class="py-2 text-right tabular-nums">{{ $hours->summary() }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
