@php($img = \App\Services\Content\ArticleRenderer::imageUrl($data['image']))
<section class="relative isolate -mx-5 overflow-hidden bg-forest-900 text-ivory-50 sm:mx-0 sm:rounded-(--radius-card)">
    @if ($img)
        <img src="{{ $img }}" alt="{{ $data['alt'] ?? '' }}" class="absolute inset-0 -z-10 h-full w-full object-cover" loading="lazy" decoding="async">
        <div class="absolute inset-0 -z-10 bg-gradient-to-t from-forest-950/85 via-forest-950/45 to-forest-950/10" aria-hidden="true"></div>
    @else
        <x-art.landscape :seed="crc32($data['heading'] ?? '') % 97" mood="dusk" class="absolute inset-0 -z-10 opacity-60" />
    @endif
    <div class="flex min-h-[20rem] flex-col justify-end px-5 py-10 sm:min-h-[24rem] sm:px-10 sm:py-12">
        <h2 class="max-w-2xl text-[1.75rem] leading-[1.22] font-bold sm:text-display-md">{{ $data['heading'] }}</h2>
        @if ($data['subheading'])<p class="mt-3 max-w-xl text-base text-ivory-100/85 sm:text-lg">{{ $data['subheading'] }}</p>@endif
        @if ($data['cta_label'] && $data['cta_url'])
            <a href="{{ \App\Support\PublicSeo::internalLink($data['cta_url']) }}" class="btn btn-accent btn-lg mt-6 self-start">{{ $data['cta_label'] }} <x-heroicon-m-arrow-right class="h-5 w-5" /></a>
        @endif
    </div>
</section>
