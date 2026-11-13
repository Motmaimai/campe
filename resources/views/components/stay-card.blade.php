{{-- Listing card for one accommodation type. --}}
@props(['stay'])
<article class="group relative flex h-full flex-col overflow-hidden rounded-(--radius-card) border border-forest-900/10 bg-white shadow-(--shadow-soft) transition hover:-translate-y-0.5 hover:shadow-(--shadow-lift)">
    <div class="relative aspect-[4/3] overflow-hidden bg-forest-100">
        @if ($stay->cover_image_path)
            <img src="{{ Storage::disk('public')->url($stay->cover_image_path) }}" alt="" loading="lazy" class="h-full w-full object-cover transition duration-700 group-hover:scale-[1.04]">
        @else
            <x-art.landscape :seed="$stay->id + 40" :mood="\App\Support\Artwork::moodFor(null, $stay->id)" class="transition duration-700 group-hover:scale-[1.04]" />
        @endif
        <span class="absolute top-3 left-3 rounded-full bg-white/95 px-2.5 py-1 text-xs font-semibold text-forest-900 shadow-sm">{{ __($stay->kind->getLabel()) }}</span>
    </div>
    <div class="flex flex-1 flex-col p-4">
        <h3 class="text-base leading-snug font-bold">
            <a href="{{ route('branches.rooms', $stay->branch) }}#stay-{{ $stay->slug }}" class="after:absolute after:inset-0 focus-visible:outline-none">{{ $stay->name }}</a>
        </h3>
        <p class="mt-1 flex items-center gap-1 text-xs text-forest-900/60"><x-heroicon-m-map-pin class="h-3.5 w-3.5 text-ember-500" /> {{ $stay->branch->name }}</p>
        <ul class="mt-3 flex flex-wrap gap-x-3 gap-y-1 text-xs text-forest-900/70">
            <li class="inline-flex items-center gap-1"><x-heroicon-o-users class="h-3.5 w-3.5" /> {{ __('Tối đa :count khách', ['count' => $stay->max_guests]) }}</li>
            @if ($stay->bed_configuration)<li class="inline-flex items-center gap-1"><x-heroicon-o-moon class="h-3.5 w-3.5" /> {{ $stay->bed_configuration }}</li>@endif
            @if ($stay->size_sqm)<li>{{ $stay->size_sqm }} m²</li>@endif
        </ul>
        <p class="mt-auto pt-4 text-right leading-tight">
            <span class="block text-[0.7rem] text-forest-900/55">{{ __('Giá từ') }}</span>
            <span class="text-base font-bold">{{ format_money($stay->base_price) }}</span><span class="text-xs text-forest-900/60"> / {{ __('đêm') }}</span>
        </p>
    </div>
</article>
