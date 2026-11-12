<div>
    {{-- Province selector --}}
    <nav aria-label="{{ __('Tỉnh / thành phố') }}" class="border-b border-forest-900/10 pb-6">
        <ul class="flex flex-wrap gap-2">
            <li>
                <button type="button" wire:click="$set('provinceSlug', '')" @class(['chip', 'chip-active' => $provinceSlug === '']) @if ($provinceSlug === '') aria-current="true" @endif>{{ __('Toàn quốc') }}</button>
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
        <aside class="lg:col-span-3" aria-label="{{ __('Bộ lọc') }}">
            <div class="grid gap-6 lg:sticky lg:top-[calc(var(--site-header-h)+1.5rem)]">
                <div class="grid gap-3 rounded-(--radius-card) border border-forest-900/10 bg-white p-4">
                    <p class="text-sm font-bold">{{ __('Ngày ở') }}</p>
                    <label class="grid gap-1 text-sm">
                        <span class="text-forest-900/65">{{ __('Nhận phòng') }}</span>
                        <input type="date" wire:model.live="checkIn" min="{{ $minDate }}" class="field-input">
                    </label>
                    <label class="grid gap-1 text-sm">
                        <span class="text-forest-900/65">{{ __('Trả phòng') }}</span>
                        <input type="date" wire:model.live="checkOut" min="{{ $checkIn ?: $minDate }}" class="field-input">
                    </label>
                    <x-ui.guest-picker wire:model.live="guests" :value="$guests" />
                    <p class="text-xs text-forest-900/55">{{ __('Chọn ngày để mở thẳng trang phòng trống của từng điểm đến.') }}</p>
                </div>

                <div>
                    <label for="branch-search" class="field-label">{{ __('Tìm kiếm') }}</label>
                    <div class="relative">
                        <x-heroicon-m-magnifying-glass class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-forest-900/40" />
                        <input id="branch-search" type="search" wire:model.live.debounce.350ms="search" placeholder="{{ __('Tên, địa danh hoặc tỉnh') }}" class="field-input pl-9" maxlength="80">
                    </div>
                </div>

                <x-ui.select wire:model.live="kind" :value="$kind" :label="__('Loại chỗ ở')" :options="$kindOptions" :placeholder="__('Tất cả loại chỗ ở')" />

                @if ($amenities->isNotEmpty())
                    <fieldset>
                        <legend class="field-label">{{ __('Tiện ích') }}</legend>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($amenities as $amenity)
                                <button type="button" wire:click="toggleAmenity({{ $amenity->id }})" aria-pressed="{{ in_array($amenity->id, $amenityIds, true) ? 'true' : 'false' }}"
                                    @class(['chip text-xs', 'chip-active' => in_array($amenity->id, $amenityIds, true)])>{{ $amenity->name }}</button>
                            @endforeach
                        </div>
                    </fieldset>
                @endif

                @if ($hasFilters)
                    <button type="button" wire:click="clearFilters" class="btn btn-ghost btn-sm justify-self-start">{{ __('Xóa bộ lọc') }}</button>
                @endif
            </div>
        </aside>

        {{-- Results --}}
        <section class="lg:col-span-9" aria-live="polite">
            <div class="flex items-center justify-between gap-4">
                <p class="text-sm text-forest-900/70">
                    <span class="font-bold text-forest-950">{{ $results->total() }}</span> {{ __('điểm đến') }}{{ $province ? ' '.__('tại :name', ['name' => $province->name]) : '' }}
                </p>
                <span wire:loading class="text-sm text-forest-900/60">{{ __('Đang cập nhật…') }}</span>
            </div>

            <div wire:loading.class="opacity-50" class="mt-5 transition-opacity">
                @if ($results->isEmpty())
                    <x-empty-state :title="$province ? __('Chưa có Campe tại :name', ['name' => $province->name]) : __('Không có điểm đến phù hợp')" icon="heroicon-o-map">
                        @if ($hasFilters)
                            {{ __('Thử bỏ bớt bộ lọc, hoặc') }} <button type="button" wire:click="clearFilters" class="font-semibold text-forest-700 underline">{{ __('xóa tất cả bộ lọc') }}</button>.
                        @else
                            {{ __('Chúng tôi đang tìm thêm địa điểm mới. Trong lúc chờ,') }} <button type="button" wire:click="$set('provinceSlug', '')" class="font-semibold text-forest-700 underline">{{ __('xem tất cả điểm đến') }}</button>.
                        @endif
                    </x-empty-state>
                @else
                    <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach ($results as $branch)
                            <x-branch-card :branch="$branch" :query="$stayQuery" wire:key="branch-{{ $branch->id }}" heading-level="h2" />
                        @endforeach
                    </div>

                    <div class="mt-8">{{ $results->links() }}</div>

                    @if ($markers !== [])
                        <div wire:key="map-{{ md5(json_encode($markers)) }}" x-data="campeMap({ markers: @js($markers) })" class="mt-10 overflow-hidden rounded-(--radius-card) border border-forest-900/10">
                            <h2 class="sr-only">{{ __('Bản đồ điểm đến') }}</h2>
                            <div x-ref="map" class="h-[22rem] w-full bg-forest-50" role="region" aria-label="{{ __('Bản đồ điểm đến') }}"></div>
                            <p x-show="status === 'error'" x-cloak class="p-4 text-sm text-forest-900/70">{{ __('Không tải được bản đồ. Địa chỉ có trên trang của từng điểm đến.') }}</p>
                        </div>
                    @endif
                @endif
            </div>
        </section>
    </div>
</div>
