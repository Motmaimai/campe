<div>
    {{-- Province selector --}}
    <nav aria-label="Provinces" class="border-b border-forest-900/10 pb-8">
        <ul class="flex flex-wrap gap-2">
            <li>
                <button type="button" wire:click="$set('provinceSlug', '')" @class(['chip', 'chip-active' => $provinceSlug === '']) @if ($provinceSlug === '') aria-current="true" @endif>All of Vietnam</button>
            </li>
            @foreach ($provincesByRegion as $region => $items)
                @foreach ($items as $item)
                    <li>
                        <button type="button" wire:click="$set('provinceSlug', '{{ $item->slug }}')" @class(['chip', 'chip-active' => $provinceSlug === $item->slug]) @if ($provinceSlug === $item->slug) aria-current="true" @endif>
                            {{ $item->name }} <span class="opacity-60">{{ $item->public_branches_count }}</span>
                        </button>
                    </li>
                @endforeach
            @endforeach
        </ul>
    </nav>

    <div class="mt-8 grid gap-10 lg:grid-cols-12">
        {{-- Filters --}}
        <aside class="lg:col-span-3" aria-label="Filters">
            <div class="lg:sticky lg:top-24 grid gap-7">
                <div>
                    <label for="branch-search" class="field-label">Search</label>
                    <div class="relative">
                        <x-heroicon-m-magnifying-glass class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-forest-900/40" />
                        <input id="branch-search" type="search" wire:model.live.debounce.350ms="search" placeholder="Name, place or province" class="field-input pl-9" maxlength="80">
                    </div>
                </div>

                <div>
                    <label for="stay-kind" class="field-label">Type of stay</label>
                    <select id="stay-kind" wire:model.live="kind" class="field-input">
                        <option value="">Any</option>
                        @foreach ($kinds as $k)
                            <option value="{{ $k->value }}">{{ $k->getLabel() }}</option>
                        @endforeach
                    </select>
                </div>

                @if ($amenities->isNotEmpty())
                    <fieldset>
                        <legend class="field-label">Facilities</legend>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($amenities as $amenity)
                                <button type="button" wire:click="toggleAmenity({{ $amenity->id }})" aria-pressed="{{ in_array($amenity->id, $amenityIds, true) ? 'true' : 'false' }}"
                                    @class(['chip text-xs', 'chip-active' => in_array($amenity->id, $amenityIds, true)])>{{ $amenity->name }}</button>
                            @endforeach
                        </div>
                    </fieldset>
                @endif

                @if ($hasFilters)
                    <button type="button" wire:click="clearFilters" class="btn btn-ghost btn-sm justify-self-start">Clear filters</button>
                @endif
            </div>
        </aside>

        {{-- Results --}}
        <section class="lg:col-span-9" aria-live="polite" aria-busy="false" wire:loading.attr="aria-busy">
            <div class="flex items-center justify-between gap-4">
                <p class="text-sm text-forest-900/70">
                    <span class="font-semibold text-forest-950">{{ $results->total() }}</span>
                    {{ \Illuminate\Support\Str::plural('destination', $results->total()) }}{{ $province ? ' in '.$province->name : '' }}
                </p>
                <span wire:loading class="text-sm text-forest-900/60">Updating…</span>
            </div>

            <div wire:loading.class="opacity-50" class="mt-6 transition-opacity">
                @if ($results->isEmpty())
                    <x-empty-state title="{{ $province ? 'No Campe in '.$province->name.' yet' : 'No destinations match' }}" icon="heroicon-o-map">
                        @if ($hasFilters)
                            Try removing a filter, or <button type="button" wire:click="clearFilters" class="font-semibold text-forest-700 underline">clear all filters</button>.
                        @else
                            We're scouting new places. Meanwhile, <button type="button" wire:click="$set('provinceSlug', '')" class="font-semibold text-forest-700 underline">see all destinations</button>.
                        @endif
                    </x-empty-state>
                @else
                    <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach ($results as $branch)
                            <x-branch-card :branch="$branch" wire:key="branch-{{ $branch->id }}" heading-level="h2" />
                        @endforeach
                    </div>

                    <div class="mt-8">{{ $results->links() }}</div>

                    @if ($markers !== [])
                        <div wire:key="map-{{ md5(json_encode($markers)) }}" x-data="campeMap({ markers: @js($markers) })" class="mt-10 overflow-hidden rounded-(--radius-card) border border-forest-900/10">
                            <h2 class="sr-only">Map of destinations</h2>
                            <div x-ref="map" class="h-[22rem] w-full bg-forest-50" role="region" aria-label="Map of destinations"></div>
                            <p x-show="status === 'error'" x-cloak class="p-4 text-sm text-forest-900/70">The map could not be loaded. Addresses are listed on each destination page.</p>
                        </div>
                    @endif
                @endif
            </div>
        </section>
    </div>
</div>
