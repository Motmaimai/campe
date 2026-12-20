{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
    @foreach ($urls ?? [] as $url)
        <url><loc>{{ \App\Support\PublicSeo::canonical($url) }}</loc></url>
    @endforeach
    @foreach ($branches ?? [] as $branch)
        <url><loc>{{ \App\Support\PublicSeo::canonical(route('branches.show', $branch)) }}</loc><lastmod>{{ $branch->updated_at->toAtomString() }}</lastmod></url>
        <url><loc>{{ \App\Support\PublicSeo::canonical(route('branches.rooms', $branch)) }}</loc></url>
        <url><loc>{{ \App\Support\PublicSeo::canonical(route('branches.menu', $branch)) }}</loc></url>
        @if ($branch->hasPublishedScene())
            <url><loc>{{ \App\Support\PublicSeo::canonical(route('branches.experience', $branch)) }}</loc></url>
        @endif
    @endforeach
    @foreach ($stays ?? [] as $stay)
        <url><loc>{{ \App\Support\PublicSeo::canonical(route('branches.accommodation', ['branch' => $stay->branch, 'stay' => $stay->slug])) }}</loc><lastmod>{{ $stay->updated_at->toAtomString() }}</lastmod></url>
    @endforeach
    @foreach ($articles ?? [] as $article)
        <url><loc>{{ \App\Support\PublicSeo::canonical(route('articles.show', $article)) }}</loc><lastmod>{{ $article->updated_at->toAtomString() }}</lastmod></url>
    @endforeach
</urlset>
