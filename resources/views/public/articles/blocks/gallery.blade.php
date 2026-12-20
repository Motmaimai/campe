<section class="w-full" @if ($data['heading']) aria-label="{{ $data['heading'] }}" @endif>
    @if ($data['heading'])<h2 class="text-xl font-bold text-forest-950">{{ $data['heading'] }}</h2>@endif
    {{-- Phones: swipeable strip. Larger screens: grid. --}}
    <ul class="mt-4 flex snap-x snap-mandatory gap-3 -mx-5 overflow-x-auto px-5 pb-2 [scrollbar-width:thin] sm:grid sm:grid-cols-3 sm:mx-0 sm:overflow-visible sm:px-0">
        @foreach ($data['items'] as $item)
            <li class="w-[80%] shrink-0 snap-center sm:w-auto">
                <figure>
                    <img src="{{ \App\Services\Content\ArticleRenderer::imageUrl($item['image']) }}" alt="{{ $item['alt'] }}" loading="lazy" decoding="async" class="aspect-[4/3] w-full rounded-xl object-cover">
                    @if ($item['caption'])<figcaption class="mt-1.5 text-xs text-forest-900/60">{{ $item['caption'] }}</figcaption>@endif
                </figure>
            </li>
        @endforeach
    </ul>
</section>
