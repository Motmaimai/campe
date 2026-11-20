{{-- Compact Staff Portal bar for the POS (staff-pos layout): the portal menu folds into one button so the menu and cart keep the space. --}}
<header class="flex h-14 shrink-0 items-center gap-3 border-b border-forest-900/8 bg-white px-4 lg:px-5">
    <div x-data="{ open: false }" class="relative" @keydown.escape.window="open = false">
        <button type="button" @click="open = !open" :aria-expanded="open" class="flex items-center gap-2 font-bold tracking-tight whitespace-nowrap" aria-label="Menu vận hành">
            <span class="flex h-8 w-8 items-center justify-center rounded-md bg-forest-800 text-white"><x-heroicon-o-bars-3 class="h-4.5 w-4.5" /></span>
            <span class="hidden lg:inline">Campe <span class="font-medium text-forest-900/50">POS</span></span>
        </button>
        <nav x-show="open" x-cloak @click.outside="open = false" x-transition.opacity
             class="absolute top-11 left-0 z-50 w-60 rounded-lg bg-white p-1.5 shadow-lg ring-1 ring-forest-900/10" aria-label="Cổng vận hành">
            @foreach (\App\Support\StaffNavigation::items(auth()->user()) as $item)
                <a href="{{ route($item['route']) }}" @class(['flex h-10 items-center gap-3 rounded-md px-3 text-sm', 'bg-forest-50 font-semibold' => $item['route'] === 'staff.pos', 'hover:bg-ivory-100' => $item['route'] !== 'staff.pos'])>
                    <x-dynamic-component :component="$item['icon']" class="h-5 w-5 text-forest-900/60" /> {{ $item['label'] }}
                </a>
            @endforeach
        </nav>
    </div>

    <span class="h-6 w-px bg-forest-900/10"></span>

    @if ($branches)
        <label class="min-w-0">
            <span class="sr-only">Chi nhánh</span>
            <select onchange="window.location = '{{ route('staff.pos') }}?branch=' + this.value"
                    class="h-9 max-w-[14rem] truncate rounded-md border-0 bg-ivory-100 py-0 pr-8 pl-3 text-sm font-medium focus:ring-2 focus:ring-forest-700/30">
                @foreach ($branches as $id => $name)
                    <option value="{{ $id }}" @selected($id === $branch->id)>{{ $name }}</option>
                @endforeach
            </select>
        </label>
    @else
        <span class="min-w-0 truncate text-sm font-medium">{{ $branch->name }}</span>
    @endif

    <nav class="ml-auto flex items-center gap-1.5">
        <span x-data="{ t: '' }" x-init="const f = () => t = new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' }); f(); setInterval(f, 30000)"
              x-text="t" class="hidden px-2 text-sm tabular-nums text-forest-900/60 md:inline"></span>
        <span class="hidden items-center gap-1.5 px-2 text-sm text-forest-900/70 md:flex">
            <x-heroicon-o-user-circle class="h-5 w-5" /> {{ auth()->user()->name }}
        </span>
        <a href="{{ route('staff.orders') }}" class="flex h-9 items-center gap-1.5 rounded-md px-3 text-sm font-medium hover:bg-ivory-100">
            <x-heroicon-o-clock class="h-4.5 w-4.5" /> <span class="hidden sm:inline">Lịch sử đơn</span>
        </a>
        <button type="button" @click="clearCart()" class="flex h-9 items-center gap-1.5 rounded-md bg-forest-800 px-3 text-sm font-medium text-white hover:bg-forest-900">
            <x-heroicon-o-plus class="h-4.5 w-4.5" /> Đơn mới
        </button>
    </nav>
</header>
