@props([
    'title' => null,
    'description' => null,
    'canonical' => null,
    'ogImage' => null,
    'ogType' => 'website',
    'noindex' => false,
    'robots' => null,
    'overlayHeader' => false,
    'headerVariant' => 'light',
    'bottomNav' => true,
])
@php
    $siteSeo = app(\App\Services\Content\HomepageSettingsService::class)->current();
    $description = \App\Support\PublicSeo::description($description, $siteSeo->siteDescription);
    $brand = config('campe.brand.name');
    $fullTitle = filled($title) ? trim($title).' · '.$brand : $brand.' — '.__('Đặt chỗ cắm trại & glamping tại Việt Nam');
    $canonical = \App\Support\PublicSeo::canonical($canonical ?? url()->current());
    $robots = $noindex || ! app()->isProduction() || config('campe.demo_mode')
        ? 'noindex, nofollow' : ($robots ?? 'index, follow');
    $ogImage = filled($ogImage) ? $ogImage : ($siteSeo->siteImageUrl() ?? config('campe.seo.og_image'));
    $bottomNav = $bottomNav && ! request()->routeIs('qr.menu', 'qr.checkout', 'qr.orders.track');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $fullTitle }}</title>
    <meta name="description" content="{{ $description }}">
    <link rel="canonical" href="{{ $canonical }}">
    <meta name="robots" content="{{ $robots }}">
    <meta property="og:site_name" content="{{ $brand }}">
    <meta property="og:title" content="{{ $fullTitle }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ $canonical }}">
    <meta property="og:type" content="{{ $ogType }}">
    <meta property="og:locale" content="{{ str_replace('-', '_', app()->getLocale()) === 'vi' ? 'vi_VN' : app()->getLocale() }}">
    @if ($ogImage)
        <meta property="og:image" content="{{ $ogImage }}">
        <meta name="twitter:image" content="{{ $ogImage }}">
    @endif
    <meta name="twitter:card" content="{{ $ogImage ? 'summary_large_image' : 'summary' }}">
    <meta name="twitter:title" content="{{ $fullTitle }}">
    <meta name="twitter:description" content="{{ $description }}">
    @if (request()->routeIs('home'))
        @if ($verification = $siteSeo->googleVerification ?? config('campe.seo.google_verification'))
            <meta name="google-site-verification" content="{{ $verification }}">
        @endif
        <x-seo.schema :data="['@context' => 'https://schema.org', '@graph' => [
            array_filter(['@type' => 'Organization', '@id' => $canonical.'#organisation', 'name' => $brand, 'url' => $canonical,
                'sameAs' => array_values(config('campe.brand.social', []))]),
            ['@type' => 'WebSite', 'name' => $brand, 'url' => $canonical, 'inLanguage' => 'vi', 'publisher' => ['@id' => $canonical.'#organisation']],
        ]]" />
    @endif
    <meta name="theme-color" content="#1f3d2f">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    <script>window.CampeMapConfig = @js(['styleUrl' => config('campe.map.style_url'), 'tileUrl' => config('campe.map.tile_url'), 'attribution' => config('campe.map.attribution')]);</script>
    {{ $head ?? '' }}
</head>
@php
    // Set by <x-checkout.header>: the page brings its own app bar, so phones skip the marketing header and footer.
    $appShell = (bool) request()->attributes->get('campe.app_shell');
@endphp
<body @class(['min-h-screen flex flex-col', 'has-bottom-nav' => $bottomNav, 'app-shell' => $appShell]) style="--site-header-h: {{ config('campe.demo_mode') ? '6.25rem' : '4.5rem' }}">
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[100] btn btn-light">{{ __('Bỏ qua đến nội dung') }}</a>

    <div @class(['max-lg:hidden' => $appShell])><x-site.header :overlay="$overlayHeader" :variant="$headerVariant" /></div>

    <main id="main" class="flex-1" tabindex="-1">
        {{-- Flash messages float under the header so they never push page bands around. --}}
        @if (session('status') || $errors->has('domain'))
            <div x-data="{ show: true }" @if (! $errors->has('domain')) x-init="setTimeout(() => show = false, 7000)" @endif x-show="show" x-transition.opacity
                 class="pointer-events-none fixed inset-x-0 top-[calc(var(--site-header-h)+0.75rem)] z-40 px-4">
                <div @class([
                        'pointer-events-auto mx-auto flex max-w-lg items-start gap-3 rounded-xl border px-4 py-3 text-sm shadow-(--shadow-lift)',
                        'border-red-200 bg-red-50 text-red-800' => $errors->has('domain'),
                        'border-forest-700/20 bg-white text-forest-900' => ! $errors->has('domain'),
                     ]) @if ($errors->has('domain')) role="alert" @else role="status" @endif>
                    @if ($errors->has('domain'))
                        <x-heroicon-m-exclamation-circle class="mt-px h-5 w-5 shrink-0" />
                        <p class="flex-1">{{ __($errors->first('domain')) }}</p>
                    @else
                        <x-heroicon-m-check-circle class="mt-px h-5 w-5 shrink-0 text-forest-600" />
                        <p class="flex-1">{{ __(session('status')) }}</p>
                    @endif
                    <button type="button" @click="show = false" class="-m-1 rounded p-1 opacity-60 hover:opacity-100" aria-label="{{ __('Đóng') }}"><x-heroicon-m-x-mark class="h-4 w-4" /></button>
                </div>
            </div>
        @endif
        {{ $slot }}
    </main>

    <div @class(['max-lg:hidden' => $appShell])><x-site.footer /></div>

    @if ($bottomNav)
        <x-site.bottom-nav />
    @endif

    @livewireScriptConfig
    @if (config('campe.analytics.enabled') && request()->routeIs('home', 'search', 'destinations.index', 'branches.show', 'branches.rooms', 'branches.accommodation', 'checkout.stay'))
        {{-- Measurement runs by default; this panel stays closed and is opened only from the footer link "Cài đặt đo lường". --}}
        <div class="pointer-events-none fixed right-3 bottom-[calc(var(--bottom-nav-h,0px)+0.75rem)] left-3 z-50 flex flex-col items-end gap-2 text-sm sm:right-6 sm:left-auto sm:w-96" data-campe-analytics
             data-events="{{ route('analytics.events') }}" data-consent="{{ route('analytics.consent') }}"
             data-allowed="{{ session('analytics.consent') === false ? 'no' : 'yes' }}">
            <div id="analytics-choices" role="region" aria-labelledby="analytics-heading"
                 class="pointer-events-auto w-full rounded-2xl border border-forest-900/15 bg-white p-4 shadow-(--shadow-lift)" hidden>
                <h2 id="analytics-heading" class="font-semibold text-forest-950">{{ __('Cài đặt đo lường') }}</h2>
                <p class="mt-1.5 text-forest-900/75">{{ __('Campe đo lượt xem và hành trình đặt chỗ (ẩn danh, không gồm thông tin cá nhân) để cải thiện website. Bạn có thể tắt trên trình duyệt này.') }}</p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <button type="button" class="btn btn-primary btn-sm" data-analytics-choice="yes">{{ __('Tiếp tục đo') }}</button>
                    <button type="button" class="btn btn-secondary btn-sm" data-analytics-choice="no">{{ __('Tắt đo lường') }}</button>
                </div>
                <p role="status" class="text-xs not-empty:mt-2" data-analytics-status></p>
            </div>
            <button type="button" class="btn btn-secondary btn-sm pointer-events-auto bg-white shadow-sm" data-analytics-settings aria-controls="analytics-choices"
                    hidden aria-expanded="false">{{ __('Đóng') }}</button>
        </div>
    @endif
</body>
</html>
