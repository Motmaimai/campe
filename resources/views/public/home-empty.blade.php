{{-- Homepage when no branch is publicly visible yet. No placeholder branches or prices. --}}
<x-layouts.app header-variant="forest" :title="$config->seoTitle" :description="$config->seoDescription" :canonical="url('/')" :og-image="$config->seoImageUrl() ?? $config->heroImageUrl()">
    <section class="relative isolate flex min-h-[36rem] items-center overflow-hidden bg-forest-950 pt-(--site-header-h) text-ivory-50" aria-labelledby="hero-title">
        <div class="absolute inset-0 -z-10">
            @if ($image = $config->heroImageUrl())
                <img src="{{ $image }}" alt="" class="h-full w-full object-cover opacity-60">
            @else
                <x-art.landscape :seed="5" mood="dusk" class="h-full w-full opacity-70" />
            @endif
        </div>
        <div class="container-campe py-20">
            <p class="text-sm font-semibold tracking-[0.12em] text-ember-300 uppercase">{{ config('campe.brand.name') }}</p>
            <h1 id="hero-title" class="mt-3 max-w-2xl text-display-xl text-white">{{ $config->heroTitle ?? __('Những điểm đến Campe đầu tiên sắp mở cửa') }}</h1>
            <p class="mt-4 max-w-xl text-lg text-ivory-100/85">{{ $config->heroSubtitle ?? __('Chúng tôi đang hoàn thiện chỗ ở và quầy cà phê. Đặt chỗ trực tuyến sẽ mở ngay khi điểm đến sẵn sàng đón khách.') }}</p>
            @if ($config->ctaLabel && $config->ctaUrl)
                <a href="{{ \App\Support\PublicSeo::internalLink($config->ctaUrl) }}" class="btn btn-light mt-8">{{ $config->ctaLabel }}</a>
            @endif
        </div>
    </section>
</x-layouts.app>
