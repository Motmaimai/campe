<div>
    <form wire:submit.prevent class="card grid gap-4 p-4 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_0.7fr_1fr] lg:items-end" aria-label="Search availability">
        <div>
            <label for="check-in" class="field-label">Check-in</label>
            <input id="check-in" type="date" wire:model.live="checkIn" min="{{ $today }}" class="field-input" required>
        </div>
        <div>
            <label for="check-out" class="field-label">Check-out</label>
            <input id="check-out" type="date" wire:model.live="checkOut" min="{{ $checkIn ?: $today }}" class="field-input" required>
        </div>
        <div>
            <label for="guests" class="field-label">Guests</label>
            <input id="guests" type="number" wire:model.live.debounce.300ms="guests" min="1" max="20" class="field-input" inputmode="numeric">
        </div>
        <div>
            <label for="kind" class="field-label">Type of stay</label>
            <select id="kind" wire:model.live="kind" class="field-input">
                <option value="">All</option>
                @foreach ($kinds as $k)
                    <option value="{{ $k->value }}">{{ $k->getLabel() }}</option>
                @endforeach
            </select>
        </div>
    </form>

    <div class="mt-8" aria-live="polite">
        @if ($error)
            <p class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $error }}</p>
        @elseif (! $period)
            <x-empty-state title="Choose your dates" icon="heroicon-o-calendar-days">Pick check-in and check-out dates to see what's free. The check-out day isn't charged as a night.</x-empty-state>
        @else
            <p class="flex items-center gap-3 text-sm text-forest-900/70">
                <span><span class="font-semibold text-forest-950">{{ $period->nights() }} {{ \Illuminate\Support\Str::plural('night', $period->nights()) }}</span> · {{ $period->checkIn->format('D d M') }} → {{ $period->checkOut->format('D d M Y') }} · {{ $guests }} {{ \Illuminate\Support\Str::plural('guest', $guests) }}</span>
                <span wire:loading class="text-forest-900/50">Checking…</span>
            </p>

            <div wire:loading.class="opacity-50" class="mt-5 grid gap-5 transition-opacity">
                @forelse ($results as $result)
                    @php $type = $result->type; @endphp
                    <article id="stay-{{ $type->slug }}" wire:key="type-{{ $type->id }}" @class(['card grid scroll-mt-32 overflow-hidden md:grid-cols-[18rem_1fr]', 'opacity-70' => ! $result->isBookable()])>
                        <div class="aspect-[16/10] md:aspect-auto">
                            @if ($type->cover_image_path)
                                <img src="{{ Storage::disk('public')->url($type->cover_image_path) }}" alt="{{ $type->name }}" loading="lazy" class="h-full w-full object-cover">
                            @else
                                <x-art.landscape :seed="$type->id + 40" :mood="\App\Support\Artwork::moodFor(null, $type->id)" />
                            @endif
                        </div>
                        <div class="flex flex-col gap-4 p-6 sm:flex-row sm:items-end sm:justify-between">
                            <div>
                                <p class="text-xs font-semibold tracking-wide text-ember-600 uppercase">{{ $type->kind->getLabel() }}</p>
                                <h2 class="mt-1 font-display text-2xl">{{ $type->name }}</h2>
                                <p class="mt-1 text-sm text-forest-900/70">Up to {{ $type->max_guests }} guests per unit @if ($type->bed_configuration)· {{ $type->bed_configuration }}@endif</p>
                                @if ($type->amenities->isNotEmpty())
                                    <ul class="mt-3 flex flex-wrap gap-1.5">
                                        @foreach ($type->amenities->take(5) as $amenity)<li class="rounded-full bg-forest-50 px-2.5 py-1 text-xs text-forest-800">{{ $amenity->name }}</li>@endforeach
                                    </ul>
                                @endif
                                <p class="mt-3 text-sm">
                                    @if ($result->availableUnits === 0)
                                        <span class="font-semibold text-red-700">Fully booked for these dates</span>
                                    @elseif ($result->availableUnits < $result->unitsNeeded)
                                        <span class="font-semibold text-red-700">Only {{ $result->availableUnits }} left — not enough for {{ $guests }} guests</span>
                                    @elseif ($result->availableUnits <= 2)
                                        <span class="font-semibold text-earth-600">Only {{ $result->availableUnits }} left</span>
                                    @else
                                        <span class="text-forest-700">{{ $result->availableUnits }} available</span>
                                    @endif
                                    @if ($result->unitsNeeded > 1)<span class="text-forest-900/60"> · {{ $result->unitsNeeded }} units needed for your group</span>@endif
                                </p>
                            </div>
                            <div class="sm:text-right">
                                @if ($result->quote)
                                    <p class="text-2xl font-semibold">{{ $result->quote->total->format() }}</p>
                                    <p class="text-xs text-forest-900/60">total for {{ $period->nights() }} {{ \Illuminate\Support\Str::plural('night', $period->nights()) }}@if ($result->unitsNeeded > 1) · {{ $result->unitsNeeded }} {{ "units" }}@endif</p>
                                @else
                                    <p class="text-sm text-forest-900/60">Group too large to book online — please contact the branch.</p>
                                @endif
                                @if ($result->isBookable() && $branch->isBookable())
                                    <a href="{{ route('checkout.stay', ['branch' => $branch, 'type' => $type->id, 'check_in' => $period->checkIn->toDateString(), 'check_out' => $period->checkOut->toDateString(), 'guests' => $guests, 'quantity' => $result->unitsNeeded]) }}"
                                       class="btn btn-primary mt-4">Reserve</a>
                                @endif
                            </div>
                        </div>
                    </article>
                @empty
                    <x-empty-state title="No stays match" icon="heroicon-o-home-modern">Try another type of stay or different dates.</x-empty-state>
                @endforelse
            </div>
        @endif
    </div>
</div>
