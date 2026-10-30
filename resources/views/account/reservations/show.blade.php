@php use App\Enums\Reservation\ReservationStatus; use App\Enums\Payment\PaymentMethod; @endphp
<x-layouts.app :title="'Reservation '.$reservation->code" :noindex="true">
    <x-page-header :eyebrow="'Reservation '.$reservation->code" :title="$reservation->branch->name" :back="route('reservations.index')" back-label="All reservations" />
    <div class="container-campe grid gap-8 lg:grid-cols-12">
        <div class="grid gap-6 lg:col-span-7">
            <section class="card p-6 sm:p-8">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="font-display text-2xl">{{ $reservation->accommodationType->name }} × {{ $reservation->quantity }}</h2>
                    <x-status-pill :status="$reservation->status" />
                </div>
                <dl class="mt-6 grid grid-cols-2 gap-4 text-sm sm:grid-cols-4">
                    <div><dt class="text-forest-900/55">Check-in</dt><dd class="font-medium">{{ $reservation->check_in->format('D d M Y') }}<br><span class="text-forest-900/55">from {{ substr((string) $reservation->branch->check_in_time, 0, 5) }}</span></dd></div>
                    <div><dt class="text-forest-900/55">Check-out</dt><dd class="font-medium">{{ $reservation->check_out->format('D d M Y') }}<br><span class="text-forest-900/55">by {{ substr((string) $reservation->branch->check_out_time, 0, 5) }}</span></dd></div>
                    <div><dt class="text-forest-900/55">Guests</dt><dd class="font-medium">{{ $reservation->guests }}</dd></div>
                    <div><dt class="text-forest-900/55">Nights</dt><dd class="font-medium">{{ $reservation->nights }}</dd></div>
                </dl>
                @if ($reservation->units->isNotEmpty())
                    <p class="mt-4 text-sm">Your {{ \Illuminate\Support\Str::plural('unit', $reservation->units->count()) }}: <strong>{{ $reservation->units->pluck('name')->join(', ') }}</strong></p>
                @endif

                @if ($reservation->status === ReservationStatus::PendingPayment)
                    <div class="mt-6 rounded-xl border border-ember-400/40 bg-ember-500/5 p-5 text-sm">
                        <p class="font-semibold">Awaiting payment</p>
                        <p class="mt-1">We're holding your stay until <strong>{{ $reservation->hold_expires_at?->setTimezone($reservation->branch->timezone)->format('D d M, H:i') }}</strong>. After that, it's released automatically.</p>
                        @if ($instruction)
                            <p class="mt-3 text-forest-900/75">{{ $instruction->summary }}</p>
                            @if ($instruction->details)
                                <dl class="mt-3 grid gap-1">
                                    @foreach ($instruction->details as $label => $value)
                                        <div class="flex justify-between gap-4 border-b border-forest-900/10 py-1"><dt class="text-forest-900/60">{{ $label }}</dt><dd class="font-mono font-semibold">{{ $value }}</dd></div>
                                    @endforeach
                                </dl>
                            @endif
                            @if ($instruction->requiresRedirect())
                                <a href="{{ route('payments.pay', $pendingPayment) }}" class="btn btn-accent mt-4">Pay {{ format_money($reservation->total) }} now</a>
                            @endif
                        @else
                            <form method="POST" action="{{ route('reservations.pay', $reservation) }}" class="mt-4 flex flex-wrap items-center gap-2">
                                @csrf
                                <input type="hidden" name="method" value="{{ $reservation->payment_method->value }}">
                                <button class="btn btn-accent btn-sm">Try payment again</button>
                            </form>
                        @endif
                    </div>
                @elseif ($reservation->status === ReservationStatus::Confirmed)
                    <p class="mt-6 rounded-xl bg-forest-50 px-4 py-3 text-sm text-forest-900">You're all set. {{ $reservation->payment_method === PaymentMethod::PayAtBranch && ! $reservation->balanceDueMoney()->isZero() ? 'Please pay '.$reservation->balanceDueMoney()->format().' at check-in.' : 'Payment received — see you soon!' }}</p>
                @endif
            </section>

            @if ($canReview)
                <section class="card p-6 sm:p-8" aria-labelledby="review-title">
                    <h2 id="review-title" class="font-display text-2xl">How was your stay?</h2>
                    <form method="POST" action="{{ route('reservations.review', $reservation) }}" class="mt-5 grid gap-4">
                        @csrf
                        <fieldset>
                            <legend class="field-label">Rating</legend>
                            <div class="flex gap-2">
                                @for ($i = 1; $i <= 5; $i++)
                                    <label class="chip cursor-pointer has-[:checked]:border-ember-500 has-[:checked]:bg-ember-500 has-[:checked]:text-white"><input type="radio" name="rating" value="{{ $i }}" class="sr-only" @checked(old('rating') == $i) required>{{ $i }} ★</label>
                                @endfor
                            </div>
                            @error('rating')<p class="field-error">{{ $message }}</p>@enderror
                        </fieldset>
                        <x-field name="title" label="Title (optional)" maxlength="120" />
                        <div>
                            <label for="body" class="field-label">Your review</label>
                            <textarea id="body" name="body" rows="4" minlength="20" maxlength="2000" class="field-input" required>{{ old('body') }}</textarea>
                            @error('body')<p class="field-error">{{ $message }}</p>@enderror
                        </div>
                        <button class="btn btn-primary justify-self-start">Submit review</button>
                    </form>
                </section>
            @elseif ($reservation->review)
                <p class="card p-6 text-sm">Thanks for your review ({{ strtolower($reservation->review->status->getLabel()) }}).</p>
            @endif

            @if ($canCancel)
                <section class="card p-6 sm:p-8" x-data="{ open: false }">
                    <h2 class="font-display text-xl">Need to cancel?</h2>
                    <p class="mt-2 text-sm text-forest-900/70">{{ $reservation->branch->cancellation_policy ?: "Free cancellation up to {$reservation->branch->free_cancellation_hours} hours before check-in." }}</p>
                    <button type="button" @click="open = true" x-show="!open" class="btn btn-ghost btn-sm mt-4 text-red-700">Cancel reservation</button>
                    <form x-show="open" x-cloak method="POST" action="{{ route('reservations.cancel', $reservation) }}" class="mt-4 grid gap-3">
                        @csrf
                        <label for="reason" class="field-label">Reason (optional)</label>
                        <input id="reason" name="reason" maxlength="255" class="field-input">
                        <div class="flex gap-2"><button class="btn btn-sm bg-red-700 text-white hover:bg-red-800">Confirm cancellation</button><button type="button" @click="open = false" class="btn btn-ghost btn-sm">Keep my stay</button></div>
                    </form>
                </section>
            @endif
        </div>

        <aside class="lg:col-span-5">
            <div class="card sticky top-24 p-6">
                <h2 class="font-display text-xl">Price breakdown</h2>
                <table class="mt-4 w-full text-sm">
                    <tbody class="divide-y divide-forest-900/10">
                        @foreach ($reservation->nightsBreakdown as $night)
                            <tr><td class="py-2">{{ $night->date->format('D d M') }}</td><td class="py-2 text-right tabular-nums">{{ format_money($night->unit_price) }} × {{ $night->quantity }}</td></tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="border-t-2 border-forest-900/15"><th scope="row" class="pt-3 text-left">Total</th><td class="pt-3 text-right font-semibold">{{ format_money($reservation->total) }}</td></tr>
                        <tr><th scope="row" class="pt-1 text-left font-normal text-forest-900/60">Paid</th><td class="pt-1 text-right text-forest-900/60">{{ $reservation->paidMoney()->format() }}</td></tr>
                    </tfoot>
                </table>
                <h3 class="mt-6 text-sm font-semibold">Payments</h3>
                <ul class="mt-2 grid gap-2 text-sm">
                    @foreach ($reservation->payments as $payment)
                        <li class="flex items-center justify-between gap-3"><span class="font-mono text-xs">{{ $payment->reference }}</span><x-status-pill :status="$payment->status" /></li>
                    @endforeach
                </ul>
                <p class="mt-6 text-xs text-forest-900/55">{{ $reservation->branch->address }}, {{ $reservation->branch->province->name }}@if ($reservation->branch->phone) · {{ $reservation->branch->phone }}@endif</p>
            </div>
        </aside>
    </div>
</x-layouts.app>
