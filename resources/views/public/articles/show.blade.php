@php
    $tz = config('campe.display_timezone');
    $description = $article->meta_description ?: ($article->excerpt ?: null);
    $hasHeroFirst = ($content['blocks'][0]['type'] ?? null) === 'hero';
    $cover = $hasHeroFirst ? null : $article->coverUrl();
    $toc = $content['toc'];
    $hasToc = count($toc) >= 2;
    $shareUrl = $canonical;
    $ctaHref = $article->branch ? route('branches.rooms', $article->branch) : route('destinations.index');
@endphp
<x-layouts.app :title="$article->seoTitle()" :description="$description" :canonical="$canonical" :og-image="$article->ogImageUrl()" og-type="article"
    :noindex="$preview || $article->noindex">
    <x-slot:head>
        @if ($article->published_at)<meta property="article:published_time" content="{{ $article->published_at->toIso8601String() }}">@endif
        <meta property="article:modified_time" content="{{ $article->updated_at->toIso8601String() }}">
        @if ($article->category)<meta property="article:section" content="{{ $article->category->name }}">@endif
        @foreach ($article->tags ?? [] as $tagName)<meta property="article:tag" content="{{ $tagName }}">@endforeach
        <x-seo.schema :data="$schema" />
        <x-seo.schema :data="$breadcrumbs" />
    </x-slot:head>

    {{-- Reading progress --}}
    <div class="pointer-events-none fixed inset-x-0 top-0 z-[60] h-0.5" aria-hidden="true"
        x-data="{ p: 0, update() { const el = document.getElementById('article-body'); if (! el) return; const r = el.getBoundingClientRect(); const total = r.height - window.innerHeight; this.p = total > 0 ? Math.min(1, Math.max(0, -r.top / total)) : 1 } }"
        x-init="update()" @scroll.window.passive="update()" @resize.window.passive="update()">
        <div class="h-full origin-left bg-ember-500 transition-transform duration-150" :style="`transform: scaleX(${p})`" style="transform: scaleX(0)"></div>
    </div>

    @if ($preview)
        <div class="fixed inset-x-0 bottom-[calc(var(--bottom-nav-h)+0.75rem)] z-40 flex justify-center px-4" role="status">
            <p class="flex items-center gap-2 rounded-full bg-forest-950 px-4 py-2 text-sm text-ivory-50 shadow-(--shadow-lift)">
                <x-heroicon-m-eye class="h-4 w-4" /> {{ __('Bản xem trước — :status, khách chưa thấy bài này.', ['status' => $article->status->getLabel()]) }}
            </p>
        </div>
    @endif

    <article aria-labelledby="article-title">
        {{-- Header --}}
        <header class="relative overflow-hidden border-b border-forest-900/8 bg-ivory-100/70">
            <div class="bg-topo pointer-events-none absolute inset-0 opacity-60" aria-hidden="true"></div>
            <div class="container-campe relative pt-24 pb-10 sm:pt-32 sm:pb-14">
                <nav aria-label="{{ __('Đường dẫn') }}">
                    <ol class="flex flex-wrap items-center gap-x-1.5 gap-y-1 text-sm text-forest-900/60">
                        <li><a href="{{ route('home') }}" class="hover:text-forest-950 hover:underline">{{ __('Trang chủ') }}</a></li>
                        <li aria-hidden="true"><x-heroicon-m-chevron-right class="h-3.5 w-3.5" /></li>
                        <li><a href="{{ route('articles.index') }}" class="hover:text-forest-950 hover:underline">{{ __('Tin tức') }}</a></li>
                        @if ($article->category)
                            <li aria-hidden="true"><x-heroicon-m-chevron-right class="h-3.5 w-3.5" /></li>
                            <li><a href="{{ route('articles.category', $article->category) }}" class="hover:text-forest-950 hover:underline">{{ $article->category->name }}</a></li>
                        @endif
                    </ol>
                </nav>

                <div class="mt-6 max-w-4xl">
                    @if ($article->category)
                        <a href="{{ route('articles.category', $article->category) }}" class="inline-flex items-center rounded-full bg-ember-500/10 px-3 py-1 text-xs font-semibold text-ember-700 ring-1 ring-ember-500/20 hover:bg-ember-500/15">{{ $article->category->name }}</a>
                    @endif
                    <h1 id="article-title" class="mt-4 text-[2rem] leading-[1.18] font-bold tracking-tight text-forest-950 sm:text-[2.75rem] lg:text-[3.25rem]">{{ $article->title }}</h1>
                    @if ($article->excerpt)
                        <p class="mt-5 max-w-3xl text-lg leading-relaxed text-forest-900/70 sm:text-xl">{{ $article->excerpt }}</p>
                    @endif
                </div>

                <div class="mt-8 flex flex-col gap-5 border-t border-forest-900/10 pt-6 sm:flex-row sm:items-center sm:justify-between">
                    <p class="flex flex-wrap items-center gap-x-5 gap-y-2 text-sm text-forest-900/65">
                        @if ($article->published_at)
                            <span class="inline-flex items-center gap-1.5"><x-heroicon-o-calendar class="h-4 w-4" /> <time datetime="{{ $article->published_at->toIso8601String() }}">{{ vn_date($article->published_at->timezone($tz)) }}</time></span>
                        @endif
                        <span class="inline-flex items-center gap-1.5"><x-heroicon-o-clock class="h-4 w-4" /> {{ __(':n phút đọc', ['n' => $article->reading_minutes]) }}</span>
                        @if ($article->branch)
                            <a href="{{ route('branches.show', $article->branch) }}" class="inline-flex items-center gap-1.5 hover:text-forest-950 hover:underline"><x-heroicon-o-map-pin class="h-4 w-4" /> {{ $article->branch->name }}</a>
                        @endif
                    </p>
                    @include('public.articles.partials.share', ['url' => $shareUrl, 'title' => $article->title])
                </div>
            </div>
        </header>

        @if ($cover)
            <figure class="container-campe -mb-2 pt-8 sm:pt-10">
                <img src="{{ $cover }}" alt="{{ $article->cover_image_alt ?? '' }}" class="aspect-[16/9] max-h-[36rem] w-full rounded-(--radius-card) object-cover shadow-(--shadow-soft)" fetchpriority="high" decoding="async">
            </figure>
        @endif

        {{-- Body: TOC rail · reading column · sidebar --}}
        <div class="container-campe grid gap-12 py-10 sm:py-14 lg:grid-cols-[minmax(0,1fr)_18rem] xl:grid-cols-[12.5rem_minmax(0,1fr)_18.5rem] xl:gap-12">
            @if ($hasToc)
                <aside class="hidden xl:block" aria-label="{{ __('Mục lục') }}">
                    <nav class="sticky top-[calc(var(--site-header-h)+2rem)]"
                        x-data="{ active: '', init() { const ids = {{ \Illuminate\Support\Js::from(array_column($toc, 'id')) }}; const io = new IntersectionObserver((entries) => entries.forEach((e) => { if (e.isIntersecting) this.active = e.target.id }), { rootMargin: '-15% 0px -70% 0px' }); ids.forEach((id) => { const el = document.getElementById(id); if (el) io.observe(el) }) } }">
                        <p class="text-xs font-semibold tracking-[0.08em] text-forest-900/50 uppercase">{{ __('Trong bài này') }}</p>
                        <ol class="mt-4 space-y-0.5 border-l border-forest-900/10 text-sm">
                            @foreach ($toc as $entry)
                                <li>
                                    <a href="#{{ $entry['id'] }}"
                                        :aria-current="active === @js($entry['id']) ? 'location' : null"
                                        @class(['-ml-px block border-l-2 border-transparent py-1.5 leading-snug text-forest-900/60 transition hover:text-forest-950 aria-[current=location]:border-ember-500 aria-[current=location]:font-semibold aria-[current=location]:text-forest-950', 'pl-4' => $entry['level'] !== 3, 'pl-7 text-[0.8125rem]' => $entry['level'] === 3])>{{ $entry['text'] }}</a>
                                </li>
                            @endforeach
                        </ol>
                    </nav>
                </aside>
            @else
                <div class="hidden xl:block" aria-hidden="true"></div>
            @endif

            {{-- Reading column --}}
            <div id="article-body" class="min-w-0">
                @if ($hasToc)
                    <nav class="mb-10 xl:hidden" aria-labelledby="toc-title">
                        <details class="group rounded-(--radius-card) border border-forest-900/10 bg-white shadow-(--shadow-soft)" x-data x-init="if (window.matchMedia('(min-width: 1024px)').matches) $el.open = true">
                            <summary class="flex min-h-12 cursor-pointer list-none items-center justify-between gap-3 px-5 py-3.5 font-semibold text-forest-950 [&::-webkit-details-marker]:hidden">
                                <span id="toc-title" class="inline-flex items-center gap-2"><x-heroicon-o-list-bullet class="h-5 w-5 text-forest-700" /> {{ __('Mục lục') }}</span>
                                <x-heroicon-m-chevron-down class="h-5 w-5 text-forest-900/50 transition group-open:rotate-180" />
                            </summary>
                            <ol class="grid gap-0.5 border-t border-forest-900/8 px-3 py-3 text-sm">
                                @foreach ($toc as $entry)
                                    <li @class(['pl-4' => $entry['level'] === 3])>
                                        <a href="#{{ $entry['id'] }}" class="block rounded-lg px-2 py-1.5 text-forest-900/75 hover:bg-forest-50 hover:text-forest-950">{{ $entry['text'] }}</a>
                                    </li>
                                @endforeach
                            </ol>
                        </details>
                    </nav>
                @endif

                <div class="grid gap-10 sm:gap-12">
                    @foreach ($content['blocks'] as $block)
                        @include('public.articles.blocks.'.$block['type'], ['data' => $block['data'], 'refs' => $content])
                    @endforeach
                </div>

                {{-- Article footer: tags + share --}}
                <div class="mt-12 flex flex-col gap-5 border-y border-forest-900/10 py-6 sm:flex-row sm:items-center sm:justify-between">
                    @if ($article->tags)
                        <ul class="flex flex-wrap gap-2" aria-label="{{ __('Tag') }}">
                            @foreach ($article->tags as $tagName)
                                <li><a href="{{ route('articles.tag', \Illuminate\Support\Str::slug($tagName)) }}" class="chip">#{{ $tagName }}</a></li>
                            @endforeach
                        </ul>
                    @else
                        <p class="text-sm font-semibold text-forest-950">{{ __('Thấy bài viết hữu ích?') }}</p>
                    @endif
                    @include('public.articles.partials.share', ['url' => $shareUrl, 'title' => $article->title])
                </div>

                {{-- Previous / next --}}
                @if ($adjacent['previous'] || $adjacent['next'])
                    <nav class="mt-8 grid gap-4 sm:grid-cols-2" aria-label="{{ __('Bài viết khác') }}">
                        @foreach (['previous' => __('Bài trước'), 'next' => __('Bài tiếp theo')] as $key => $label)
                            @if ($item = $adjacent[$key])
                                <a href="{{ route('articles.show', $item) }}" rel="{{ $key === 'previous' ? 'prev' : 'next' }}"
                                    @class(['group flex flex-col gap-1.5 rounded-(--radius-card) border border-forest-900/10 bg-white p-5 transition hover:border-forest-900/20 hover:shadow-(--shadow-soft)', 'sm:col-start-2 sm:text-right' => $key === 'next'])>
                                    <span @class(['inline-flex items-center gap-1.5 text-xs font-semibold tracking-[0.06em] text-forest-900/50 uppercase', 'sm:justify-end' => $key === 'next'])>
                                        @if ($key === 'previous')<x-heroicon-m-arrow-left class="h-3.5 w-3.5 transition group-hover:-translate-x-0.5" />@endif
                                        {{ $label }}
                                        @if ($key === 'next')<x-heroicon-m-arrow-right class="h-3.5 w-3.5 transition group-hover:translate-x-0.5" />@endif
                                    </span>
                                    <span class="line-clamp-2 leading-snug font-bold text-forest-950 group-hover:text-forest-700">{{ $item->title }}</span>
                                </a>
                            @endif
                        @endforeach
                    </nav>
                @endif
            </div>

            {{-- Sidebar --}}
            <aside class="flex flex-col gap-8" aria-label="{{ __('Thêm từ Campe') }}">
                @if ($latest->isNotEmpty())
                    <section aria-labelledby="latest-title">
                        <div class="flex items-center justify-between gap-3 border-b-2 border-forest-950 pb-2.5">
                            <h2 id="latest-title" class="text-base font-bold text-forest-950">{{ __('Tin mới nhất') }}</h2>
                            <a href="{{ route('articles.index') }}" class="text-xs font-semibold text-forest-700 hover:underline">{{ __('Xem tất cả') }}</a>
                        </div>
                        <ol class="divide-y divide-forest-900/8">
                            @foreach ($latest as $item)
                                <li>
                                    <a href="{{ route('articles.show', $item) }}" class="group flex gap-3.5 py-4">
                                        <span class="relative block h-16 w-20 shrink-0 overflow-hidden rounded-lg bg-forest-100">
                                            @if ($thumb = $item->coverUrl())
                                                <img src="{{ $thumb }}" alt="" loading="lazy" decoding="async" class="h-full w-full object-cover transition duration-500 group-hover:scale-105">
                                            @else
                                                <x-art.landscape :seed="$item->id + 11" :mood="\App\Support\Artwork::moodFor(null, $item->id)" :tent="false" class="h-full w-full" />
                                            @endif
                                        </span>
                                        <span class="min-w-0">
                                            @if ($item->category)<span class="block text-[0.6875rem] font-semibold tracking-wide text-ember-600 uppercase">{{ $item->category->name }}</span>@endif
                                            <span class="mt-0.5 line-clamp-2 text-sm leading-snug font-semibold text-forest-950 group-hover:text-forest-700">{{ $item->title }}</span>
                                            <time datetime="{{ $item->published_at?->toDateString() }}" class="mt-1 block text-xs text-forest-900/50">{{ $item->published_at?->timezone($tz)->format('d/m/Y') }}</time>
                                        </span>
                                    </a>
                                </li>
                            @endforeach
                        </ol>
                    </section>
                @endif

                @if ($categories->isNotEmpty())
                    <section aria-labelledby="categories-title">
                        <h2 id="categories-title" class="border-b-2 border-forest-950 pb-2.5 text-base font-bold text-forest-950">{{ __('Chuyên mục') }}</h2>
                        <ul class="mt-2">
                            @foreach ($categories as $cat)
                                <li>
                                    <a href="{{ route('articles.category', $cat) }}" @class(['flex items-center justify-between gap-3 rounded-lg px-2 py-2 text-sm transition hover:bg-forest-50', 'font-semibold text-forest-950' => $article->category?->is($cat), 'text-forest-900/75' => ! $article->category?->is($cat)])>
                                        <span>{{ $cat->name }}</span>
                                        <span class="rounded-full bg-forest-900/6 px-2 py-0.5 text-xs tabular-nums text-forest-900/60">{{ $cat->articles_count }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                <div class="lg:sticky lg:top-[calc(var(--site-header-h)+2rem)]">
                    <section class="relative overflow-hidden rounded-(--radius-card) bg-forest-900 p-6 text-ivory-50 shadow-(--shadow-soft)" aria-labelledby="plan-title">
                        <x-art.landscape :seed="$article->id % 97" mood="dusk" :tent="true" class="pointer-events-none absolute inset-0 opacity-25" aria-hidden="true" />
                        <div class="relative">
                            <p class="text-xs font-semibold tracking-[0.08em] text-ember-300 uppercase">{{ $article->branch?->name ?? __('Campe') }}</p>
                            <h2 id="plan-title" class="mt-2 text-xl leading-snug font-bold">{{ __('Lên kế hoạch cho chuyến đi tiếp theo') }}</h2>
                            <p class="mt-2 text-sm leading-relaxed text-ivory-100/80">{{ __('Xem lều, phòng còn trống và giá theo ngày bạn chọn.') }}</p>
                            <a href="{{ $ctaHref }}" class="btn btn-accent mt-5 w-full">{{ __('Xem chỗ trống') }} <x-heroicon-m-arrow-right class="h-4 w-4" /></a>
                        </div>
                    </section>
                </div>
            </aside>
        </div>
    </article>

    @if ($related->isNotEmpty())
        <section class="border-t border-forest-900/8 bg-ivory-100/60 py-12 sm:py-16" aria-labelledby="related-title">
            <div class="container-campe">
                <div class="flex items-end justify-between gap-4">
                    <div>
                        <p class="eyebrow">{{ __('Đọc tiếp') }}</p>
                        <h2 id="related-title" class="mt-1 text-display-md">{{ __('Bài viết liên quan') }}</h2>
                    </div>
                    <a href="{{ route('articles.index') }}" class="btn btn-secondary hidden shrink-0 sm:inline-flex">{{ __('Tất cả bài viết') }} <x-heroicon-m-arrow-right class="h-4 w-4" /></a>
                </div>
                <div class="mt-6 grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3 lg:gap-6">
                    @foreach ($related as $item)
                        <x-article.card :article="$item" heading-level="h3" />
                    @endforeach
                </div>
            </div>
        </section>
    @endif
</x-layouts.app>
