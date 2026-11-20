{{-- Booking-style listing card for a branch. `query` (check_in, check_out, guests…) sends the visitor straight to availability. --}}
@props(['branch', 'headingLevel' => 'h3', 'query' => [], 'size' => 'md', 'actions' => false])
@php
    $mood = \App\Support\Artwork::moodFor($branch->scene?->environment?->value ?? null, $branch->id);
    $closed = $branch->status === \App\Enums\Branch\BranchStatus::TemporarilyClosed;
    $query = array_filter($query);
    $href = $query !== [] && $branch->isBookable() ? route('branches.rooms', ['branch' => $branch, ...$query]) : route('branches.show', $branch);
    $amenities = $branch->relationLoaded('amenities') ? $branch->amenities->take(3) : collect();
@endphp
<article {{ $attributes->class(['group relative flex flex-col overflow-hidden rounded-(--radius-card) border border-forest-900/10 bg-white shadow-(--shadow-soft) transition duration-300 hover:-translate-y-0.5 hover:shadow-(--shadow-lift)']) }}>
    <div class="relative aspect-[4/3] overflow-hidden bg-forest-100">
        @if ($cover = $branch->coverUrl())
            <img src="{{ $cover }}" alt="" loading="lazy" decoding="async" class="h-full w-full object-cover transition duration-700 group-hover:scale-[1.04]">
        @else
            <x-art.landscape :seed="$branch->id" :mood="$mood" class="transition duration-700 group-hover:scale-[1.04]" />
        @endif
        <div class="absolute top-3 left-3 flex flex-wrap gap-1.5">
            @if ($closed)
                <span class="rounded-full bg-white/95 px-2.5 py-1 text-xs font-semibold text-earth-700 shadow-sm">{{ __('Tạm đóng cửa') }}</span>
            @endif
            @if ($branch->hasPublishedScene())
                <span class="inline-flex items-center gap-1 rounded-full bg-forest-900/80 px-2.5 py-1 text-xs font-semibold text-ivory-50 backdrop-blur"><x-heroicon-m-cube class="h-3.5 w-3.5" /> {{ __('Tham quan 3D') }}</span>
            @endif
        </div>
    </div>
    <div class="flex flex-1 flex-col p-4">
        <p class="flex items-center gap-1 text-xs font-medium text-forest-900/60"><x-heroicon-m-map-pin class="h-3.5 w-3.5 text-ember-500" /> {{ $branch->province->name }}</p>
        <{{ $headingLevel }} class="mt-1 text-lg leading-snug font-bold text-forest-950">
            <a href="{{ $href }}" class="after:absolute after:inset-0 focus-visible:outline-none">{{ $branch->name }}</a>
        </{{ $headingLevel }}>
        @if ($branch->tagline)
            <p class="mt-1 line-clamp-2 text-sm leading-relaxed text-forest-900/70">{{ $branch->tagline }}</p>
        @endif
        @if ($amenities->isNotEmpty())
            <ul class="mt-3 flex flex-wrap gap-1.5" aria-label="{{ __('Tiện ích') }}">
                @foreach ($amenities as $amenity)
                    <li class="rounded-md bg-forest-50 px-2 py-0.5 text-xs text-forest-800">{{ $amenity->name }}</li>
                @endforeach
            </ul>
        @endif
        <div class="mt-auto flex items-end justify-between gap-3 border-t border-dashed border-forest-900/12 pt-3">
            <p class="text-xs text-forest-900/60">
                @isset($branch->stay_count)
                    {{ $branch->stay_count }} {{ __('loại chỗ ở') }}
                @else
                    {{ __($branch->type->getLabel()) }}
                @endisset
            </p>
            @if ($branch->from_price)
                <p class="text-right leading-tight">
                    <span class="block text-[0.7rem] text-forest-900/55">{{ __('Giá từ') }}</span>
                    <span class="text-base font-bold text-forest-950">{{ format_money($branch->from_price) }}</span><span class="text-xs text-forest-900/60"> / {{ __('đêm') }}</span>
                </p>
            @else
                <p class="text-sm font-semibold text-forest-700">{{ __('Xem chi tiết') }}</p>
            @endif
        </div>
        @if ($actions)
            <div class="relative z-10 mt-3 grid grid-cols-2 gap-2">
                <a href="{{ route('branches.show', $branch) }}" class="btn btn-secondary btn-sm justify-center">{{ __('Xem chi tiết') }}</a>
                @if ($branch->isBookable() && ($branch->stay_count ?? 1) > 0)
                    <a href="{{ route('branches.rooms', ['branch' => $branch, ...$query]) }}" class="btn btn-primary btn-sm justify-center">{{ __('Đặt chỗ') }}</a>
                @else
                    <span class="btn btn-sm justify-center bg-ivory-100 text-forest-900/50" aria-disabled="true">{{ $branch->isBookable() ? __('Chỉ có cà phê') : __('Tạm ngưng nhận đặt') }}</span>
                @endif
            </div>
        @endif
    </div>
</article>
