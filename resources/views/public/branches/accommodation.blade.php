@php
    use App\Support\PublicSeo;
    $url = route('branches.accommodation', ['branch' => $branch, 'stay' => $stay->slug]);
    $photos = $stay->photoUrls();
    $description = PublicSeo::description($stay->description, __('Xem ảnh, sức chứa và tiện nghi của :stay tại :branch.', ['stay' => $stay->name, 'branch' => $branch->name]));
@endphp
<x-layouts.app :title="$stay->name.' · '.$branch->name" :description="$description" :og-image="$photos[0] ?? $branch->seoImageUrl()"
    :canonical="$url" :noindex="(bool) $branch->seo_noindex" header-variant="forest">
    <x-slot:head>
        <x-seo.schema :data="array_filter([
            '@context' => 'https://schema.org', '@type' => 'Accommodation', 'name' => $stay->name,
            'url' => PublicSeo::canonical($url), 'description' => $description, 'image' => $photos,
            'occupancy' => ['@type' => 'QuantitativeValue', 'maxValue' => $stay->max_guests],
            'containedInPlace' => ['@type' => 'Campground', '@id' => PublicSeo::canonical(route('branches.show', $branch))],
        ])" />
        <x-seo.schema :data="PublicSeo::breadcrumbs([
            __('Trang chủ') => route('home'), $branch->name => route('branches.show', $branch),
            __('Chỗ nghỉ') => route('branches.rooms', $branch), $stay->name => $url,
        ])" />
    </x-slot:head>

    <section class="container-campe pt-(--site-header-h) pb-14">
        <div class="py-7">
            <a class="text-sm font-medium underline" href="{{ route('branches.rooms', $branch) }}">{{ __('Chỗ nghỉ tại :name', ['name' => $branch->name]) }}</a>
            <h1 class="mt-2 text-display-md">{{ $stay->name }}</h1>
            <p class="mt-2 text-sm text-forest-900/70">{{ $branch->name }} · {{ $branch->province->name }}</p>
        </div>
        <div class="grid gap-7 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
            <div class="overflow-hidden rounded-(--radius-card) border border-forest-900/10 bg-white">
                <x-branch.stay-photos :stay="$stay" :mood="\App\Support\Artwork::moodFor(null, $stay->id)" :thumbnails="true" />
            </div>
            <div class="card min-w-0 p-6">
                <h2 class="text-xl">{{ __('Thông tin chỗ nghỉ') }}</h2>
                <p class="mt-2 text-sm text-forest-900/75">
                    {{ __('Tối đa :count khách', ['count' => $stay->max_guests]) }}
                    @if ($stay->bed_configuration) · {{ $stay->bed_configuration }} @endif
                    @if ($stay->size_sqm) · {{ $stay->size_sqm }} m² @endif
                </p>
                @if ($stay->description)<p class="mt-4 whitespace-pre-line">{{ $stay->description }}</p>@endif
                @if ($stay->amenities->isNotEmpty())
                    <ul class="mt-4 flex flex-wrap gap-2" aria-label="{{ __('Tiện nghi') }}">
                        @foreach ($stay->amenities as $amenity)
                            <li class="rounded-full bg-forest-50 px-3 py-1 text-sm">{{ $amenity->name }}</li>
                        @endforeach
                    </ul>
                @endif
                @if ($branch->isBookable())
                    <p class="mt-6 font-semibold">{{ __('Giá tham khảo / đêm') }} · {{ format_money($stay->base_price) }}</p>
                    <a class="btn btn-primary mt-3" href="{{ route('branches.rooms', ['branch' => $branch, 'stay' => $stay->kind->value]).'#stay-'.$stay->slug }}">{{ __('Kiểm tra chỗ trống') }}</a>
                @endif
            </div>
        </div>
    </section>
</x-layouts.app>
