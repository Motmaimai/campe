{{-- Search-result row for a branch: photo · details · price and call to action. --}}
@props(['branch', 'query' => []])
@php
    $mood = \App\Support\Artwork::moodFor($branch->scene?->environment?->value ?? null, $branch->id);
    $closed = $branch->status === \App\Enums\Branch\BranchStatus::TemporarilyClosed;
    $query = array_filter($query);
    $withDates = $query !== [] && $branch->isBookable() && $branch->stay_count > 0;
    $href = $withDates ? route('branches.rooms', ['branch' => $branch, ...$query]) : route('branches.show', $branch);
    $kinds = $branch->relationLoaded('accommodationTypes') ? $branch->accommodationTypes->pluck('kind')->unique(fn ($k) => $k->value)->values() : collect();
    $amenities = $branch->amenities;
@endphp
<article {{ $attributes->class(['group relative grid overflow-hidden rounded-(--radius-card) border border-forest-900/10 bg-white shadow-(--shadow-soft) transition hover:border-forest-700/30 hover:shadow-(--shadow-lift) sm:grid-cols-[15rem_1fr] lg:grid-cols-[17rem_1fr]']) }}>
    <div class="relative aspect-[16/10] overflow-hidden bg-forest-100 sm:aspect-auto sm:h-full">
        @if ($cover = $branch->coverUrl())
            <img src="{{ $cover }}" alt="" loading="lazy" decoding="async" class="absolute inset-0 h-full w-full object-cover transition duration-700 group-hover:scale-[1.04]">
        @else
            <x-art.landscape :seed="$branch->id" :mood="$mood" class="absolute inset-0 transition duration-700 group-hover:scale-[1.04]" />
        @endif
        <div class="absolute top-3 left-3 flex flex-wrap gap-1.5">
            @if ($closed)
                <span class="rounded-full bg-white/95 px-2.5 py-1 text-xs font-semibold text-earth-700 shadow-sm">{{ __('Tạm đóng cửa') }}</span>
            @endif
            @if ($branch->is_featured)
                <span class="rounded-full bg-ember-500 px-2.5 py-1 text-xs font-semibold text-white shadow-sm">{{ __('Nổi bật') }}</span>
            @endif
        </div>
    </div>

    <div class="grid gap-4 p-4 sm:p-5 md:grid-cols-[1fr_auto]">
        <div class="min-w-0">
            <p class="flex flex-wrap items-center gap-x-2 text-xs text-forest-900/60">
                <span class="inline-flex items-center gap-1 font-medium"><x-heroicon-m-map-pin class="h-3.5 w-3.5 text-ember-500" />{{ $branch->province->name }}</span>
                <span aria-hidden="true">·</span>
                <span>{{ __($branch->type->getLabel()) }}</span>
            </p>
            <h2 class="mt-1 text-lg leading-snug font-bold sm:text-xl">
                <a href="{{ $href }}" class="after:absolute after:inset-0 hover:text-forest-700 focus-visible:outline-none">{{ $branch->name }}</a>
            </h2>
            @if ($branch->tagline)
                <p class="mt-1 line-clamp-2 text-sm leading-relaxed text-forest-900/70">{{ $branch->tagline }}</p>
            @endif

            @if ($kinds->isNotEmpty())
                <ul class="mt-3 flex flex-wrap gap-x-4 gap-y-1.5 text-sm text-forest-800" aria-label="{{ __('Loại chỗ ở') }}">
                    @foreach ($kinds as $kind)
                        <li class="inline-flex items-center gap-1.5"><x-icon.camp :name="$kind->value" class="h-4 w-4 text-forest-600" />{{ __($kind->getLabel()) }}</li>
                    @endforeach
                </ul>
            @endif

            @if ($amenities->isNotEmpty())
                <ul class="mt-3 flex flex-wrap gap-1.5" aria-label="{{ __('Tiện ích') }}">
                    @foreach ($amenities->take(4) as $amenity)
                        <li class="inline-flex items-center gap-1 rounded-md bg-forest-50 px-2 py-0.5 text-xs text-forest-800"><x-heroicon-m-check class="h-3 w-3" />{{ $amenity->name }}</li>
                    @endforeach
                    @if ($amenities->count() > 4)
                        <li class="rounded-md px-1 py-0.5 text-xs text-forest-900/55">+{{ $amenities->count() - 4 }}</li>
                    @endif
                </ul>
            @endif
        </div>

        <div class="flex flex-row items-end justify-between gap-4 border-t border-dashed border-forest-900/12 pt-3 md:w-48 md:flex-col md:items-end md:border-t-0 md:border-l md:pt-0 md:pl-5">
            <div class="md:text-right">
                @if ($branch->from_price)
                    <p class="text-xs text-forest-900/55">{{ __('Giá từ') }}</p>
                    <p class="text-xl leading-tight font-bold text-forest-950">{{ format_money($branch->from_price) }}</p>
                    <p class="text-xs text-forest-900/55">{{ __('mỗi đêm') }} · {{ $branch->stay_count }} {{ __('loại chỗ ở') }}</p>
                @else
                    <p class="text-sm font-semibold text-forest-800">{{ __('Chỉ phục vụ cà phê') }}</p>
                    <p class="text-xs text-forest-900/55">{{ __('Không có chỗ nghỉ qua đêm') }}</p>
                @endif
            </div>
            <div class="relative z-10 flex flex-col items-end gap-2">
                <a href="{{ $href }}" class="btn btn-primary btn-sm whitespace-nowrap">
                    {{ $withDates ? __('Xem chỗ trống') : __('Xem chi tiết') }} <x-heroicon-m-chevron-right class="h-4 w-4" />
                </a>
                @if ($branch->hasPublishedScene())
                    <a href="{{ route('branches.experience', $branch) }}" class="inline-flex items-center gap-1 text-xs font-semibold text-forest-700 hover:underline"><x-heroicon-m-cube class="h-3.5 w-3.5" /> {{ __('Tham quan 3D') }}</a>
                @endif
            </div>
        </div>
    </div>
</article>
