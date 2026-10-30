@props(['branch', 'size' => 'md', 'headingLevel' => 'h3'])
@php
    $large = $size === 'lg';
    $mood = \App\Support\Artwork::moodFor($branch->scene?->environment?->value ?? null, $branch->id);
@endphp
<article {{ $attributes->class(['group relative flex flex-col overflow-hidden rounded-(--radius-card) bg-forest-950 text-ivory-50 shadow-(--shadow-soft) transition duration-500 hover:shadow-(--shadow-lift)']) }}>
    <div @class(['relative overflow-hidden', 'aspect-[16/11] lg:aspect-auto lg:min-h-[30rem] lg:flex-1' => $large, 'aspect-[4/3]' => ! $large])>
        @if ($cover = $branch->coverUrl())
            <img src="{{ $cover }}" alt="{{ $branch->name }}" loading="lazy" decoding="async" class="h-full w-full object-cover transition duration-700 group-hover:scale-[1.03]">
        @else
            <x-art.landscape :seed="$branch->id" :mood="$mood" class="transition duration-700 group-hover:scale-[1.03]" />
        @endif
        <div class="absolute inset-0 bg-gradient-to-t from-forest-950/85 via-forest-950/10 to-transparent"></div>
        <div class="absolute top-4 left-4 flex flex-wrap gap-2">
            @if ($branch->status === \App\Enums\Branch\BranchStatus::TemporarilyClosed)
                <span class="rounded-full bg-ivory-50/95 px-3 py-1 text-xs font-semibold text-earth-700">Temporarily closed</span>
            @endif
            @if ($branch->hasPublishedScene())
                <span class="inline-flex items-center gap-1 rounded-full bg-forest-950/60 px-3 py-1 text-xs font-semibold backdrop-blur"><x-heroicon-m-cube class="h-3.5 w-3.5" /> 3D tour</span>
            @endif
        </div>
    </div>
    <div class="absolute inset-x-0 bottom-0 p-5 sm:p-6">
        <p class="text-xs font-semibold tracking-[0.16em] text-ember-300 uppercase">{{ $branch->province->name }}</p>
        <{{ $headingLevel }} @class(['mt-1 font-display leading-tight', 'text-3xl sm:text-4xl' => $large, 'text-2xl' => ! $large])>
            <a href="{{ route('branches.show', $branch) }}" class="after:absolute after:inset-0 focus-visible:outline-none">{{ $branch->name }}</a>
        </{{ $headingLevel }}>
        @if ($branch->tagline)
            <p @class(['mt-2 text-ivory-100/80', 'max-w-xl text-base' => $large, 'line-clamp-2 text-sm' => ! $large])>{{ $branch->tagline }}</p>
        @endif
        @if ($branch->from_price)
            <p class="mt-3 text-sm text-ivory-100/90">Stays from <span class="font-semibold text-ivory-50">{{ format_money($branch->from_price) }}</span> / night</p>
        @endif
    </div>
</article>
