{{--
    One category of a branch menu.
    From sm up it reads like a printed menu: item name, a dotted leader and the
    price per size in aligned columns ("Vừa  Lớn"). On phones each item is an
    app-style row: photo, full name, description, prices by size and a large
    add button. `orderable` adds the add-to-order button (inside the MenuBoard
    Livewire component).
--}}
@props(['group', 'orderable' => false, 'limit' => null, 'moreUrl' => null])
@php
    $category = $group['category'];
    $items = $group['items'];
    $shown = $limit ? $items->take($limit) : $items;
    // Size columns only when items really come in several sizes.
    // Fixed small → large order, so every category reads the same way.
    $sizeRank = ['Nhỏ' => 1, 'S' => 1, 'Vừa' => 2, 'M' => 2, 'Lớn' => 3, 'L' => 3];
    $sizes = $items->flatMap(fn ($i) => $i->product->variants->pluck('name'))->unique()
        ->sortBy(fn ($name) => $sizeRank[$name] ?? 99, SORT_NUMERIC)->values();
    $columns = $sizes->count() >= 2 && $sizes->count() <= 3 ? $sizes : collect();
@endphp
<section {{ $attributes->class(['break-inside-avoid']) }} aria-labelledby="menu-cat-{{ $category->id }}">
    <header class="flex items-end justify-between gap-4 border-b-2 border-forest-900/80 pb-2">
        <h3 id="menu-cat-{{ $category->id }}" class="flex items-center gap-2 text-lg font-bold text-forest-950">
            <span class="h-1.5 w-1.5 rotate-45 bg-ember-500" aria-hidden="true"></span>{{ $category->name }}
        </h3>
        @if ($columns->isNotEmpty())
            <div class="hidden shrink-0 text-xs font-semibold text-forest-900/55 sm:flex" aria-hidden="true">
                @foreach ($columns as $size)<span class="w-14 text-right">{{ $size }}</span>@endforeach
                @if ($orderable)<span class="w-11"></span>@endif
            </div>
        @endif
    </header>
    @if ($category->description)
        <p class="mt-1.5 text-xs text-forest-900/55 italic">{{ $category->description }}</p>
    @endif

    <ul class="mt-1">
        @foreach ($shown as $item)
            @php
                $product = $item->product;
                $variants = $product->variants->keyBy('name');
                $available = $item->is_available;
                $sorted = $product->variants->sortBy(fn ($v) => $sizeRank[$v->name] ?? 99, SORT_NUMERIC)->values();
            @endphp
            <li wire:key="menu-item-{{ $product->id }}" class="flex items-start gap-3 border-b border-dashed border-forest-900/10 py-3.5 last:border-b-0 sm:py-3">
                @if ($orderable && $product->imageUrl())
                    <img src="{{ $product->imageUrl() }}" alt="" loading="lazy" @class(['size-20 shrink-0 rounded-xl object-cover sm:size-14 sm:rounded-lg', 'opacity-50 grayscale' => ! $available])>
                @endif
                <div class="min-w-0 flex-1">
                    <div class="flex items-baseline gap-2">
                        <span @class(['font-semibold', 'text-forest-950' => $available, 'text-forest-900/45' => ! $available])>{{ $product->name }}</span>
                        @unless ($product->isShared())
                            <span class="shrink-0 rounded-full bg-ember-500/10 px-1.5 py-px text-[0.62rem] font-bold text-ember-600">{{ __('Đặc biệt') }}</span>
                        @endunless
                        @unless ($available)
                            <span class="shrink-0 rounded-full bg-forest-900/5 px-1.5 py-px text-[0.62rem] font-bold text-forest-900/55">{{ __('Tạm hết') }}</span>
                        @endunless
                        <span class="hidden min-w-4 flex-1 -translate-y-1 border-b border-dotted border-forest-900/30 sm:block" aria-hidden="true"></span>
                    </div>
                    @if ($product->description)
                        <p class="mt-0.5 line-clamp-2 text-xs leading-relaxed text-forest-900/60">{{ $product->description }}</p>
                    @endif
                    @if ($columns->isEmpty() && $product->variants->count() === 1 && ! in_array($product->variants->first()->name, ['Vừa', 'Mặc định', 'Default'], true))
                        <p class="mt-0.5 hidden text-[0.7rem] text-forest-900/45 sm:block">{{ $product->variants->first()->name }}</p>
                    @endif

                    {{-- Phones: prices by size under the name, add button on the right. --}}
                    <div class="mt-2 flex items-end justify-between gap-3 sm:hidden">
                        <p @class(['flex flex-wrap gap-x-3 gap-y-0.5 text-sm tabular-nums', 'text-forest-950' => $available, 'text-forest-900/40' => ! $available])>
                            @foreach ($sorted as $variant)
                                <span>
                                    @if ($sorted->count() > 1 || ! in_array($variant->name, ['Vừa', 'Mặc định', 'Default'], true))<span class="text-xs text-forest-900/55">{{ $variant->name }}</span>@endif
                                    <span class="font-bold">{{ format_menu_price($variant->price) }}</span>
                                </span>
                            @endforeach
                        </p>
                        @if ($orderable && $available)
                            <button type="button" wire:click="configure({{ $product->id }})" aria-haspopup="dialog"
                                    class="inline-flex size-10 shrink-0 items-center justify-center rounded-full bg-forest-800 text-ivory-50 shadow-sm transition active:scale-90 focus-visible:ring-4 focus-visible:ring-forest-600/25 focus-visible:outline-none"
                                    aria-label="{{ __('Thêm :name', ['name' => $product->name]) }}">
                                <x-heroicon-m-plus class="size-5" />
                            </button>
                        @endif
                    </div>
                </div>

                <div @class(['hidden shrink-0 items-baseline font-semibold tabular-nums sm:flex', 'text-forest-950' => $available, 'text-forest-900/40' => ! $available])>
                    @if ($columns->isNotEmpty())
                        @foreach ($columns as $size)
                            <span class="w-14 text-right">
                                @if ($variants->has($size)){{ format_menu_price($variants[$size]->price) }}<span class="sr-only"> ({{ $size }})</span>@else<span class="text-forest-900/25" aria-hidden="true">—</span>@endif
                            </span>
                        @endforeach
                    @else
                        <span class="text-right">{{ $product->variants->count() > 1 ? __('từ').' ' : '' }}{{ format_menu_price($product->variants->min('price')) }}</span>
                    @endif
                </div>

                @if ($orderable)
                    <div class="hidden w-11 shrink-0 text-right sm:block">
                        @if ($available)
                            <button type="button" wire:click="configure({{ $product->id }})" aria-haspopup="dialog"
                                    class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-forest-800 text-ivory-50 transition hover:bg-forest-700 focus-visible:ring-4 focus-visible:ring-forest-600/25 focus-visible:outline-none"
                                    aria-label="{{ __('Thêm :name', ['name' => $product->name]) }}">
                                <x-heroicon-m-plus class="h-4 w-4" />
                            </button>
                        @endif
                    </div>
                @endif
            </li>
        @endforeach
    </ul>
    @if ($limit && $items->count() > $limit && $moreUrl)
        <a href="{{ $moreUrl }}" class="mt-1 inline-flex text-xs font-semibold text-forest-700 hover:underline">{{ __('+ :n món khác', ['n' => $items->count() - $limit]) }}</a>
    @endif
</section>
