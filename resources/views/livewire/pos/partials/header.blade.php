{{-- POS top bar: brand, branch, staff, clock, navigation. --}}
<header class="flex h-14 shrink-0 items-center gap-3 border-b border-forest-900/8 bg-white px-4 lg:px-5">
    <a href="{{ route('pos.terminal', ['branch' => $branch->id]) }}" class="flex shrink-0 items-center gap-2 font-bold tracking-tight whitespace-nowrap">
        <span class="flex h-8 w-8 items-center justify-center rounded-md bg-forest-800 text-white"><x-heroicon-s-fire class="h-4.5 w-4.5" /></span>
        <span class="hidden lg:inline">Campe <span class="font-medium text-forest-900/50">POS</span></span>
    </a>

    <span class="h-6 w-px bg-forest-900/10"></span>

    @if ($branches)
        <label class="min-w-0">
            <span class="sr-only">Chi nhánh</span>
            <select onchange="window.location = '{{ $active === 'sell' ? route('pos.terminal') : route('pos.orders') }}?branch=' + this.value"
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
        @if ($active === 'sell')
            <a href="{{ route('pos.orders', ['branch' => $branch->id]) }}" class="flex h-9 items-center gap-1.5 rounded-md px-3 text-sm font-medium hover:bg-ivory-100">
                <x-heroicon-o-clock class="h-4.5 w-4.5" /> <span class="hidden sm:inline">Lịch sử đơn</span>
            </a>
            <button type="button" @click="clearCart()" class="flex h-9 items-center gap-1.5 rounded-md bg-forest-800 px-3 text-sm font-medium text-white hover:bg-forest-900">
                <x-heroicon-o-plus class="h-4.5 w-4.5" /> Đơn mới
            </button>
        @else
            <a href="{{ route('pos.terminal', ['branch' => $branch->id]) }}" class="flex h-9 items-center gap-1.5 rounded-md bg-forest-800 px-3 text-sm font-medium text-white hover:bg-forest-900">
                <x-heroicon-o-plus class="h-4.5 w-4.5" /> Bán hàng
            </a>
        @endif
        <a href="{{ url('/admin') }}" class="flex h-9 items-center rounded-md px-2 text-forest-900/60 hover:bg-ivory-100" title="Về trang quản trị">
            <x-heroicon-o-arrow-left-on-rectangle class="h-5 w-5" /><span class="sr-only">Về trang quản trị</span>
        </a>
    </nav>
</header>
