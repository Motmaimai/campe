<div x-data="posTerminal(@js([
        'catalog' => $catalog,
        'methods' => $methods,
        'types' => $types,
        'canDiscount' => $canDiscount,
        'canConfirm' => $canConfirmTransfer,
        'proofOptional' => $proofOptional,
    ]))" class="flex h-dvh flex-col">

    @include('livewire.pos.partials.header', ['branch' => $branch, 'branches' => $branches])

    <div class="flex min-h-0 flex-1">
        {{-- ============ MENU ============ --}}
        <main class="flex min-w-0 flex-1 flex-col">
            <div class="flex flex-col gap-3 border-b border-forest-900/8 bg-white px-4 pt-3 pb-0 lg:px-5">
                <label class="relative block">
                    <span class="sr-only">Tìm món</span>
                    <x-heroicon-o-magnifying-glass class="pointer-events-none absolute top-1/2 left-3 h-4.5 w-4.5 -translate-y-1/2 text-forest-900/40" />
                    <input x-ref="search" x-model="query" type="search" autocomplete="off" placeholder="Tìm món…  (phím /)"
                           class="h-11 w-full rounded-lg border-0 bg-ivory-100 pr-3 pl-10 text-[15px] placeholder:text-forest-900/40 focus:bg-white focus:ring-2 focus:ring-forest-700/30">
                </label>
                <nav class="-mx-1 flex gap-1 overflow-x-auto pb-2 [scrollbar-width:none]" aria-label="Danh mục">
                    <button type="button" @click="category = 'all'" :class="category === 'all' ? 'bg-forest-800 text-white' : 'text-forest-900/70 hover:bg-ivory-100'"
                            class="shrink-0 rounded-md px-3.5 py-2 text-sm font-medium transition">Tất cả</button>
                    <template x-for="c in catalog.categories" :key="c.id">
                        <button type="button" @click="category = c.id" x-text="c.name" :class="category === c.id ? 'bg-forest-800 text-white' : 'text-forest-900/70 hover:bg-ivory-100'"
                                class="shrink-0 rounded-md px-3.5 py-2 text-sm font-medium transition"></button>
                    </template>
                </nav>
            </div>

            <div class="min-h-0 flex-1 overflow-y-auto px-4 py-4 pb-24 lg:px-5 lg:pb-5">
                <div x-show="menuLoading" x-cloak class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4" aria-hidden="true">
                    @for ($i = 0; $i < 8; $i++)
                        <div class="h-44 animate-pulse rounded-lg bg-ivory-100"></div>
                    @endfor
                </div>
                <div x-show="!menuLoading" class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5">
                    <template x-for="p in products" :key="p.id">
                        <div class="group relative flex flex-col overflow-hidden rounded-lg bg-white ring-1 ring-forest-900/6 transition"
                             :class="p.available ? 'hover:ring-forest-700/40' : 'opacity-55'">
                            <button type="button" @click="tap(p)" :disabled="!p.available" class="flex flex-1 flex-col text-left focus:outline-none focus-visible:ring-2 focus-visible:ring-forest-700">
                                <div class="aspect-[4/3] w-full overflow-hidden bg-ivory-100">
                                    <template x-if="p.image"><img :src="p.image" :alt="p.name" loading="lazy" decoding="async" class="h-full w-full object-cover"></template>
                                    <template x-if="!p.image">
                                        <div class="flex h-full items-center justify-center text-forest-900/25"><x-heroicon-o-photo class="h-8 w-8" /></div>
                                    </template>
                                </div>
                                <div class="flex flex-1 flex-col gap-1 p-3">
                                    <span class="line-clamp-2 text-[15px] leading-snug font-medium" x-text="p.name"></span>
                                    <span class="mt-auto flex items-baseline justify-between gap-2">
                                        <span class="font-semibold tabular-nums text-forest-800" x-text="money(p.price)"></span>
                                        <span x-show="!p.available" class="text-xs font-semibold text-red-700">Hết món</span>
                                        <span x-show="p.available && !p.quick_add" class="text-xs text-forest-900/50">Chọn tùy chọn</span>
                                    </span>
                                </div>
                            </button>
                            <button type="button" x-show="p.available && p.quick_add && (p.groups.length || p.variants.length > 1)" @click="customise(p)"
                                    class="absolute top-2 right-2 rounded-md bg-white/90 px-2 py-1 text-xs font-medium text-forest-800 opacity-0 transition group-hover:opacity-100 focus:opacity-100"
                                    aria-label="Tùy chỉnh">Tùy chỉnh</button>
                        </div>
                    </template>
                </div>
                <p x-show="products.length === 0" x-cloak class="py-16 text-center text-forest-900/50">Không tìm thấy món phù hợp.</p>
            </div>
        </main>

        {{-- ============ CART ============ --}}
        <div x-show="cartOpen" x-cloak @click="cartOpen = false" class="fixed inset-0 z-30 bg-forest-950/40 lg:hidden" x-transition.opacity></div>
        <aside :class="cartOpen ? 'translate-x-0' : 'translate-x-full lg:translate-x-0'"
               class="fixed inset-y-0 right-0 z-40 flex w-full max-w-[420px] flex-col border-l border-forest-900/8 bg-white transition-transform duration-200 lg:static lg:z-auto lg:w-[34%] lg:max-w-[460px] lg:min-w-[350px]"
               aria-label="Giỏ hàng">
            @include('livewire.pos.partials.cart')
        </aside>
    </div>

    {{-- Tablet/phone: cart toggle --}}
    <button type="button" @click="cartOpen = true" x-show="!cartOpen" class="fixed right-4 bottom-4 left-4 z-20 flex h-14 items-center justify-between rounded-lg bg-forest-800 px-5 text-white lg:hidden">
        <span class="flex items-center gap-2 font-medium"><x-heroicon-o-shopping-bag class="h-5 w-5" /> Giỏ hàng · <span x-text="count"></span> món</span>
        <span class="font-semibold tabular-nums" x-text="money(total)"></span>
    </button>

    @include('livewire.pos.partials.option-modal')
</div>
