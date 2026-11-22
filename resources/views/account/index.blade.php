@php $stay = app(\App\Services\Stay\StayLocator::class)->currentFor($user); @endphp
<x-layouts.app :title="__('Tài khoản')" :noindex="true" header-variant="forest">
    <x-checkout.header :title="__('Xin chào, :name', ['name' => \Illuminate\Support\Str::afterLast(trim($user->name), ' ')])">
        <x-slot:lead>
            {{ $user->email }}
            <a href="{{ route('account.profile') }}" class="ml-2 font-semibold underline underline-offset-4 lg:hidden">{{ __('Chỉnh sửa hồ sơ') }}</a>
        </x-slot:lead>
    </x-checkout.header>

    <div class="container-campe mt-4 grid gap-6 lg:grid-cols-12">
        <div class="grid min-w-0 content-start gap-5 lg:col-span-8">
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

            <nav class="grid grid-cols-2 gap-3 sm:grid-cols-4" aria-label="{{ __('Lối tắt') }}">
                @foreach ([
                    ['route' => 'reservations.index', 'icon' => 'heroicon-o-map', 'label' => __('Chuyến đi')],
                    ['route' => 'orders.index', 'icon' => 'heroicon-o-shopping-bag', 'label' => __('Đơn hàng')],
                    ['route' => 'destinations.index', 'icon' => 'heroicon-o-magnifying-glass', 'label' => __('Đặt chỗ mới')],
                    ['route' => 'policies', 'icon' => 'heroicon-o-shield-check', 'label' => __('Chính sách')],
                ] as $link)
                    <a href="{{ route($link['route']) }}" class="card flex flex-col items-center gap-2 p-4 text-center text-sm font-semibold transition hover:shadow-(--shadow-lift)">
                        <span class="flex h-11 w-11 items-center justify-center rounded-full bg-forest-50 text-forest-700"><x-dynamic-component :component="$link['icon']" class="h-6 w-6" /></span>
                        {{ $link['label'] }}
                    </a>
                @endforeach
            </nav>

            <section aria-labelledby="upcoming-title">
                <div class="flex items-center justify-between">
                    <h2 id="upcoming-title" class="text-lg font-bold">{{ __('Chuyến đi sắp tới') }}</h2>
                    <a href="{{ route('reservations.index') }}" class="text-sm font-semibold text-forest-700 hover:underline">{{ __('Xem tất cả') }}</a>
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
                    <a href="{{ route('orders.index') }}" class="text-sm font-semibold text-forest-700 hover:underline">{{ __('Xem tất cả') }}</a>
                </div>
                @forelse ($orders as $order)
                    <a href="{{ route('orders.show', $order) }}" class="card mt-3 flex items-center justify-between gap-4 p-4 transition hover:shadow-(--shadow-lift)">
                        <div class="min-w-0">
                            <p class="font-semibold"><span class="font-mono">{{ $order->code }}</span> · {{ $order->branch->name }}</p>
                            <p class="text-sm text-forest-900/65">{{ $order->created_at->setTimezone(config('campe.display_timezone'))->format('H:i d/m') }} · {{ format_money($order->total) }}</p>
                        </div>
                        <x-status-pill :status="$order->status" />
                    </a>
                @empty
                    <p class="mt-3 text-sm text-forest-900/60">{{ __('Chưa có đơn hàng nào.') }}</p>
                @endforelse
            </section>
        </div>

        <aside class="min-w-0 lg:col-span-4">
            <div class="card p-5">
                <h2 class="font-bold">{{ __('Thông tin tài khoản') }}</h2>
                <dl class="mt-4 grid gap-3 text-sm">
                    <div><dt class="text-forest-900/55">{{ __('Họ và tên') }}</dt><dd class="font-semibold">{{ $user->name }}</dd></div>
                    <div><dt class="text-forest-900/55">{{ __('Email') }}</dt><dd class="font-semibold break-all">{{ $user->email }}</dd></div>
                    <div><dt class="text-forest-900/55">{{ __('Số điện thoại') }}</dt><dd class="font-semibold">{{ $user->phone ?: '—' }}</dd></div>
                </dl>
                <div class="mt-5 flex flex-wrap gap-2">
                    <a href="{{ route('account.profile') }}" class="btn btn-primary btn-sm"><x-heroicon-m-pencil-square class="h-4 w-4" /> {{ __('Chỉnh sửa hồ sơ') }}</a>
                    <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn btn-secondary btn-sm"><x-heroicon-m-arrow-left-start-on-rectangle class="h-4 w-4" /> {{ __('Đăng xuất') }}</button></form>
                </div>
            </div>
        </aside>
    </div>
</x-layouts.app>
