@php
    $stay = app(\App\Services\Stay\StayLocator::class)->currentFor($user);
    $firstName = \Illuminate\Support\Str::afterLast(trim($user->name), ' ');
    $menu = [
        [__('Chuyến đi của tôi'), __('Đặt chỗ, nhận và trả phòng, thanh toán'), route('reservations.index'), 'heroicon-o-map'],
        [__('Đơn đồ uống'), __('Theo dõi đơn, hóa đơn'), route('orders.index'), 'heroicon-o-shopping-bag'],
        [__('Hồ sơ cá nhân'), __('Họ tên, số điện thoại'), route('account.profile'), 'heroicon-o-user'],
        [__('Đổi mật khẩu'), null, route('account.profile').'#doi-mat-khau', 'heroicon-o-lock-closed'],
        [__('Chính sách & điều khoản'), null, route('policies'), 'heroicon-o-shield-check'],
    ];
@endphp
<x-layouts.app :title="__('Tài khoản')" :noindex="true" header-variant="forest">
    <x-checkout.header :title="__('Xin chào, :name', ['name' => $firstName])" :back="route('home')" :back-label="__('Về trang chủ')" />

    <div class="container-campe mt-1 grid grid-cols-1 gap-6 pb-10 lg:mt-4 lg:grid-cols-12">
        <div class="grid min-w-0 grid-cols-1 content-start gap-5 lg:col-span-8">
            {{-- Profile card (phones) --}}
            <a href="{{ route('account.profile') }}" class="card flex items-center gap-4 p-4 lg:hidden">
                <span class="grid size-14 shrink-0 place-items-center rounded-full bg-forest-800 text-xl font-bold text-ivory-50" aria-hidden="true">{{ mb_strtoupper(mb_substr($firstName, 0, 1)) }}</span>
                <span class="min-w-0 flex-1">
                    <span class="block truncate font-bold">{{ $user->name }}</span>
                    <span class="block truncate text-sm text-forest-900/60">{{ $user->email }}</span>
                    <span class="block text-sm text-forest-900/60">{{ $user->phone ?: __('Chưa có số điện thoại') }}</span>
                </span>
                <x-heroicon-m-chevron-right class="size-5 shrink-0 text-forest-900/35" />
            </a>

            @if ($stay)
                @php $phase = $stay->stayPhase(); @endphp
                <a href="{{ route('reservations.show', $stay) }}" class="relative block overflow-hidden rounded-(--radius-card) bg-forest-800 p-5 text-ivory-50 shadow-(--shadow-lift)">
                    <x-art.landscape :seed="$stay->id" mood="dusk" :tent="true" class="absolute inset-0 opacity-25" />
                    <div class="relative">
                        <p class="text-xs font-semibold tracking-wide text-ember-300 uppercase">{{ $phase->getLabel() }}</p>
                        <p class="mt-1 text-xl font-bold text-white">{{ $stay->branch->name }}</p>
                        <p class="text-sm text-ivory-100/80">{{ vn_date($stay->check_in, short: true) }} → {{ vn_date($stay->check_out, short: true) }} · <span class="font-mono">{{ $stay->code }}</span></p>
                        <span class="btn btn-light btn-sm mt-4">{{ __('Mở chuyến đi') }} <x-heroicon-m-arrow-right class="h-4 w-4" /></span>
                    </div>
                </a>
            @endif

            <nav class="grid grid-cols-4 gap-2 sm:gap-3" aria-label="{{ __('Lối tắt') }}">
                @foreach ([
                    ['route' => 'reservations.index', 'icon' => 'heroicon-o-map', 'label' => __('Chuyến đi')],
                    ['route' => 'orders.index', 'icon' => 'heroicon-o-shopping-bag', 'label' => __('Đơn hàng')],
                    ['route' => 'destinations.index', 'icon' => 'heroicon-o-magnifying-glass', 'label' => __('Đặt chỗ mới')],
                    ['route' => 'policies', 'icon' => 'heroicon-o-shield-check', 'label' => __('Chính sách')],
                ] as $link)
                    <a href="{{ route($link['route']) }}" class="flex flex-col items-center gap-1.5 rounded-2xl px-1 py-3 text-center text-xs font-semibold transition active:scale-95 sm:rounded-(--radius-card) sm:border sm:border-forest-900/8 sm:bg-white sm:p-4 sm:text-sm sm:shadow-(--shadow-soft) sm:hover:shadow-(--shadow-lift)">
                        <span class="flex size-12 items-center justify-center rounded-2xl bg-forest-50 text-forest-700 ring-1 ring-forest-900/5"><x-dynamic-component :component="$link['icon']" class="size-6" /></span>
                        {{ $link['label'] }}
                    </a>
                @endforeach
            </nav>

            <section aria-labelledby="upcoming-title">
                <div class="flex items-center justify-between">
                    <h2 id="upcoming-title" class="text-lg font-bold">{{ __('Chuyến đi sắp tới') }}</h2>
                    <a href="{{ route('reservations.index') }}" class="-mr-2 inline-flex min-h-10 items-center px-2 text-sm font-semibold text-forest-700 hover:underline">{{ __('Xem tất cả') }}</a>
                </div>
                @forelse ($upcoming as $reservation)
                    <a href="{{ route('reservations.show', $reservation) }}" class="card mt-3 flex items-center justify-between gap-4 p-4 transition hover:shadow-(--shadow-lift)">
                        <div class="min-w-0">
                            <p class="truncate font-semibold">{{ $reservation->branch->name }}</p>
                            <p class="truncate text-sm text-forest-900/65">{{ $reservation->accommodationType->name }} · {{ vn_date($reservation->check_in, short: true) }} → {{ vn_date($reservation->check_out, short: true) }}</p>
                        </div>
                        <x-status-pill :status="$reservation->stayPhase()" />
                    </a>
                @empty
                    <x-empty-state class="mt-3" :title="__('Chưa có chuyến đi sắp tới')" icon="heroicon-o-calendar-days"><a href="{{ route('destinations.index') }}" class="font-semibold text-forest-700 underline">{{ __('Tìm điểm đến') }}</a> {{ __('cho chuyến đi tiếp theo.') }}</x-empty-state>
                @endforelse
            </section>

            <section aria-labelledby="orders-title">
                <div class="flex items-center justify-between">
                    <h2 id="orders-title" class="text-lg font-bold">{{ __('Đơn đồ uống gần đây') }}</h2>
                    <a href="{{ route('orders.index') }}" class="-mr-2 inline-flex min-h-10 items-center px-2 text-sm font-semibold text-forest-700 hover:underline">{{ __('Xem tất cả') }}</a>
                </div>
                @forelse ($orders as $order)
                    <a href="{{ route('orders.show', $order) }}" class="card mt-3 flex items-center justify-between gap-4 p-4 transition hover:shadow-(--shadow-lift)">
                        <div class="min-w-0">
                            <p class="truncate font-semibold"><span class="font-mono">{{ $order->code }}</span> · {{ $order->branch->name }}</p>
                            <p class="text-sm text-forest-900/65">{{ $order->created_at->setTimezone(config('campe.display_timezone'))->format('H:i d/m') }} · <span class="font-semibold text-forest-900 tabular-nums">{{ format_money($order->total) }}</span></p>
                        </div>
                        <x-status-pill :status="$order->status" />
                    </a>
                @empty
                    <p class="mt-3 text-sm text-forest-900/60">{{ __('Chưa có đơn hàng nào.') }}</p>
                @endforelse
            </section>
        </div>

        <aside class="grid min-w-0 grid-cols-1 content-start gap-5 lg:col-span-4">
            <div class="card hidden p-5 lg:block">
                <h2 class="font-bold">{{ __('Thông tin tài khoản') }}</h2>
                <dl class="mt-4 grid gap-3 text-sm">
                    <div><dt class="text-forest-900/55">{{ __('Họ và tên') }}</dt><dd class="font-semibold">{{ $user->name }}</dd></div>
                    <div><dt class="text-forest-900/55">{{ __('Email') }}</dt><dd class="font-semibold break-all">{{ $user->email }}</dd></div>
                    <div><dt class="text-forest-900/55">{{ __('Số điện thoại') }}</dt><dd class="font-semibold">{{ $user->phone ?: '—' }}</dd></div>
                </dl>
                <a href="{{ route('account.profile') }}" class="btn btn-primary btn-sm mt-5"><x-heroicon-m-pencil-square class="h-4 w-4" /> {{ __('Chỉnh sửa hồ sơ') }}</a>
            </div>

            {{-- Settings list --}}
            <nav aria-label="{{ __('Quản lý tài khoản') }}" class="card overflow-hidden">
                <ul class="divide-y divide-forest-900/8">
                    @foreach ($menu as [$label, $hint, $href, $icon])
                        <li>
                            <a href="{{ $href }}" class="flex min-h-14 items-center gap-3 px-4 py-2.5 transition hover:bg-forest-50 active:bg-forest-50">
                                <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-forest-50 text-forest-700"><x-dynamic-component :component="$icon" class="size-5" /></span>
                                <span class="min-w-0 flex-1">
                                    <span class="block text-sm font-semibold">{{ $label }}</span>
                                    @if ($hint)<span class="block truncate text-xs text-forest-900/55">{{ $hint }}</span>@endif
                                </span>
                                <x-heroicon-m-chevron-right class="size-5 shrink-0 text-forest-900/30" />
                            </a>
                        </li>
                    @endforeach
                    <li>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button class="flex min-h-14 w-full items-center gap-3 px-4 py-2.5 text-left text-red-700 transition hover:bg-red-50">
                                <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-red-50"><x-heroicon-o-arrow-left-start-on-rectangle class="size-5" /></span>
                                <span class="flex-1 text-sm font-semibold">{{ __('Đăng xuất') }}</span>
                            </button>
                        </form>
                    </li>
                </ul>
            </nav>
        </aside>
    </div>
</x-layouts.app>
