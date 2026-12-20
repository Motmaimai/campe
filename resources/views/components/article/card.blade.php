{{-- Listing card for one article. `featured` makes it a wide card (first article on the index). --}}
@props(['article', 'featured' => false, 'headingLevel' => 'h2'])
<article {{ $attributes->class([
    'group relative flex overflow-hidden rounded-(--radius-card) border border-forest-900/10 bg-white shadow-(--shadow-soft) transition duration-300 hover:-translate-y-0.5 hover:shadow-(--shadow-lift)',
    'flex-col md:flex-row' => $featured,
    'flex-col' => ! $featured,
]) }}>
    <div @class(['relative overflow-hidden bg-forest-100', 'aspect-[16/10] md:aspect-auto md:w-3/5' => $featured, 'aspect-[16/10]' => ! $featured])>
        @if ($cover = $article->coverUrl())
            <img src="{{ $cover }}" alt="{{ $article->cover_image_alt ?? '' }}" loading="{{ $featured ? 'eager' : 'lazy' }}" decoding="async" class="h-full w-full object-cover transition duration-700 group-hover:scale-[1.03]">
        @else
            <x-art.landscape :seed="$article->id + 11" :mood="\App\Support\Artwork::moodFor(null, $article->id)" :tent="false" class="transition duration-700 group-hover:scale-[1.03]" />
        @endif
    </div>
    <div @class(['flex flex-1 flex-col p-4 sm:p-5', 'md:justify-center md:p-8' => $featured])>
        <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-forest-900/60">
            @if ($article->category)
                <span class="font-semibold text-ember-600">{{ $article->category->name }}</span><span aria-hidden="true">·</span>
            @endif
            <time datetime="{{ $article->published_at?->toDateString() }}">{{ $article->published_at?->timezone(config('campe.display_timezone'))->format('d/m/Y') }}</time>
            <span aria-hidden="true">·</span>
            <span>{{ __(':n phút đọc', ['n' => $article->reading_minutes]) }}</span>
        </p>
        <{{ $headingLevel }} @class(['mt-2 leading-snug font-bold text-forest-950', 'text-xl sm:text-2xl md:text-3xl' => $featured, 'text-lg' => ! $featured])>
            <a href="{{ route('articles.show', $article) }}" class="after:absolute after:inset-0 focus-visible:outline-none">{{ $article->title }}</a>
        </{{ $headingLevel }}>
        @if ($article->excerpt)
            <p @class(['mt-2 text-sm leading-relaxed text-forest-900/70', 'line-clamp-3 md:text-base' => $featured, 'line-clamp-2' => ! $featured])>{{ $article->excerpt }}</p>
        @endif
        <span class="mt-auto inline-flex items-center gap-1 pt-4 text-sm font-semibold text-forest-700">{{ __('Đọc tiếp') }} <x-heroicon-m-arrow-right class="h-4 w-4 transition group-hover:translate-x-0.5" /></span>
    </div>
</article>
