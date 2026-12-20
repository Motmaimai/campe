<x-layouts.staff title="Tổng quan">
    <x-staff.page-header :title="'Xin chào, '.auth()->user()->name" :subtitle="$branch->name.' · '.vn_date($branch->today())">
        <x-slot:actions>
            @if (auth()->user()->hasPermission(\App\Enums\User\Permission::PosOperate))
                <a href="{{ route('staff.pos') }}" class="btn btn-primary btn-sm"><x-heroicon-o-calculator class="h-4 w-4" /> Mở POS</a>
            @endif
            <a href="{{ route('staff.check-in') }}" class="btn btn-secondary btn-sm">Nhận phòng</a>
            <a href="{{ route('staff.check-out') }}" class="btn btn-secondary btn-sm">Trả phòng</a>
        </x-slot:actions>
    </x-staff.page-header>

    <div class="space-y-6 px-4 pb-10 lg:px-6">
        <form action="{{ route('staff.reservations') }}" method="GET" role="search" class="relative max-w-xl">
            <x-heroicon-o-magnifying-glass class="pointer-events-none absolute top-1/2 left-3 h-4.5 w-4.5 -translate-y-1/2 text-forest-900/40" />
            <input name="q" type="search" placeholder="Tìm đặt chỗ: mã, tên khách, số điện thoại" aria-label="Tìm đặt chỗ"
                   class="h-11 w-full rounded-lg border-0 bg-white pr-3 pl-10 text-[15px] ring-1 ring-forest-900/10 focus:ring-2 focus:ring-forest-700/40">
        </form>

        <div @class(['grid grid-cols-1 items-start gap-5', 'xl:grid-cols-2' => $tasks['orders']->isNotEmpty()])>
        <section class="min-w-0 overflow-hidden rounded-xl border border-forest-900/10 bg-white" aria-labelledby="shift-work-heading">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-forest-900/10 px-4 py-3">
                <h2 id="shift-work-heading" class="font-semibold">Việc cần xử lý</h2>
                <span class="text-sm text-forest-900/65">{{ $stats['in_house'] }} khách đang lưu trú · {{ $stats['units_occupied'] }} chỗ đang dùng</span>
            </div>
            <ul class="divide-y divide-forest-900/10">
                @foreach (collect([
                    ['Bất thường lưu trú', $stats['incidents_open'], 'staff.reports', 'heroicon-o-exclamation-triangle', 'danger', null],
                    ['Chờ trả phòng', $stats['departures_today'], 'staff.check-out', 'heroicon-o-arrow-right-on-rectangle', 'warn', null],
                    ['Chờ nhận phòng', $stats['awaiting_check_in'], 'staff.check-in', 'heroicon-o-arrow-left-on-rectangle', 'warn', $stats['check_in_requests'] ? $stats['check_in_requests'].' yêu cầu trực tuyến' : null],
                    ['Đơn đang xử lý', $stats['pos_open'], 'staff.orders', 'heroicon-o-receipt-percent', 'warn', null],
                    ['Biên bản chưa hoàn tất', $stats['handovers_pending'], 'staff.reports', 'heroicon-o-document-text', 'warn', null],
                ])->sortByDesc(fn ($item) => $item[1] > 0) as [$label, $count, $link, $icon, $tone, $hint])
                    @continue($link === 'staff.orders' && ! auth()->user()->hasPermission(\App\Enums\User\Permission::OrdersView))
                    <li>
                        <a href="{{ route($link) }}" class="flex items-center gap-3 px-4 py-2.5 text-sm hover:bg-forest-50">
                            <x-dynamic-component :component="$icon" class="size-5 shrink-0 text-forest-700" />
                            <span class="min-w-0 flex-1 font-medium">{{ $label }} @if ($hint)<small class="block font-normal text-forest-900/65">{{ $hint }}</small>@endif</span>
                            <x-staff.badge :tone="$count ? $tone : 'default'">{{ $count }}</x-staff.badge>
                            <x-heroicon-m-chevron-right class="size-4 text-forest-900/45" />
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>

        @if ($tasks['orders']->isNotEmpty())
            <section class="min-w-0 overflow-hidden rounded-xl border border-forest-900/10 bg-white">
                <div class="flex items-center justify-between gap-2 border-b border-forest-900/10 px-4 py-3">
                    <h2 class="font-semibold">Đơn đang chờ lâu nhất</h2>
                    <a class="text-sm font-medium hover:underline" href="{{ route('staff.orders') }}">Mở danh sách đơn</a>
                </div>
                <ul class="divide-y divide-forest-900/10">
                    @foreach ($tasks['orders'] as $order)
                        <li><a class="flex items-center gap-3 px-4 py-3 text-sm hover:bg-forest-50" href="{{ route('staff.orders', ['order' => $order->code]) }}">
                            <strong>{{ $order->code }}</strong>
                            <span class="min-w-0 flex-1 truncate text-forest-900/65">{{ $order->channel->getLabel() }} · {{ $order->created_at->setTimezone($branch->timezone)->format('H:i d/m') }}</span>
                            <x-staff.badge tone="warn">{{ $order->status->getLabel() }}</x-staff.badge>
                        </a></li>
                    @endforeach
                </ul>
            </section>
        @endif
        </div>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            @foreach (['arrivals' => ['Cần nhận phòng', 'staff.check-in', 'Không còn khách chờ nhận phòng.'], 'departures' => ['Cần trả phòng', 'staff.check-out', 'Không có khách cần trả phòng hôm nay.']] as $key => [$heading, $route, $empty])
                <section class="min-w-0 rounded-lg bg-white ring-1 ring-forest-900/6" aria-labelledby="t-{{ $key }}">
                    <div class="flex items-center justify-between border-b border-forest-900/6 px-4 py-3">
                        <h2 id="t-{{ $key }}" class="font-semibold">{{ $heading }}</h2>
                        <a href="{{ route($route) }}" class="text-sm font-medium text-forest-700 hover:underline">Xem tất cả</a>
                    </div>
                    <ul class="divide-y divide-forest-900/6">
                        @forelse ($tasks[$key] as $r)
                            <li>
                                <a href="{{ route('staff.reservations.show', $r) }}" class="flex items-center gap-3 px-4 py-3 hover:bg-ivory-50">
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate font-medium">{{ $r->guest_name }} <span class="font-normal text-forest-900/50">· {{ $r->code }}</span></p>
                                        <p class="truncate text-sm text-forest-900/60">{{ $r->accommodationType->name }}{{ $r->units->isNotEmpty() ? ' · '.$r->units->pluck('name')->join(', ') : '' }}</p>
                                    </div>
                                    @if ($key === 'arrivals' && $r->checkin_requested_at)<x-staff.badge tone="warn">Đã gửi yêu cầu</x-staff.badge>@endif
                                    <x-heroicon-m-chevron-right class="h-5 w-5 text-forest-900/30" />
                                </a>
                            </li>
                        @empty
                            <li class="px-4 py-8 text-center text-sm text-forest-900/50">{{ $empty }}</li>
                        @endforelse
                    </ul>
                </section>
            @endforeach
        </div>
    </div>
</x-layouts.staff>
