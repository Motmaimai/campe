@props([
    'title' => null,
    'description' => 'Campe — điểm đến cắm trại và cà phê trên khắp Việt Nam. Tham quan 3D, đặt lều, nhà gỗ, glamping và gọi đồ uống tới tận khu cắm trại.',
    'canonical' => null,
    'ogImage' => null,
    'noindex' => false,
    'overlayHeader' => false,
    'headerVariant' => 'light',
])
@php
    $brand = config('campe.brand.name');
    $fullTitle = $title ? "{$title} · {$brand}" : "{$brand} — ".__('Đặt chỗ cắm trại & glamping tại Việt Nam');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $fullTitle }}</title>
    <meta name="description" content="{{ $description }}">
    <link rel="canonical" href="{{ $canonical ?? url()->current() }}">
    @if ($noindex)
        <meta name="robots" content="noindex, nofollow">
    @endif
    <meta property="og:site_name" content="{{ $brand }}">
    <meta property="og:title" content="{{ $fullTitle }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ $canonical ?? url()->current() }}">
    <meta property="og:type" content="website">
    <meta property="og:locale" content="{{ str_replace('-', '_', app()->getLocale()) === 'vi' ? 'vi_VN' : app()->getLocale() }}">
    @if ($ogImage)
        <meta property="og:image" content="{{ $ogImage }}">
    @endif
    <meta name="theme-color" content="#1f3d2f">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    <script>window.CampeMapConfig = @js(['styleUrl' => config('campe.map.style_url'), 'tileUrl' => config('campe.map.tile_url'), 'attribution' => config('campe.map.attribution')]);</script>
    {{ $head ?? '' }}
</head>
<body class="min-h-screen flex flex-col" style="--site-header-h: {{ config('campe.demo_mode') ? '6.25rem' : '4.5rem' }}">
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[100] btn btn-light">{{ __('Bỏ qua đến nội dung') }}</a>

    <x-site.header :overlay="$overlayHeader" :variant="$headerVariant" />

    <main id="main" class="flex-1" tabindex="-1">
        @if (session('status'))
            <div class="container-campe pt-28" role="status">
                <p class="rounded-xl border border-forest-700/20 bg-forest-50 px-4 py-3 text-sm text-forest-900">{{ session('status') }}</p>
            </div>
        @endif
        @if ($errors->has('domain'))
            <div class="container-campe pt-28" role="alert">
                <p class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $errors->first('domain') }}</p>
            </div>
        @endif
        {{ $slot }}
    </main>

    <x-site.footer />

    @livewireScriptConfig
</body>
</html>
