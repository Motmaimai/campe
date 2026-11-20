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

        <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
            <x-staff.stat label="Khách đến hôm nay" :value="$stats['arrivals_today']" :href="route('staff.check-in')" />
            <x-staff.stat label="Chờ nhận phòng" :value="$stats['awaiting_check_in']" :href="route('staff.check-in')" tone="warn"
                          :hint="$stats['check_in_requests'] ? $stats['check_in_requests'].' yêu cầu trực tuyến' : null" />
            <x-staff.stat label="Chờ trả phòng" :value="$stats['departures_today']" :href="route('staff.check-out')" tone="warn" />
            <x-staff.stat label="Đang lưu trú" :value="$stats['in_house']" :href="route('staff.reservations', ['tab' => 'in_house'])" :hint="$stats['units_occupied'].' chỗ đang sử dụng'" />
            <x-staff.stat label="Đơn POS đang xử lý" :value="$stats['pos_open']" :href="route('staff.orders')" />
            <x-staff.stat label="Biên bản chưa hoàn tất" :value="$stats['handovers_pending']" :href="route('staff.reports')" tone="warn" />
            <x-staff.stat label="Bất thường chờ xử lý" :value="$stats['incidents_open']" :href="route('staff.reports')" tone="danger" />
        </div>

        <div class="grid gap-6 lg:grid-cols-2">
            @foreach (['arrivals' => ['Cần nhận phòng', 'staff.check-in', 'Không còn khách chờ nhận phòng.'], 'departures' => ['Cần trả phòng', 'staff.check-out', 'Không có khách cần trả phòng hôm nay.']] as $key => [$heading, $route, $empty])
                <section class="rounded-lg bg-white ring-1 ring-forest-900/6" aria-labelledby="t-{{ $key }}">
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
