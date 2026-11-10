@props(['overlay' => false])
@php
    $links = [
        ['Điểm đến', route('destinations.index'), request()->routeIs('destinations.*')],
        ['Chỗ ở', route('destinations.index').'#stays', false],
        ['Câu chuyện của chúng tôi', route('home').'#story', false],
    ];
@endphp
<header x-data="siteHeader" class="fixed inset-x-0 top-0 z-50 transition-colors duration-300"
        :class="(solid || menuOpen || {{ $overlay ? 'false' : 'true' }}) ? 'bg-ivory-50/92 backdrop-blur-md shadow-[0_1px_0_rgb(13_25_18/0.08)] text-forest-950' : 'bg-transparent text-ivory-50'">
    @if (config('campe.demo_mode'))
        <x-site.demo-ribbon />
    @endif
    <nav class="container-campe flex h-18 items-center justify-between gap-6" aria-label="Chính">
        <a href="{{ route('home') }}" class="rounded-lg" aria-label="Trang chủ Campe">
            <x-site.logo />
        </a>

        <ul class="hidden items-center gap-1 md:flex">
            @foreach ($links as [$label, $href, $active])
                <li>
                    <a href="{{ $href }}" @class(['rounded-full px-4 py-2 text-sm font-medium transition hover:bg-current/10', 'underline decoration-ember-500 decoration-2 underline-offset-8' => $active]) @if ($active) aria-current="page" @endif>{{ $label }}</a>
                </li>
            @endforeach
        </ul>

        <div class="hidden items-center gap-2 md:flex">
            @auth
                @if (auth()->user()->role->canAccessAdmin())
                    <a href="{{ url('/admin') }}" class="rounded-full px-4 py-2 text-sm font-medium hover:bg-current/10">Quản trị</a>
                @endif
                <a href="{{ route('account') }}" class="rounded-full px-4 py-2 text-sm font-medium hover:bg-current/10">Chuyến đi của tôi</a>
            @else
                <a href="{{ route('login') }}" class="rounded-full px-4 py-2 text-sm font-medium hover:bg-current/10">Đăng nhập</a>
            @endauth
            <a href="{{ route('destinations.index') }}" class="btn btn-accent">Tìm chỗ ở</a>
        </div>

        <button type="button" class="rounded-full p-2 md:hidden" @click="menuOpen = !menuOpen" :aria-expanded="menuOpen.toString()" aria-controls="mobile-menu">
            <span class="sr-only">Menu</span>
            <x-heroicon-o-bars-3 class="h-6 w-6" x-show="!menuOpen" />
            <x-heroicon-o-x-mark class="h-6 w-6" x-show="menuOpen" x-cloak />
        </button>
    </nav>

    <div id="mobile-menu" x-show="menuOpen" x-cloak x-transition.opacity class="border-t border-forest-900/10 md:hidden">
        <ul class="container-campe grid gap-1 py-4">
            @foreach ($links as [$label, $href])
                <li><a href="{{ $href }}" class="block rounded-xl px-3 py-3 font-medium hover:bg-forest-900/5">{{ $label }}</a></li>
            @endforeach
            @auth
                <li><a href="{{ route('account') }}" class="block rounded-xl px-3 py-3 font-medium hover:bg-forest-900/5">Chuyến đi của tôi</a></li>
            @else
                <li><a href="{{ route('login') }}" class="block rounded-xl px-3 py-3 font-medium hover:bg-forest-900/5">Đăng nhập</a></li>
            @endauth
            <li class="pt-2"><a href="{{ route('destinations.index') }}" class="btn btn-accent w-full">Tìm chỗ ở</a></li>
        </ul>
    </div>
</header>
