{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
    <url><loc>{{ route('home') }}</loc><changefreq>weekly</changefreq><priority>1.0</priority></url>
    <url><loc>{{ route('destinations.index') }}</loc><changefreq>weekly</changefreq><priority>0.9</priority></url>
    @foreach ($provinces as $province)
        <url><loc>{{ route('destinations.province', $province) }}</loc><changefreq>weekly</changefreq><priority>0.8</priority></url>
    @endforeach
    @foreach ($branches as $branch)
        <url><loc>{{ route('branches.show', $branch) }}</loc><lastmod>{{ $branch->updated_at->toAtomString() }}</lastmod><priority>0.8</priority></url>
        <url><loc>{{ route('branches.rooms', $branch) }}</loc><priority>0.6</priority></url>
        <url><loc>{{ route('branches.menu', $branch) }}</loc><priority>0.5</priority></url>
        @if ($branch->scene?->status === \App\Enums\Experience\SceneStatus::Published)
            <url><loc>{{ route('branches.experience', $branch) }}</loc><priority>0.6</priority></url>
        @endif
    @endforeach
    <url><loc>{{ route('policies') }}</loc><priority>0.3</priority></url>
</urlset>
