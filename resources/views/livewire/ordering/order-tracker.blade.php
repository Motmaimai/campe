<div @if ($live) wire:poll.10s @endif>
    @php
        $stepIndex = array_search($order->status, $steps, true);
        $pendingPayment = $order->payments->firstWhere('status', \App\Enums\Payment\PaymentStatus::Pending);
    @endphp
    <div class="card p-6 sm:p-8">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="eyebrow">Order {{ $order->code }}</p>
                <h1 class="mt-2 font-display text-3xl">{{ $order->status->getLabel() }}</h1>
                <p class="mt-1 text-sm text-forest-900/65">{{ $order->branch->name }} · {{ $order->type->getLabel() }}@if ($order->delivery_location) · {{ $order->delivery_location }}@endif</p>
            </div>
            @if ($live)
                <span class="inline-flex items-center gap-2 rounded-full bg-forest-50 px-3 py-1 text-xs font-semibold text-forest-800"><span class="h-2 w-2 animate-pulse rounded-full bg-forest-600"></span> Live</span>
            @endif
        </div>

        @if ($stepIndex !== false)
            <ol class="mt-8 grid grid-cols-5 gap-2" aria-label="Order progress">
                @foreach ($steps as $i => $step)
                    <li class="text-center">
                        <span @class(['block h-1.5 rounded-full', 'bg-forest-700' => $i <= $stepIndex, 'bg-forest-900/10' => $i > $stepIndex])></span>
                        <span @class(['mt-2 block text-[0.7rem] sm:text-xs', 'font-semibold text-forest-900' => $i === $stepIndex, 'text-forest-900/55' => $i !== $stepIndex])>{{ $step->getLabel() }}</span>
                    </li>
                @endforeach
            </ol>
        @endif

        @if ($order->status === \App\Enums\Order\OrderStatus::AwaitingPayment)
            <div class="mt-6 rounded-xl border border-ember-400/40 bg-ember-500/5 p-4 text-sm">
                <p>Complete payment by <strong>{{ $order->payment_due_by?->setTimezone($order->branch->timezone)->format('H:i') }}</strong> to send this order to the branch.</p>
                @if ($pendingPayment)
                    <a href="{{ route('payments.pay', $pendingPayment) }}" class="btn btn-accent btn-sm mt-3">Pay now</a>
                @else
                    <form method="POST" action="{{ route('orders.pay', $order) }}" class="mt-3">@csrf<button class="btn btn-accent btn-sm">Try payment again</button></form>
                @endif
            </div>
        @endif

        @if (in_array($order->status, [\App\Enums\Order\OrderStatus::Cancelled, \App\Enums\Order\OrderStatus::Rejected], true) && $order->cancellation_reason)
            <p class="mt-6 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-800">{{ $order->cancellation_reason }}</p>
        @endif

        <ul class="mt-8 divide-y divide-forest-900/10 text-sm">
            @foreach ($order->items as $item)
                <li class="flex justify-between gap-3 py-3">
                    <span>
                        <span class="font-semibold">{{ $item->quantity }}× {{ $item->product_name }}</span>
                        <span class="text-forest-900/60">({{ $item->variant_name }}@if ($item->modifiers->isNotEmpty()), {{ $item->modifiers->pluck('option_name')->join(', ') }}@endif)</span>
                        @if ($item->note)<span class="block text-xs text-earth-600">“{{ $item->note }}”</span>@endif
                    </span>
                    <span class="shrink-0 tabular-nums">{{ format_money($item->line_total) }}</span>
                </li>
            @endforeach
        </ul>
        <div class="mt-4 flex justify-between border-t border-forest-900/15 pt-4">
            <span class="font-display text-lg">Total</span>
            <span class="text-lg font-semibold">{{ format_money($order->total) }}</span>
        </div>
        <p class="mt-1 text-right text-xs text-forest-900/55">{{ $order->payment_method === \App\Enums\Payment\PaymentMethod::PayAtBranch ? 'Pay at the counter' : $order->payment_method->getLabel() }}</p>

        @error('order')<p class="mt-4 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror

        @if ($order->status->customerCanCancel())
            <button type="button" wire:click="cancel" wire:confirm="Cancel this order?" class="btn btn-ghost btn-sm mt-6 text-red-700">Cancel order</button>
        @endif
    </div>
</div>
