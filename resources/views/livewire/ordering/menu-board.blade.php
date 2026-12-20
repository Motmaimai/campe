<div class="grid gap-8 lg:grid-cols-12" x-data="{ cartOpen: false }" @keydown.escape.window="cartOpen = false">
    {{-- Menu --}}
    <div class="min-w-0 lg:col-span-8">
        @if (! $branch->isOrderable())
            <p class="mb-6 flex gap-2 rounded-xl border border-earth-400/40 bg-ivory-100 px-4 py-3 text-sm" role="status"><x-heroicon-m-information-circle class="h-5 w-5 shrink-0 text-earth-600" /> {{ __('Gọi món trực tuyến đang tạm dừng tại điểm đến này. Bạn vẫn có thể xem thực đơn.') }}</p>
        @endif

        @if ($menuGroups->isEmpty())
            <x-empty-state :title="__('Thực đơn sắp ra mắt')" icon="heroicon-o-beaker">{{ __('Điểm đến này chưa công bố thực đơn trực tuyến.') }}</x-empty-state>
        @else
            <nav aria-label="{{ __('Danh mục thực đơn') }}" class="sticky top-(--site-header-h) z-20 -mx-5 mb-5 bg-ivory-50/95 px-5 py-3 backdrop-blur sm:mx-0 sm:px-0">
                <ul class="flex gap-2 overflow-x-auto [scrollbar-width:none]">
                    @foreach ($menuGroups as $group)
                        <li><a href="#cat-{{ $group['category']->slug }}" class="chip whitespace-nowrap">{{ $group['category']->name }} <span class="text-forest-900/45">{{ $group['items']->count() }}</span></a></li>
                    @endforeach
                </ul>
            </nav>

            <div class="sm:rounded-(--radius-card) sm:border sm:border-forest-900/10 sm:bg-ivory-100 sm:p-2 sm:shadow-(--shadow-soft)">
                <div class="sm:rounded-[calc(var(--radius-card)-0.4rem)] sm:border sm:border-dashed sm:border-forest-900/20 sm:bg-ivory-50 sm:px-8 sm:py-9">
                    <div class="hidden text-center sm:block">
                        <p class="text-xs font-semibold tracking-[0.06em] text-ember-600 uppercase">{{ $branch->name }}</p>
                        <p class="mt-1 text-3xl font-bold text-forest-950">{{ __('Thực đơn') }}</p>
                        <p class="mx-auto mt-2 flex max-w-xs items-center gap-3 text-forest-900/30" aria-hidden="true"><span class="h-px flex-1 bg-current"></span><x-icon.camp name="coffee" class="h-5 w-5 text-ember-500" /><span class="h-px flex-1 bg-current"></span></p>
                    </div>
                    <div class="grid gap-8 sm:mt-8 sm:gap-10">
                        @foreach ($menuGroups as $group)
                            <x-menu.category :group="$group" :orderable="$branch->isOrderable()" id="cat-{{ $group['category']->slug }}" class="scroll-mt-40" />
                        @endforeach
                    </div>
                    <p class="mt-8 border-t border-forest-900/10 pt-4 text-center text-xs text-forest-900/55">{{ __('Giá tính theo nghìn đồng (k = 1.000 ₫). Giá cuối cùng được xác nhận khi thanh toán.') }}</p>
                </div>
            </div>
        @endif
    </div>

    {{-- Cart --}}
    {{-- Phones: the cart opens as a bottom sheet from the pinned bar; from lg up it is a sticky side panel. --}}
    <div x-show="cartOpen" x-cloak x-transition.opacity class="fixed inset-0 z-[60] bg-forest-950/55 lg:hidden" @click="cartOpen = false" aria-hidden="true"></div>
    <aside id="cart" aria-labelledby="cart-title"
           :class="cartOpen && 'max-lg:translate-y-0! max-lg:visible!'"
           class="min-w-0 scroll-mt-28 transition-[transform,visibility] duration-300 ease-(--ease-out-soft) max-lg:invisible max-lg:fixed max-lg:inset-x-0 max-lg:bottom-0 max-lg:z-[70] max-lg:max-h-[88svh] max-lg:translate-y-full max-lg:overflow-y-auto max-lg:overscroll-contain max-lg:rounded-t-2xl max-lg:bg-white max-lg:pb-[env(safe-area-inset-bottom)] max-lg:shadow-(--shadow-lift) lg:col-span-4">
        <div class="overflow-hidden lg:rounded-(--radius-card) lg:border lg:border-forest-900/8 lg:bg-white lg:shadow-(--shadow-soft) lg:sticky lg:top-[calc(var(--site-header-h)+1rem)]">
            <span class="mx-auto mt-2 block h-1 w-10 rounded-full bg-forest-900/20 lg:hidden" aria-hidden="true"></span>
            <div class="flex items-center justify-between gap-3 border-b border-dashed border-forest-900/15 bg-forest-50/60 px-5 py-4 max-lg:sticky max-lg:top-0 max-lg:z-10 max-lg:bg-white">
                <h2 id="cart-title" class="flex items-center gap-2 font-bold"><x-heroicon-o-shopping-bag class="h-5 w-5 text-forest-700" /> {{ __('Đơn của bạn') }}</h2>
                <span class="flex items-center gap-2">
                    @unless ($cart->isEmpty())
                        <span class="rounded-full bg-white px-2.5 py-0.5 text-xs font-semibold ring-1 ring-forest-900/10">{{ __(':n món', ['n' => $cart->itemCount()]) }}</span>
                    @endunless
                    <button type="button" class="-mr-2 grid size-10 place-items-center rounded-full hover:bg-forest-900/5 lg:hidden" @click="cartOpen = false" aria-label="{{ __('Đóng giỏ hàng') }}"><x-heroicon-m-x-mark class="size-5" /></button>
                </span>
            </div>
            @if ($cart->isEmpty())
                <div class="px-5 py-10 text-center">
                    <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-forest-50 text-forest-700"><x-icon.camp name="coffee" class="h-6 w-6" /></span>
                    <p class="mt-3 text-sm font-semibold">{{ __('Chưa có món nào') }}</p>
                    <p class="mt-1 text-sm text-forest-900/60">{{ __('Bấm + bên cạnh món bạn thích để thêm vào đơn.') }}</p>
                </div>
            @else
                <ul class="divide-y divide-forest-900/8 px-5" aria-live="polite">
                    @foreach ($cart->lines as $line)
                        <li wire:key="line-{{ $line->line->id }}" class="py-3.5 text-sm">
                            <div class="flex justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="font-semibold">{{ $line->product->name }}</p>
                                    <p class="text-xs text-forest-900/60">{{ $line->variant->name }}@if ($line->options->isNotEmpty()) · {{ $line->options->pluck('name')->join(', ') }}@endif</p>
                                    @if ($line->line->note)<p class="text-xs text-earth-600 italic">“{{ $line->line->note }}”</p>@endif
                                </div>
                                <p class="shrink-0 font-semibold tabular-nums">{{ $line->lineTotal->format() }}</p>
                            </div>
                            <div class="mt-2 flex items-center gap-1.5">
                                <button type="button" wire:click="decrement('{{ $line->line->id }}')" class="flex size-9 items-center justify-center rounded-full border border-forest-900/15 hover:bg-forest-900/5 lg:size-7" aria-label="{{ __('Bớt một :name', ['name' => $line->product->name]) }}"><x-heroicon-m-minus class="h-3.5 w-3.5" /></button>
                                <span class="w-7 text-center font-semibold tabular-nums" aria-label="{{ __('Số lượng') }}">{{ $line->line->quantity }}</span>
                                <button type="button" wire:click="increment('{{ $line->line->id }}')" class="flex size-9 items-center justify-center rounded-full border border-forest-900/15 hover:bg-forest-900/5 lg:size-7" aria-label="{{ __('Thêm một :name', ['name' => $line->product->name]) }}"><x-heroicon-m-plus class="h-3.5 w-3.5" /></button>
                                <button type="button" wire:click="remove('{{ $line->line->id }}')" class="ml-auto inline-flex items-center gap-1 text-xs text-forest-900/55 hover:text-red-700"><x-heroicon-m-trash class="h-3.5 w-3.5" /> {{ __('Xóa') }}</button>
                            </div>
                        </li>
                    @endforeach
                    @foreach ($cart->problems as $lineId => $problem)
                        <li wire:key="problem-{{ $lineId }}" class="flex items-center justify-between gap-3 py-3 text-sm text-red-700">
                            <span>{{ __($problem) }}</span>
                            <button type="button" wire:click="remove('{{ $lineId }}')" class="text-xs underline">{{ __('Xóa') }}</button>
                        </li>
                    @endforeach
                </ul>
                <div class="border-t border-forest-900/10 px-5 py-4">
                    <div class="flex items-baseline justify-between">
                        <span class="font-bold">{{ __('Tổng cộng') }}</span>
                        <span class="text-2xl font-bold tabular-nums">{{ $cart->total->format() }}</span>
                    </div>
                    @if (! $cart->includedTax->isZero())
                        <p class="text-right text-xs text-forest-900/55">{{ __('Đã gồm :tax VAT', ['tax' => $cart->includedTax->format()]) }}</p>
                    @endif
                    @if ($cart->hasProblems())
                        <p class="mt-3 text-xs text-red-700">{{ __('Vui lòng xóa các món không khả dụng để tiếp tục.') }}</p>
                    @elseif ($branch->isOrderable())
                        <a href="{{ $checkoutUrl }}" class="btn btn-accent btn-lg mt-4 w-full">{{ __('Tiếp tục đặt món') }} <x-heroicon-m-arrow-right class="h-5 w-5" /></a>
                    @endif
                </div>
            @endif
        </div>
    </aside>

    {{-- Mobile: cart summary pinned to the bottom --}}
    @if (! $cart->isEmpty() && $branch->isOrderable())
        <div class="fixed inset-x-0 bottom-(--bottom-nav-h) z-40 px-3 pb-3 lg:hidden">
            <div class="mx-auto flex max-w-xl items-center gap-2 rounded-2xl bg-forest-900 p-2 pl-3 text-ivory-50 shadow-(--shadow-lift)">
                <button type="button" @click="cartOpen = true" aria-controls="cart" class="flex min-w-0 flex-1 items-center gap-3 text-left text-sm">
                    <span class="relative grid size-10 shrink-0 place-items-center rounded-xl bg-white/10">
                        <x-heroicon-o-shopping-bag class="size-5" />
                        <span class="absolute -top-1.5 -right-1.5 grid min-w-5 place-items-center rounded-full bg-ember-500 px-1 text-[0.7rem] font-bold">{{ $cart->itemCount() }}</span>
                    </span>
                    <span class="leading-tight">
                        <span class="block text-xs text-ivory-100/70">{{ $cart->hasProblems() ? __('Có món cần xem lại') : __('Xem đơn') }}</span>
                        <span class="font-bold tabular-nums">{{ $cart->total->format() }}</span>
                    </span>
                </button>
                @if ($cart->hasProblems())
                    <button type="button" @click="cartOpen = true" class="btn btn-light h-11">{{ __('Xem lại') }}</button>
                @else
                    <a href="{{ $checkoutUrl }}" class="btn btn-accent h-11">{{ __('Đặt món') }} <x-heroicon-m-arrow-right class="h-4 w-4" /></a>
                @endif
            </div>
        </div>
        <div class="h-20 lg:hidden" aria-hidden="true"></div>
    @endif

    {{-- Item configurator --}}
    @if ($configuring)
        <div class="fixed inset-0 z-[80] flex items-end justify-center bg-forest-950/60 p-0 sm:items-center sm:p-4" role="dialog" aria-modal="true" aria-labelledby="configure-title"
             x-data x-init="$nextTick(() => $el.querySelector('[data-autofocus]')?.focus())" @keydown.escape.window="$wire.closeConfigurator()">
            <div class="max-h-[92svh] w-full max-w-lg overflow-y-auto rounded-t-2xl bg-ivory-50 p-6 shadow-(--shadow-lift) sm:rounded-2xl">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 id="configure-title" class="font-display text-2xl">{{ $configuring->name }}</h2>
                        @if ($configuring->description)<p class="mt-1 text-sm text-forest-900/65">{{ $configuring->description }}</p>@endif
                    </div>
                    <button type="button" wire:click="closeConfigurator" class="rounded-full p-1.5 hover:bg-forest-900/5" aria-label="Đóng"><x-heroicon-m-x-mark class="h-5 w-5" /></button>
                </div>

                <form wire:submit="add" class="mt-6 grid gap-6">
                    @if ($configuring->variants->count() > 1)
                        <fieldset>
                            <legend class="field-label">Kích cỡ</legend>
                            <div class="grid gap-2 sm:grid-cols-2">
                                @foreach ($configuring->variants as $variant)
                                    <label @class(['flex cursor-pointer items-center justify-between gap-3 rounded-xl border px-4 py-3 text-sm', 'border-forest-700 bg-forest-50' => $variantId === $variant->id, 'border-forest-900/15' => $variantId !== $variant->id])>
                                        <span class="flex items-center gap-2"><input type="radio" wire:model.live="variantId" value="{{ $variant->id }}" @if ($loop->first) data-autofocus @endif> {{ $variant->name }}</span>
                                        <span class="font-semibold">{{ format_money($variant->price) }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                    @endif

                    @foreach ($configuring->modifierGroups as $group)
                        @continue($group->options->isEmpty())
                        <fieldset>
                            <legend class="field-label">{{ $group->name }}
                                <span class="font-normal text-forest-900/55">{{ $group->is_required ? '· bắt buộc' : '· tùy chọn' }}@if ($group->max_selections && $group->selection === \App\Enums\Menu\ModifierSelection::Multiple) · tối đa {{ $group->max_selections }}@endif</span>
                            </legend>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($group->options as $option)
                                    <label class="chip cursor-pointer has-[:checked]:border-forest-800 has-[:checked]:bg-forest-800 has-[:checked]:text-ivory-50">
                                        @if ($group->selection === \App\Enums\Menu\ModifierSelection::Single)
                                            <input type="radio" class="sr-only" wire:model.live="selections.{{ $group->id }}" value="{{ $option->id }}">
                                        @else
                                            <input type="checkbox" class="sr-only" wire:model.live="selections.{{ $group->id }}" value="{{ $option->id }}">
                                        @endif
                                        {{ $option->name }}@if ((float) $option->price_delta !== 0.0) <span class="opacity-70">+{{ format_money($option->price_delta) }}</span>@endif
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                    @endforeach

                    <div>
                        <label for="item-note" class="field-label">Ghi chú cho barista <span class="font-normal text-forest-900/50">(tùy chọn)</span></label>
                        <input id="item-note" type="text" wire:model="note" maxlength="200" class="field-input" placeholder="ví dụ: ít đá">
                    </div>

                    @if ($addError)
                        <p class="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-800" role="alert">{{ $addError }}</p>
                    @endif

                    <div class="sticky bottom-0 -mx-6 -mb-6 flex items-center justify-between gap-3 border-t border-forest-900/10 bg-ivory-50/95 px-6 py-4 pb-[max(1rem,env(safe-area-inset-bottom))] backdrop-blur">
                        <div class="flex items-center gap-2" role="group" aria-label="Số lượng">
                            <button type="button" wire:click="$set('quantity', {{ max(1, $quantity - 1) }})" class="grid size-11 place-items-center rounded-full border border-forest-900/15 active:bg-forest-900/5" aria-label="Giảm số lượng"><x-heroicon-m-minus class="h-4 w-4" /></button>
                            <span class="w-8 text-center font-semibold tabular-nums">{{ $quantity }}</span>
                            <button type="button" wire:click="$set('quantity', {{ min((int) config('campe.orders.max_line_quantity'), $quantity + 1) }})" class="grid size-11 place-items-center rounded-full border border-forest-900/15 active:bg-forest-900/5" aria-label="Tăng số lượng"><x-heroicon-m-plus class="h-4 w-4" /></button>
                        </div>
                        <button type="submit" class="btn btn-primary btn-lg min-w-0 flex-1 px-4 sm:flex-none" wire:loading.attr="disabled" wire:target="add">
                            <span class="hidden sm:inline">Thêm vào đơn hàng</span><span class="sm:hidden">Thêm</span>
                            @if ($preview && ! $preview->hasProblems())· {{ $preview->total->format() }}@endif
                        </button>
                    </div>
                    @if ($preview && $preview->hasProblems())
                        <p class="text-sm text-earth-600">{{ collect($preview->problems)->first() }}</p>
                    @endif
                </form>
            </div>
        </div>
    @endif
</div>
