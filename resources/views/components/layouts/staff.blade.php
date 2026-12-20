@props(['title' => 'Vận hành'])
{{-- Staff Operations Portal shell: sidebar (collapsible on tablet, drawer on phone), header, main. --}}
<!DOCTYPE html>
<html lang="vi" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#16291f">
    <title>{{ $title }} · Campe Vận hành</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="h-full bg-ivory-50 text-forest-950 antialiased">
<div x-data="{ drawer: false, mini: (() => { try { return localStorage.getItem('campe-staff-mini') === '1' } catch { return false } })() }"
     x-init="$watch('mini', v => { try { localStorage.setItem('campe-staff-mini', v ? '1' : '0') } catch {} })"
     class="flex h-full">
    {{-- Sidebar --}}
    <div x-show="drawer" x-cloak @click="drawer = false" class="fixed inset-0 z-40 bg-forest-950/40 lg:hidden" x-transition.opacity></div>
    <aside :class="[drawer ? 'translate-x-0' : '-translate-x-full lg:translate-x-0', mini ? 'lg:w-16' : 'lg:w-60']"
           class="fixed inset-y-0 left-0 z-50 flex w-64 flex-col bg-forest-950 text-ivory-100 transition-[transform,width] duration-200 lg:static lg:z-auto"
           aria-label="Điều hướng vận hành">
        <div class="flex h-14 shrink-0 items-center gap-2.5 px-4">
            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-md bg-ember-500 text-white"><x-heroicon-s-fire class="h-4.5 w-4.5" /></span>
            <span x-show="!mini" class="font-bold tracking-tight whitespace-nowrap">Campe <span class="font-medium text-ivory-100/50">Vận hành</span></span>
        </div>
        <nav class="flex-1 overflow-y-auto px-2 py-2">
            @foreach ($staffNav as $group)
                <div class="mb-3">
                    @if ($group['label'])
                        <p x-show="!mini" class="px-3 pt-2 pb-1 text-[11px] font-semibold tracking-wider text-ivory-100/40 uppercase">{{ $group['label'] }}</p>
                        <div x-show="mini" x-cloak class="mx-3 my-2 border-t border-ivory-50/10"></div>
                    @endif
                    @foreach ($group['items'] as $item)
                        @php
                            $on = request()->routeIs(...$item['active']);
                            $count = $item['badge'] ? ($staffBadges[$item['badge']] ?? 0) : 0;
                        @endphp
                        <a href="{{ route($item['route']) }}" title="{{ $item['label'] }}" @if ($on) aria-current="page" @endif
                           @class(['relative flex h-10 items-center gap-3 rounded-md px-3 text-sm font-medium transition',
                                   'bg-ivory-50/10 text-white' => $on, 'text-ivory-100/70 hover:bg-ivory-50/5 hover:text-white' => ! $on])>
                            <x-dynamic-component :component="$item['icon']" class="h-5 w-5 shrink-0" />
                            <span x-show="!mini" class="flex-1 truncate">{{ $item['label'] }}</span>
                            @if ($count > 0)
                                <span :class="mini ? 'absolute top-1 right-1' : ''" class="flex h-5 min-w-5 items-center justify-center rounded-full bg-ember-500 px-1.5 text-[11px] font-bold text-white" aria-label="{{ $count }} việc chờ">{{ $count }}</span>
                            @endif
                        </a>
                    @endforeach
                </div>
            @endforeach
        </nav>
        <div class="border-t border-ivory-50/10 p-2">
            @if ($staffUser->role->canAccessAdmin())
                <a href="{{ url('/admin') }}" class="flex h-10 items-center gap-3 rounded-md px-3 text-sm text-ivory-100/60 hover:bg-ivory-50/5 hover:text-white" title="Trang quản trị">
                    <x-heroicon-o-cog-6-tooth class="h-5 w-5 shrink-0" /><span x-show="!mini">Trang quản trị</span>
                </a>
            @endif
            <button type="button" @click="mini = !mini" class="hidden h-10 w-full items-center gap-3 rounded-md px-3 text-sm text-ivory-100/60 hover:bg-ivory-50/5 lg:flex" :aria-label="mini ? 'Mở rộng menu' : 'Thu gọn menu'">
                <x-heroicon-o-chevron-double-left class="h-5 w-5 shrink-0 transition" ::class="mini && 'rotate-180'" /><span x-show="!mini">Thu gọn</span>
            </button>
        </div>
    </aside>

    <div class="flex min-w-0 flex-1 flex-col">
        {{-- Header --}}
        <header class="flex h-14 shrink-0 items-center gap-3 border-b border-forest-900/8 bg-white px-4 lg:px-6">
            <button type="button" @click="drawer = true" class="-ml-1 rounded-md p-2 hover:bg-ivory-100 lg:hidden" aria-label="Mở menu"><x-heroicon-o-bars-3 class="h-5 w-5" /></button>
            @if ($staffBranches)
                <x-ui.select variant="compact" label="Chi nhánh" icon="heroicon-o-map-pin" button-class="h-9 max-w-[16rem]" menu-class="min-w-[16rem]"
                    :value="$staffBranch->id" :options="collect($staffBranches)->map(fn ($name, $id) => ['value' => $id, 'label' => $name])->values()->all()"
                    x-on:picked="const u = new URL(window.location); u.searchParams.set('branch', $event.detail.value); window.location = u" class="min-w-0" />
            @else
                <p class="truncate text-sm font-semibold">{{ $staffBranch->name }}</p>
            @endif
            <div class="ml-auto flex items-center gap-1">
                <a href="{{ route('staff.check-in') }}" class="relative rounded-md p-2 text-forest-900/70 hover:bg-ivory-100" title="Yêu cầu nhận phòng trực tuyến">
                    <x-heroicon-o-bell class="h-5 w-5" />
                    @if ($staffAlerts > 0)
                        <span class="absolute top-1 right-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-ember-500 px-1 text-[10px] font-bold text-white">{{ $staffAlerts }}</span>
                    @endif
                    <span class="sr-only">{{ $staffAlerts }} yêu cầu nhận phòng</span>
                </a>
                <span class="hidden items-center gap-2 px-2 text-sm md:flex">
                    <span class="flex h-8 w-8 items-center justify-center rounded-full bg-forest-50 font-semibold text-forest-800">{{ mb_substr($staffUser->name, 0, 1) }}</span>
                    <span class="leading-tight"><span class="block font-medium">{{ $staffUser->name }}</span><span class="block text-xs text-forest-900/55">{{ $staffUser->role->getLabel() }}</span></span>
                </span>
                <form method="POST" action="{{ route('logout') }}">@csrf
                    <button class="rounded-md p-2 text-forest-900/60 hover:bg-ivory-100" title="Đăng xuất"><x-heroicon-o-arrow-right-on-rectangle class="h-5 w-5" /><span class="sr-only">Đăng xuất</span></button>
                </form>
            </div>
        </header>

        <main class="min-h-0 flex-1 overflow-y-auto pb-[calc(4rem+env(safe-area-inset-bottom))] lg:pb-0">
            @if (session('status'))
                <div class="mx-4 mt-4 rounded-md bg-forest-50 px-4 py-2.5 text-sm text-forest-800 lg:mx-6" role="status">{{ session('status') }}</div>
            @endif
            {{ $slot }}
        </main>

        {{-- Phones: app-style tab bar with the screens staff open most; "Thêm" opens the full menu. --}}
        @php
            $tabs = collect(\App\Support\StaffNavigation::items($staffUser))
                ->filter(fn ($item) => in_array($item['route'], ['staff.dashboard', 'staff.attendance', 'staff.reservations', 'staff.pos', 'staff.orders'], true))
                ->take(4)->values();
        @endphp
        <nav aria-label="{{ __('Điều hướng nhanh') }}" class="fixed inset-x-0 bottom-0 z-30 border-t border-forest-900/10 bg-white/95 pb-[env(safe-area-inset-bottom)] backdrop-blur-md lg:hidden">
            <ul class="mx-auto grid h-16 max-w-xl" style="grid-template-columns: repeat({{ $tabs->count() + 1 }}, minmax(0, 1fr))">
                @foreach ($tabs as $item)
                    @php
                        $on = request()->routeIs(...$item['active']);
                        $count = $item['badge'] ? ($staffBadges[$item['badge']] ?? 0) : 0;
                        $short = ['staff.dashboard' => 'Tổng quan', 'staff.attendance' => 'Chấm công', 'staff.reservations' => 'Đặt chỗ', 'staff.pos' => 'POS', 'staff.orders' => 'Đơn hàng'][$item['route']] ?? $item['label'];
                    @endphp
                    <li>
                        <a href="{{ route($item['route']) }}" @if ($on) aria-current="page" @endif
                           @class(['relative flex h-full flex-col items-center justify-center gap-0.5 text-[0.68rem] font-medium transition',
                                   'text-forest-800' => $on, 'text-forest-900/55' => ! $on])>
                            @if ($on)<span class="absolute top-0 h-0.5 w-8 rounded-full bg-ember-500" aria-hidden="true"></span>@endif
                            <span class="relative">
                                <x-dynamic-component :component="str_replace('heroicon-o-', $on ? 'heroicon-s-' : 'heroicon-o-', $item['icon'])" class="size-6" />
                                @if ($count > 0)<span class="absolute -top-1 -right-2 grid h-4 min-w-4 place-items-center rounded-full bg-ember-500 px-1 text-[10px] font-bold text-white">{{ $count }}</span>@endif
                            </span>
                            {{ $short }}
                        </a>
                    </li>
                @endforeach
                <li>
                    <button type="button" @click="drawer = true" class="flex h-full w-full flex-col items-center justify-center gap-0.5 text-[0.68rem] font-medium text-forest-900/55">
                        <x-heroicon-o-bars-3 class="size-6" /> {{ __('Thêm') }}
                    </button>
                </li>
            </ul>
        </nav>
    </div>
</div>
@livewireScriptConfig
</body>
</html>
