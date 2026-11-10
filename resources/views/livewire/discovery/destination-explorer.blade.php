<div>
    {{-- Province selector --}}
    <nav aria-label="Tỉnh thành" class="border-b border-forest-900/10 pb-8">
        <ul class="flex flex-wrap gap-2">
            <li>
                <button type="button" wire:click="$set('provinceSlug', '')" @class(['chip', 'chip-active' => $provinceSlug === '']) @if ($provinceSlug === '') aria-current="true" @endif>Tất cả Việt Nam</button>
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
        <aside class="lg:col-span-3" aria-label="Bộ lọc">
            <div class="lg:sticky lg:top-24 grid gap-7">
                <div>
                    <label for="branch-search" class="field-label">Tìm kiếm</label>
                    <div class="relative">
                        <x-heroicon-m-magnifying-glass class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-forest-900/40" />
                        <input id="branch-search" type="search" wire:model.live.debounce.350ms="search" placeholder="Tên, địa điểm hoặc tỉnh thành" class="field-input pl-9" maxlength="80">
                    </div>
                </div>

                <div>
                    <label for="stay-kind" class="field-label">Loại hình lưu trú</label>
                    <select id="stay-kind" wire:model.live="kind" class="field-input">
                        <option value="">Tất cả</option>
                        @foreach ($kinds as $k)
                            <option value="{{ $k->value }}">{{ $k->getLabel() }}</option>
                        @endforeach
                    </select>
                </div>

                @if ($amenities->isNotEmpty())
                    <fieldset>
                        <legend class="field-label">Tiện ích</legend>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($amenities as $amenity)
                                <button type="button" wire:click="toggleAmenity({{ $amenity->id }})" aria-pressed="{{ in_array($amenity->id, $amenityIds, true) ? 'true' : 'false' }}"
                                    @class(['chip text-xs', 'chip-active' => in_array($amenity->id, $amenityIds, true)])>{{ $amenity->name }}</button>
                            @endforeach
                        </div>
                    </fieldset>
                @endif

                @if ($hasFilters)
                    <button type="button" wire:click="clearFilters" class="btn btn-ghost btn-sm justify-self-start">Xóa bộ lọc</button>
                @endif
            </div>
        </aside>

        {{-- Results --}}
        <section class="lg:col-span-9" aria-live="polite" aria-busy="false" wire:loading.attr="aria-busy">
            <div class="flex items-center justify-between gap-4">
                <p class="text-sm text-forest-900/70">
                    <span class="font-semibold text-forest-950">{{ $results->total() }}</span>
                    {{ $results->total() > 1 ? 'điểm đến' : 'điểm đến' }}{{ $province ? ' tại '.$province->name : '' }}
                </p>
                <span wire:loading class="text-sm text-forest-900/60">Đang cập nhật…</span>
            </div>

            <div wire:loading.class="opacity-50" class="mt-6 transition-opacity">
                @if ($results->isEmpty())
                    <x-empty-state title="{{ $province ? 'Chưa có cơ sở Campe nào tại '.$province->name : 'Không tìm thấy điểm đến phù hợp' }}" icon="heroicon-o-map">
                        @if ($hasFilters)
                            Hãy thử bỏ bớt bộ lọc, hoặc <button type="button" wire:click="clearFilters" class="font-semibold text-forest-700 underline">xóa tất cả bộ lọc</button>.
                        @else
                            Chúng tôi đang khảo sát các địa điểm mới. Trong lúc chờ đợi, hãy <button type="button" wire:click="$set('provinceSlug', '')" class="font-semibold text-forest-700 underline">xem tất cả điểm đến</button>.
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
                            <h2 class="sr-only">Bản đồ các điểm đến</h2>
                            <div x-ref="map" class="h-[22rem] w-full bg-forest-50" role="region" aria-label="Bản đồ các điểm đến"></div>
                            <p x-show="status === 'error'" x-cloak class="p-4 text-sm text-forest-900/70">Không thể tải bản đồ. Địa chỉ chi tiết được liệt kê trên trang của từng điểm đến.</p>
                        </div>
                    @endif
                @endif
            </div>
        </section>
    </div>
</div>
