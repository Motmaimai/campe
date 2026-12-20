{{-- Normal images sit in the reading column; wide/full ones run edge to edge on phones. --}}
<figure @class(['w-full' => $data['width'] === 'normal', '-mx-5 sm:mx-0' => $data['width'] !== 'normal'])>
    <img src="{{ \App\Services\Content\ArticleRenderer::imageUrl($data['image']) }}" alt="{{ $data['alt'] ?? '' }}" loading="lazy" decoding="async"
        @class(['w-full object-cover', 'rounded-(--radius-card)' => $data['width'] === 'normal', 'sm:rounded-(--radius-card)' => $data['width'] !== 'normal'])>
    @if ($data['caption'])
        <figcaption @class(['mt-2 text-sm text-forest-900/60', 'px-5 sm:px-0' => $data['width'] !== 'normal'])>{{ $data['caption'] }}</figcaption>
    @endif
</figure>
