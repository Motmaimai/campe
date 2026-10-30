<x-layouts.app title="Sandbox payment" :noindex="true">
    <div class="container-campe flex justify-center pt-32">
        <div class="card w-full max-w-md p-8">
            <p class="rounded-lg bg-earth-700 px-3 py-2 text-center text-xs font-semibold text-ivory-50">SANDBOX GATEWAY — development only. No money moves.</p>
            <h1 class="mt-6 font-display text-3xl">Pay {{ format_money($payment->amount) }}</h1>
            <p class="mt-2 text-sm text-forest-900/65">Reference <span class="font-mono">{{ $payment->reference }}</span></p>
            <p class="mt-4 text-sm text-forest-900/70">Choose an outcome. It is delivered to Campe as a signed webhook and processed exactly like a real provider's notification.</p>
            <form method="POST" action="{{ route('payments.sandbox.complete', $payment->reference) }}" class="mt-6 grid gap-3">
                @csrf
                <button name="outcome" value="approve" class="btn btn-primary btn-lg">Approve payment</button>
                <button name="outcome" value="decline" class="btn btn-secondary">Decline payment</button>
            </form>
        </div>
    </div>
</x-layouts.app>
