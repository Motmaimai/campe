<div class="grid gap-10 lg:grid-cols-12">
    @if (! $type || ! $period)
        <div class="lg:col-span-12">
            <x-empty-state title="Let's pick your stay first" icon="heroicon-o-calendar-days">
                {{ $setupError }} <a href="{{ route('branches.rooms', $branch) }}" class="font-semibold text-forest-700 underline">Check availability</a>
            </x-empty-state>
        </div>
    @else
        <form wire:submit="confirm" class="grid gap-8 lg:col-span-7" novalidate>
            <section class="card p-6 sm:p-8" aria-labelledby="guest-title">
                <h2 id="guest-title" class="font-display text-2xl">Guest details</h2>
                <p class="mt-1 text-sm text-forest-900/60">The branch uses these details to prepare for your arrival.</p>
                <div class="mt-6 grid gap-5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="guestName" class="field-label">Lead guest name</label>
                        <input id="guestName" type="text" wire:model="guestName" autocomplete="name" class="field-input" @error('guestName') aria-invalid="true" @enderror>
                        @error('guestName')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="guestEmail" class="field-label">Email</label>
                        <input id="guestEmail" type="email" wire:model="guestEmail" autocomplete="email" class="field-input" @error('guestEmail') aria-invalid="true" @enderror>
                        @error('guestEmail')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="guestPhone" class="field-label">Phone</label>
                        <input id="guestPhone" type="tel" wire:model="guestPhone" autocomplete="tel" class="field-input" @error('guestPhone') aria-invalid="true" @enderror>
                        @error('guestPhone')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="sm:col-span-2">
                        <label for="specialRequests" class="field-label">Special requests <span class="font-normal text-forest-900/50">(optional)</span></label>
                        <textarea id="specialRequests" wire:model="specialRequests" rows="3" maxlength="1000" class="field-input" placeholder="Arrival time, dietary needs, celebrating something?"></textarea>
                        @error('specialRequests')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                </div>
            </section>

            <section class="card p-6 sm:p-8" aria-labelledby="payment-title">
                <h2 id="payment-title" class="font-display text-2xl">Payment</h2>
                @if ($methods === [])
                    <p class="mt-4 text-sm text-red-700">Online booking is temporarily unavailable. Please contact the branch.</p>
                @else
                    <fieldset class="mt-5 grid gap-3">
                        <legend class="sr-only">Payment method</legend>
                        @foreach ($methods as $method)
                            <label @class(['flex cursor-pointer items-start gap-3 rounded-xl border p-4 transition', 'border-forest-700 bg-forest-50' => $paymentMethod === $method->value, 'border-forest-900/15 hover:border-forest-700/40' => $paymentMethod !== $method->value])>
                                <input type="radio" wire:model.live="paymentMethod" value="{{ $method->value }}" class="mt-1 text-forest-700">
                                <span>
                                    <span class="block font-semibold">{{ $method->getLabel() }}</span>
                                    <span class="block text-sm text-forest-900/65">
                                        @switch($method)
                                            @case(\App\Enums\Payment\PaymentMethod::PayAtBranch) Confirmed now; pay at check-in. @break
                                            @case(\App\Enums\Payment\PaymentMethod::BankTransfer) We hold your stay for {{ intdiv((int) $holdMinutes['bank_transfer'], 60) }} hours while you transfer. @break
                                            @case(\App\Enums\Payment\PaymentMethod::Online) Pay now; we hold your stay for {{ $holdMinutes['online'] }} minutes. @break
                                        @endswitch
                                    </span>
                                </span>
                            </label>
                        @endforeach
                    </fieldset>
                    @error('paymentMethod')<p class="field-error">{{ $message }}</p>@enderror
                @endif
            </section>

            @error('booking')
                <p class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</p>
            @enderror

            <div class="flex flex-wrap items-center gap-4">
                <button type="submit" class="btn btn-primary btn-lg" wire:loading.attr="disabled" @disabled(! $check?->isBookable() || $methods === [])>
                    <span wire:loading.remove wire:target="confirm">Confirm reservation</span>
                    <span wire:loading wire:target="confirm">Confirming…</span>
                </button>
                <a href="{{ route('branches.rooms', ['branch' => $branch, 'check_in' => $period->checkIn->toDateString(), 'check_out' => $period->checkOut->toDateString(), 'guests' => $guests]) }}" class="btn btn-ghost">Change stay</a>
            </div>
        </form>

        <aside class="lg:col-span-5" aria-labelledby="summary-title">
            <div class="card sticky top-24 overflow-hidden">
                <div class="aspect-[16/9]">
                    @if ($type->cover_image_path)
                        <img src="{{ Storage::disk('public')->url($type->cover_image_path) }}" alt="" class="h-full w-full object-cover">
                    @else
                        <x-art.landscape :seed="$type->id + 40" :mood="\App\Support\Artwork::moodFor(null, $type->id)" />
                    @endif
                </div>
                <div class="p-6">
                    <h2 id="summary-title" class="font-display text-2xl">{{ $type->name }}</h2>
                    <p class="text-sm text-forest-900/65">{{ $branch->name }}</p>
                    <dl class="mt-5 grid grid-cols-2 gap-3 text-sm">
                        <div><dt class="text-forest-900/55">Check-in</dt><dd class="font-medium">{{ $period->checkIn->format('D d M Y') }}</dd></div>
                        <div><dt class="text-forest-900/55">Check-out</dt><dd class="font-medium">{{ $period->checkOut->format('D d M Y') }}</dd></div>
                        <div><dt class="text-forest-900/55">Guests</dt><dd class="font-medium">{{ $guests }}</dd></div>
                        <div><dt class="text-forest-900/55">Units</dt><dd class="font-medium">{{ $check->unitsNeeded }}</dd></div>
                    </dl>

                    @if ($check->quote)
                        <table class="mt-6 w-full text-sm">
                            <caption class="sr-only">Price breakdown</caption>
                            <tbody class="divide-y divide-forest-900/10">
                                @foreach ($check->quote->nights as $night)
                                    <tr>
                                        <td class="py-2">{{ $night['date']->format('D d M') }}@if ($night['rate']) <span class="text-xs text-forest-900/50">· {{ $night['rate'] }}</span>@endif</td>
                                        <td class="py-2 text-right tabular-nums">{{ $night['unit_price']->format() }} × {{ $check->unitsNeeded }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr class="border-t-2 border-forest-900/15">
                                    <th scope="row" class="pt-3 text-left font-display text-lg">Total</th>
                                    <td class="pt-3 text-right text-lg font-semibold tabular-nums">{{ $check->quote->total->format() }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    @endif

                    @unless ($check->isBookable())
                        <p class="mt-4 rounded-xl bg-red-50 px-3 py-2 text-sm text-red-800" role="alert">Sorry — this stay is no longer available for your dates.</p>
                    @endunless
                    <p class="mt-4 text-xs text-forest-900/55">Free cancellation until {{ $branch->free_cancellation_hours }} hours before check-in. Check-in from {{ substr((string) $branch->check_in_time, 0, 5) }}.</p>
                </div>
            </div>
        </aside>
    @endif
</div>
