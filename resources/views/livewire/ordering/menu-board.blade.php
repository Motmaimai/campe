<div class="grid gap-10 lg:grid-cols-12">
    {{-- Menu --}}
    <div class="lg:col-span-8">
        @if (! $branch->isOrderable())
            <p class="mb-8 rounded-xl border border-earth-400/40 bg-ivory-100 px-4 py-3 text-sm" role="status">Hiện tại tính năng đặt món trực tuyến đang tạm dừng tại điểm đến này. Bạn vẫn có thể xem menu.</p>
        @endif

        @if ($menuGroups->isEmpty())
            <x-empty-state title="Menu sắp ra mắt" icon="heroicon-o-beaker">Điểm đến này chưa công bố menu trực tuyến.</x-empty-state>
        @else
            <nav aria-label="Danh mục thực đơn" class="sticky top-(--site-header-h) z-20 -mx-5 mb-6 overflow-x-auto bg-ivory-50/90 px-5 py-3 backdrop-blur sm:mx-0 sm:px-0">
                <ul class="flex gap-2">
                    @foreach ($menuGroups as $group)
                        <li><a href="#cat-{{ $group['category']->slug }}" class="chip whitespace-nowrap">{{ $group['category']->name }}</a></li>
                    @endforeach
                </ul>
            </nav>

            @foreach ($menuGroups as $group)
                <section id="cat-{{ $group['category']->slug }}" class="mb-12 scroll-mt-36" aria-labelledby="cat-title-{{ $group['category']->id }}">
                    <h2 id="cat-title-{{ $group['category']->id }}" class="font-display text-3xl">{{ $group['category']->name }}</h2>
                    @if ($group['category']->description)<p class="mt-1 text-sm text-forest-900/60">{{ $group['category']->description }}</p>@endif
                    <ul class="mt-5 grid gap-3 sm:grid-cols-2">
                        @foreach ($group['items'] as $item)
                            @php $product = $item->product; @endphp
                            <li wire:key="product-{{ $product->id }}" class="card flex gap-4 p-4">
                                @if ($product->imageUrl())
                                    <img src="{{ $product->imageUrl() }}" alt="" loading="lazy" class="h-20 w-20 shrink-0 rounded-lg object-cover">
                                @endif
                                <div class="flex min-w-0 flex-1 flex-col">
                                    <h3 class="font-semibold">{{ $product->name }}@if (! $product->isShared()) <span class="ml-1 rounded-full bg-ember-500/10 px-2 py-0.5 text-[0.65rem] font-semibold text-ember-600 uppercase">Chỉ có tại đây</span>@endif</h3>
                                    @if ($product->description)<p class="mt-1 line-clamp-2 text-sm text-forest-900/65">{{ $product->description }}</p>@endif
                                    <div class="mt-auto flex items-center justify-between pt-3">
                                        <span class="text-sm font-semibold">{{ $product->variants->count() > 1 ? 'từ ' : '' }}{{ format_money($product->variants->min('price')) }}</span>
                                        @if (! $item->is_available)
                                            <span class="text-xs font-semibold text-earth-600">Hết món</span>
                                        @elseif ($branch->isOrderable())
                                            <button type="button" wire:click="configure({{ $product->id }})" class="btn btn-secondary btn-sm" aria-haspopup="dialog">
                                                <x-heroicon-m-plus class="h-4 w-4" /> Thêm
                                            </button>
                                        @endif
                                    </div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        @endif
    </div>

    {{-- Cart --}}
    <aside class="lg:col-span-4" aria-labelledby="cart-title">
        <div class="card sticky top-24 p-6">
            <h2 id="cart-title" class="font-display text-2xl">Đơn hàng của bạn</h2>
            @if ($cart->isEmpty())
                <p class="mt-4 text-sm text-forest-900/60">Giỏ hàng của bạn đang trống. Hãy thêm đồ uống để bắt đầu.</p>
            @else
                <ul class="mt-4 divide-y divide-forest-900/10" aria-live="polite">
                    @foreach ($cart->lines as $line)
                        <li wire:key="line-{{ $line->line->id }}" class="py-3 text-sm">
                            <div class="flex justify-between gap-3">
                                <div>
                                    <p class="font-semibold">{{ $line->product->name }}</p>
                                    <p class="text-forest-900/60">{{ $line->variant->name }}@if ($line->options->isNotEmpty()) · {{ $line->options->pluck('name')->join(', ') }}@endif</p>
                                    @if ($line->line->note)<p class="text-xs text-earth-600">“{{ $line->line->note }}”</p>@endif
                                </div>
                                <p class="shrink-0 font-semibold tabular-nums">{{ $line->lineTotal->format() }}</p>
                            </div>
                            <div class="mt-2 flex items-center gap-2">
                                <button type="button" wire:click="decrement('{{ $line->line->id }}')" class="rounded-full border border-forest-900/15 p-1 hover:bg-forest-900/5" aria-label="Bớt một {{ $line->product->name }}"><x-heroicon-m-minus class="h-3.5 w-3.5" /></button>
                                <span class="w-6 text-center tabular-nums" aria-label="Số lượng">{{ $line->line->quantity }}</span>
                                <button type="button" wire:click="increment('{{ $line->line->id }}')" class="rounded-full border border-forest-900/15 p-1 hover:bg-forest-900/5" aria-label="Thêm một {{ $line->product->name }}"><x-heroicon-m-plus class="h-3.5 w-3.5" /></button>
                                <button type="button" wire:click="remove('{{ $line->line->id }}')" class="ml-auto text-xs text-forest-900/55 hover:text-red-700">Xóa</button>
                            </div>
                        </li>
                    @endforeach
                    @foreach ($cart->problems as $lineId => $problem)
                        <li wire:key="problem-{{ $lineId }}" class="flex items-center justify-between gap-3 py-3 text-sm text-red-700">
                            <span>{{ $problem }}</span>
                            <button type="button" wire:click="remove('{{ $lineId }}')" class="text-xs underline">Xóa</button>
                        </li>
                    @endforeach
                </ul>
                <div class="mt-4 flex items-baseline justify-between border-t border-forest-900/15 pt-4">
                    <span class="font-display text-lg">Tổng cộng</span>
                    <span class="text-xl font-semibold tabular-nums">{{ $cart->total->format() }}</span>
                </div>
                @if (! $cart->includedTax->isZero())
                    <p class="text-right text-xs text-forest-900/55">đã gồm {{ $cart->includedTax->format() }} thuế</p>
                @endif
                @if ($cart->hasProblems())
                    <p class="mt-3 text-xs text-red-700">Vui lòng xóa các món không khả dụng để tiếp tục.</p>
                @elseif ($branch->isOrderable())
                    <a href="{{ route('checkout.order', $branch) }}" class="btn btn-accent btn-lg mt-5 w-full">Thanh toán</a>
                @endif
            @endif
        </div>
    </aside>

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

                    <div class="flex items-center justify-between gap-4">
                        <div class="flex items-center gap-2" role="group" aria-label="Số lượng">
                            <button type="button" wire:click="$set('quantity', {{ max(1, $quantity - 1) }})" class="rounded-full border border-forest-900/15 p-2" aria-label="Giảm số lượng"><x-heroicon-m-minus class="h-4 w-4" /></button>
                            <span class="w-8 text-center font-semibold tabular-nums">{{ $quantity }}</span>
                            <button type="button" wire:click="$set('quantity', {{ min((int) config('campe.orders.max_line_quantity'), $quantity + 1) }})" class="rounded-full border border-forest-900/15 p-2" aria-label="Tăng số lượng"><x-heroicon-m-plus class="h-4 w-4" /></button>
                        </div>
                        <button type="submit" class="btn btn-primary btn-lg" wire:loading.attr="disabled" wire:target="add">
                            Thêm vào đơn hàng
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
