@php($img = \App\Services\Content\ArticleRenderer::imageUrl($data['image']))
<section class="grid w-full items-center gap-6 md:grid-cols-2 md:gap-8">
    @if ($img)
        <img src="{{ $img }}" alt="{{ $data['alt'] ?? '' }}" loading="lazy" decoding="async"
            @class(['aspect-[4/3] w-full rounded-(--radius-card) object-cover', 'md:order-last' => $data['image_position'] === 'right'])>
    @endif
    <div class="min-w-0">
        @if ($data['heading'])<h2 @isset($data['anchor']) id="{{ $data['anchor'] }}" @endisset class="scroll-mt-28 text-2xl leading-tight font-bold text-forest-950">{{ $data['heading'] }}</h2>@endif
        @if ($data['content'])<div class="article-prose mt-3">{!! $data['content'] !!}</div>@endif
    </div>
</section>
