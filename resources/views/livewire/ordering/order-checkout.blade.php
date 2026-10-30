<div class="grid gap-10 lg:grid-cols-12">
    @if ($cart->isEmpty())
        <div class="lg:col-span-12">
            <x-empty-state title="Your cart is empty" icon="heroicon-o-shopping-bag">
                <a href="{{ route('branches.menu', $branch) }}" class="font-semibold text-forest-700 underline">Back to the menu</a>
            </x-empty-state>
        </div>
    @else
        <form wire:submit="placeOrder" class="grid gap-8 lg:col-span-7" novalidate>
            <section class="card p-6 sm:p-8">
                <h2 class="font-display text-2xl">How would you like it?</h2>
                <fieldset class="mt-5 grid gap-3 sm:grid-cols-{{ count($types) }}">
                    <legend class="sr-only">Order type</legend>
                    @foreach ($types as $orderType)
                        <label @class(['flex cursor-pointer flex-col gap-1 rounded-xl border p-4 text-sm', 'border-forest-700 bg-forest-50' => $type === $orderType->value, 'border-forest-900/15' => $type !== $orderType->value])>
                            <span class="flex items-center gap-2 font-semibold"><input type="radio" wire:model.live="type" value="{{ $orderType->value }}"> {{ $orderType->getLabel() }}</span>
                        </label>
                    @endforeach
                </fieldset>
                @error('type')<p class="field-error">{{ $message }}</p>@enderror
                @if (\App\Enums\Order\OrderType::tryFrom($type)?->requiresLocation())
                    <div class="mt-5">
                        <label for="location" class="field-label">{{ $type === 'dine_in' ? 'Table number' : 'Tent or cabin' }}</label>
                        <input id="location" type="text" wire:model="location" maxlength="120" class="field-input" @error('location') aria-invalid="true" @enderror>
                        @error('location')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                @endif
            </section>

            <section class="card grid gap-5 p-6 sm:grid-cols-2 sm:p-8">
                <h2 class="font-display text-2xl sm:col-span-2">Contact</h2>
                <div>
                    <label for="name" class="field-label">Name</label>
                    <input id="name" type="text" wire:model="name" autocomplete="name" class="field-input" @error('name') aria-invalid="true" @enderror>
                    @error('name')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="phone" class="field-label">Phone</label>
                    <input id="phone" type="tel" wire:model="phone" autocomplete="tel" class="field-input" @error('phone') aria-invalid="true" @enderror>
                    @error('phone')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="notes" class="field-label">Notes for the branch <span class="font-normal text-forest-900/50">(optional)</span></label>
                    <textarea id="notes" wire:model="notes" rows="2" maxlength="500" class="field-input"></textarea>
                </div>
            </section>

            <section class="card p-6 sm:p-8">
                <h2 class="font-display text-2xl">Payment</h2>
                <fieldset class="mt-5 grid gap-3">
                    <legend class="sr-only">Payment method</legend>
                    @foreach ($methods as $method)
                        <label @class(['flex cursor-pointer items-center gap-3 rounded-xl border p-4 text-sm', 'border-forest-700 bg-forest-50' => $paymentMethod === $method->value, 'border-forest-900/15' => $paymentMethod !== $method->value])>
                            <input type="radio" wire:model.live="paymentMethod" value="{{ $method->value }}">
                            <span class="font-semibold">{{ $method === \App\Enums\Payment\PaymentMethod::PayAtBranch ? 'Pay at the counter' : $method->getLabel() }}</span>
                        </label>
                    @endforeach
                </fieldset>
                @error('paymentMethod')<p class="field-error">{{ $message }}</p>@enderror
            </section>

            @error('order')
                <p class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }} <a href="{{ route('branches.menu', $branch) }}" class="font-semibold underline">Review cart</a></p>
            @enderror

            <button type="submit" class="btn btn-accent btn-lg justify-self-start" wire:loading.attr="disabled" @disabled($cart->hasProblems())>
                <span wire:loading.remove wire:target="placeOrder">Place order · {{ $cart->total->format() }}</span>
                <span wire:loading wire:target="placeOrder">Placing order…</span>
            </button>
        </form>

        <aside class="lg:col-span-5">
            <div class="card sticky top-24 p-6">
                <h2 class="font-display text-2xl">{{ $branch->name }}</h2>
                <ul class="mt-4 divide-y divide-forest-900/10 text-sm">
                    @foreach ($cart->lines as $line)
                        <li class="flex justify-between gap-3 py-3">
                            <span>{{ $line->line->quantity }}× {{ $line->product->name }} <span class="text-forest-900/55">({{ $line->variant->name }}@if ($line->options->isNotEmpty()), {{ $line->options->pluck('name')->join(', ') }}@endif)</span></span>
                            <span class="shrink-0 tabular-nums">{{ $line->lineTotal->format() }}</span>
                        </li>
                    @endforeach
                    @foreach ($cart->problems as $problem)
                        <li class="py-3 text-red-700">{{ $problem }}</li>
                    @endforeach
                </ul>
                <div class="mt-4 flex items-baseline justify-between border-t border-forest-900/15 pt-4">
                    <span class="font-display text-lg">Total</span>
                    <span class="text-xl font-semibold tabular-nums">{{ $cart->total->format() }}</span>
                </div>
                <a href="{{ route('branches.menu', $branch) }}" class="btn btn-ghost btn-sm mt-4">Edit order</a>
            </div>
        </aside>
    @endif
</div>
