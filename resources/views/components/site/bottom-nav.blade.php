{{--
    Mobile app-style navigation (hidden from lg up). When the guest is staying
    somewhere right now, "Lưu trú" jumps straight to that stay.
--}}
@php
    $user = auth()->user();
    $items = [
        ['label' => __('Trang chủ'), 'icon' => 'home', 'href' => route('home'), 'active' => request()->routeIs('home')],
        ['label' => __('Đặt chỗ'), 'icon' => 'magnifying-glass', 'href' => route('destinations.index'), 'active' => request()->routeIs('destinations.*', 'branches.*', 'search', 'checkout.stay')],
    ];
    if ($user === null || $user->canAccessCustomerArea()) {
        $stay = $user ? app(\App\Services\Stay\StayLocator::class)->currentFor($user) : null;
        $items[] = ['label' => __('Đơn hàng'), 'icon' => 'shopping-bag', 'href' => route('orders.index'), 'active' => request()->routeIs('orders.*', 'checkout.order')];
        $items[] = ['label' => __('Lưu trú'), 'icon' => 'map', 'href' => $stay ? route('reservations.show', $stay) : route('reservations.index'), 'active' => request()->routeIs('reservations.*'), 'dot' => $stay !== null];
        $items[] = ['label' => __('Tài khoản'), 'icon' => 'user-circle', 'href' => route('account'), 'active' => request()->routeIs('account')];
    } elseif ($user->canAccessStaffPortal()) {
        $items[1]['label'] = __('Điểm đến');
        $items[] = ['label' => __('Vận hành'), 'icon' => 'clipboard-document-list', 'href' => route('staff.dashboard'), 'active' => false];
        if ($user->role->canAccessAdmin()) {
            $items[] = ['label' => __('Quản trị'), 'icon' => 'cog-6-tooth', 'href' => url('/admin'), 'active' => false];
        }
    }
@endphp
<nav aria-label="{{ __('Điều hướng nhanh') }}"
     class="fixed inset-x-0 bottom-0 z-50 border-t border-forest-900/10 bg-white/95 backdrop-blur-md lg:hidden"
     style="padding-bottom: env(safe-area-inset-bottom)">
    <ul @class(['mx-auto grid h-16 max-w-xl', 'grid-cols-2' => count($items) === 2, 'grid-cols-3' => count($items) === 3, 'grid-cols-4' => count($items) === 4, 'grid-cols-5' => count($items) === 5])>
        @foreach ($items as $item)
            <li>
                <a href="{{ $item['href'] }}" @if ($item['active']) aria-current="page" @endif
                   @class(['relative flex h-full flex-col items-center justify-center gap-0.5 text-[0.68rem] font-medium transition',
                           'text-forest-800' => $item['active'], 'text-forest-900/55 hover:text-forest-800' => ! $item['active']])>
                    @if ($item['active'])<span class="absolute top-0 h-0.5 w-8 rounded-full bg-ember-500" aria-hidden="true"></span>@endif
                    <span class="relative">
                        <x-dynamic-component :component="'heroicon-'.($item['active'] ? 's' : 'o').'-'.$item['icon']" class="h-6 w-6" />
                        @if ($item['dot'] ?? false)<span class="absolute -top-0.5 -right-1 h-2.5 w-2.5 rounded-full bg-ember-500 ring-2 ring-white" aria-hidden="true"></span>@endif
                    </span>
                    {{ $item['label'] }}
                    @if ($item['dot'] ?? false)<span class="sr-only">{{ __('(đang lưu trú)') }}</span>@endif
                </a>
            </li>
        @endforeach
    </ul>
</nav>
