{{-- variant: "light" (default, solid ivory), "forest" (solid brand green), or overlay=true (transparent over a hero until scrolled). --}}
@props(['overlay' => false, 'variant' => 'light'])
@php
    $links = [
        [__('Điểm đến'), route('destinations.index'), request()->routeIs('destinations.*')],
        [__('Chỗ ở'), route('home').'#stays', false],
        [__('Đồ uống'), route('home').'#coffee', false],
        [__('Tin tức'), route('articles.index'), request()->routeIs('articles.*')],
    ];
    $forest = $variant === 'forest';
    $user = auth()->user();
    $showAccountLinks = ! request()->routeIs('qr.menu', 'qr.checkout', 'qr.orders.track');
    $areaLinks = [];
    if ($user?->canAccessCustomerArea()) {
        $areaLinks[] = [__('Chuyến đi của tôi'), route('account'), 'user-circle'];
    }
    if ($user?->canAccessStaffPortal()) {
        $areaLinks[] = [__('Vận hành'), route('staff.dashboard'), 'clipboard-document-list'];
        if ($user->role->canAccessAdmin()) {
            $areaLinks[] = [__('Quản trị'), url('/admin'), 'cog-6-tooth'];
        }
    }
@endphp
{{-- Colours are server-rendered for the unscrolled state and switched by
     `data-solid`, so the header never flashes unstyled before Alpine boots. --}}
<header x-data="siteHeader" @class([
        'fixed inset-x-0 top-0 z-50 transition-colors duration-300',
        'bg-forest-900 text-ivory-50 data-[solid=true]:shadow-[0_1px_0_rgb(0_0_0/0.25)]' => $forest,
        'bg-transparent text-ivory-50 data-[solid=true]:bg-ivory-50/95 data-[solid=true]:text-forest-950 data-[solid=true]:shadow-[0_1px_0_rgb(13_25_18/0.08)] data-[solid=true]:backdrop-blur-md' => ! $forest && $overlay,
        'bg-ivory-50/95 text-forest-950 shadow-[0_1px_0_rgb(13_25_18/0.08)] backdrop-blur-md' => ! $forest && ! $overlay,
    ])
    @if ($forest)
        :data-solid="solid"
    @elseif ($overlay)
        :data-solid="solid || menuOpen"
    @endif>
    @if (config('campe.demo_mode'))
        <x-site.demo-ribbon />
    @endif
    <nav class="container-campe flex h-18 items-center justify-between gap-6" aria-label="{{ __('Điều hướng chính') }}">
        <a href="{{ route('home') }}" class="rounded-lg" aria-label="{{ __('Trang chủ Campe') }}">
            <x-site.logo :light="$forest" />
        </a>

        <ul class="hidden items-center gap-1 md:flex">
            @foreach ($links as [$label, $href, $active])
                <li>
                    <a href="{{ $href }}" @class(['rounded-full px-4 py-2 text-sm font-medium transition hover:bg-current/10', 'bg-current/10' => $active]) @if ($active) aria-current="page" @endif>{{ $label }}</a>
                </li>
            @endforeach
        </ul>

        <div class="hidden items-center gap-2 md:flex">
            @if ($showAccountLinks)
            @auth
                @foreach ($areaLinks as [$label, $href, $icon])
                    <a href="{{ $href }}" class="inline-flex items-center gap-2 rounded-full px-3 py-2 text-sm font-medium hover:bg-current/10">
                        <x-dynamic-component :component="'heroicon-o-'.$icon" class="h-5 w-5" aria-hidden="true" /> {{ $label }}
                    </a>
                @endforeach
            @else
                <a href="{{ route('login') }}" class="rounded-full px-4 py-2 text-sm font-medium hover:bg-current/10">{{ __('Đăng nhập') }}</a>
                <a href="{{ route('register') }}" @class(['btn btn-sm', 'btn-light' => $forest, 'btn-primary' => ! $forest])>{{ __('Đăng ký') }}</a>
            @endauth
            @endif
        </div>

        <button type="button" class="rounded-full p-2 md:hidden" @click="menuOpen = !menuOpen" :aria-expanded="menuOpen.toString()" aria-controls="mobile-menu">
            <span class="sr-only">{{ __('Mở menu') }}</span>
            <x-heroicon-o-bars-3 class="h-6 w-6" x-show="!menuOpen" />
            <x-heroicon-o-x-mark class="h-6 w-6" x-show="menuOpen" x-cloak />
        </button>
    </nav>

    <div id="mobile-menu" x-show="menuOpen" x-cloak x-transition.opacity @class(['border-t md:hidden', 'border-ivory-50/10' => $forest, 'border-forest-900/10' => ! $forest])>
        <ul class="container-campe grid gap-1 py-4">
            @foreach ($links as [$label, $href])
                <li><a href="{{ $href }}" class="block rounded-xl px-3 py-3 font-medium hover:bg-current/10">{{ $label }}</a></li>
            @endforeach
            @if ($showAccountLinks)
            @auth
                @foreach ($areaLinks as [$label, $href])
                    <li><a href="{{ $href }}" class="block rounded-xl px-3 py-3 font-medium hover:bg-current/10">{{ $label }}</a></li>
                @endforeach
            @else
                <li><a href="{{ route('login') }}" class="block rounded-xl px-3 py-3 font-medium hover:bg-current/10">{{ __('Đăng nhập') }}</a></li>
                <li class="pt-2"><a href="{{ route('register') }}" class="btn btn-accent w-full">{{ __('Đăng ký') }}</a></li>
            @endauth
            @endif
        </ul>
    </div>
</header>
