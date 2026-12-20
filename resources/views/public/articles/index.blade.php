@php
    $title = match (true) {
        $category !== null => $category->name.' — '.__('Tin tức'),
        $tag !== null => __('Bài viết về “:tag”', ['tag' => $tagLabel]),
        default => __('Tin tức & cẩm nang cắm trại'),
    };
    $description = $category?->description ?: __('Cẩm nang cắm trại, glamping, cà phê và tin mới từ các điểm đến Campe trên khắp Việt Nam.');
    $canonical = match (true) {
        $category !== null => route('articles.category', $category),
        $tag !== null => route('articles.tag', $tag),
        default => route('articles.index'),
    };
    if ($articles->currentPage() > 1) {
        $canonical .= '?trang='.$articles->currentPage();
    }
    $first = $articles->currentPage() === 1 && $category === null && $tag === null ? $articles->first() : null;
@endphp
<x-layouts.app :title="$title" :description="$description" :canonical="$canonical" :robots="$tag !== null ? 'noindex, follow' : null">
    <x-slot:head>
        @if ($articles->previousPageUrl())<link rel="prev" href="{{ $articles->previousPageUrl() }}">@endif
        @if ($articles->nextPageUrl())<link rel="next" href="{{ $articles->nextPageUrl() }}">@endif
    </x-slot:head>

    <header class="container-campe pt-24 pb-6 sm:pt-32 sm:pb-8">
        <nav aria-label="{{ __('Đường dẫn') }}" class="text-sm text-forest-900/60">
            <a href="{{ route('home') }}" class="hover:underline">{{ __('Trang chủ') }}</a>
            <span aria-hidden="true" class="mx-1">/</span>
            @if ($category || $tag)
                <a href="{{ route('articles.index') }}" class="hover:underline">{{ __('Tin tức') }}</a>
            @else
                <span aria-current="page">{{ __('Tin tức') }}</span>
            @endif
        </nav>
        <p class="eyebrow mt-4">{{ $tag ? __('Tag') : __('Tin tức & cẩm nang') }}</p>
        <h1 class="mt-2 text-display-lg">{{ $category?->name ?? ($tag ? '#'.$tagLabel : __('Chuyện ở Campe')) }}</h1>
        <p class="mt-3 max-w-2xl text-base text-forest-900/70 sm:text-lg">{{ $description }}</p>
    </header>

    @if ($categories->isNotEmpty())
        <nav class="sticky top-(--site-header-h) z-20 border-y border-forest-900/8 bg-ivory-50/95 backdrop-blur" aria-label="{{ __('Chuyên mục') }}">
            <div class="container-campe flex gap-2 overflow-x-auto py-3 [scrollbar-width:none]">
                <a href="{{ route('articles.index') }}" @class(['chip shrink-0', 'chip-active' => ! $category && ! $tag]) @if (! $category && ! $tag) aria-current="page" @endif>{{ __('Tất cả') }}</a>
                @foreach ($categories as $item)
                    <a href="{{ route('articles.category', $item) }}" @class(['chip shrink-0', 'chip-active' => $category?->is($item)]) @if ($category?->is($item)) aria-current="page" @endif>{{ $item->name }}</a>
                @endforeach
            </div>
        </nav>
    @endif

    <section class="container-campe py-8 sm:py-12" aria-label="{{ __('Danh sách bài viết') }}">
        @if ($articles->isEmpty())
            <x-empty-state :title="__('Chưa có bài viết')" icon="heroicon-o-newspaper">
                {{ __('Các câu chuyện và cẩm nang mới sẽ sớm xuất hiện ở đây.') }}
            </x-empty-state>
        @else
            @if ($first)
                <x-article.card :article="$first" featured class="mb-6 sm:mb-8" />
            @endif
            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3 lg:gap-6">
                @foreach ($articles as $article)
                    @continue($first && $article->is($first))
                    <x-article.card :article="$article" />
                @endforeach
            </div>

            @if ($articles->hasPages())
                <nav class="mt-10 flex items-center justify-between gap-3" aria-label="{{ __('Phân trang') }}">
                    @if ($articles->previousPageUrl())
                        <a href="{{ $articles->previousPageUrl() }}" class="btn btn-secondary" rel="prev"><x-heroicon-m-arrow-left class="h-4 w-4" /> {{ __('Mới hơn') }}</a>
                    @else <span></span> @endif
                    <span class="text-sm text-forest-900/60">{{ __('Trang :n / :total', ['n' => $articles->currentPage(), 'total' => $articles->lastPage()]) }}</span>
                    @if ($articles->nextPageUrl())
                        <a href="{{ $articles->nextPageUrl() }}" class="btn btn-secondary" rel="next">{{ __('Cũ hơn') }} <x-heroicon-m-arrow-right class="h-4 w-4" /></a>
                    @else <span></span> @endif
                </nav>
            @endif
        @endif
    </section>
</x-layouts.app>
