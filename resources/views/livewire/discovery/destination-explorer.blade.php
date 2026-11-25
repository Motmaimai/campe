<div x-data="{ drawer: false }" @keydown.escape.window="drawer = false">
    {{-- ================= Search band ================= --}}
    <section class="bg-topo-dark pt-(--site-header-h) text-ivory-50">
        <div class="container-campe pt-8 pb-10">
            <nav aria-label="{{ __('Đường dẫn') }}" class="text-sm text-ivory-100/65">
                <ol class="flex flex-wrap gap-2">
                    <li><a href="{{ route('home') }}" class="hover:text-ivory-50">{{ __('Trang chủ') }}</a></li>
                    <li aria-hidden="true">/</li>
                    <li @if (! $province) aria-current="page" @endif><a href="{{ route('destinations.index') }}" class="hover:text-ivory-50">{{ __('Điểm đến') }}</a></li>
                    @if ($province)
                        <li aria-hidden="true">/</li>
                        <li aria-current="page" class="text-ivory-50">{{ $province->name }}</li>
                    @endif
                </ol>
            </nav>
            <h1 class="mt-3 text-2xl text-white sm:text-3xl">
                {{ $province ? __('Điểm cắm trại tại :name', ['name' => $province->name]) : __('Tìm điểm cắm trại của bạn') }}
            </h1>

            <div class="mt-6 grid gap-1 rounded-2xl border-[3px] border-ember-400 bg-white p-1.5 text-forest-950 shadow-(--shadow-lift) md:grid-cols-[1.3fr_1.6fr_1fr]">
                <x-ui.select wire:model.live="provinceSlug" :value="$provinceSlug" variant="search" :label="__('Điểm đến')" icon="heroicon-o-map-pin"
                             :searchable="true" :placeholder="__('Toàn quốc')" :search-placeholder="__('Gõ tên tỉnh…')" :options="$provinceOptions"
                             class="md:border-r md:border-forest-900/10" />
                <x-ui.date-range variant="search" wire-in="checkIn" wire-out="checkOut" :min="$minDate" class="md:border-r md:border-forest-900/10" />
                <x-ui.guest-picker wire:model.live="guests" :value="$guests" variant="search" />
            </div>
            <p class="mt-3 flex items-center gap-2 text-sm text-ivory-100/70">
                <x-heroicon-o-information-circle class="h-4 w-4 shrink-0" />
                @if ($stayQuery)
                    {{ __('Bấm "Xem chỗ trống" để thấy giá chính xác cho ngày bạn chọn.') }}
                    <button type="button" wire:click="clearDates" class="font-semibold text-ivory-50 underline">{{ __('Bỏ chọn ngày') }}</button>
                @else
                    {{ __('Chọn ngày để xem thẳng chỗ còn trống và tổng giá của từng điểm đến.') }}
                @endif
            </p>
        </div>
    </section>
    <x-site.pine-ridge class="rotate-180 bg-ivory-50 text-forest-900" />

    <div class="container-campe mt-4 grid gap-8 lg:grid-cols-12">
        {{-- ================= Filters (sidebar on desktop, drawer on mobile) ================= --}}
        <aside id="filters" class="hidden lg:col-span-3 lg:block"
               :class="drawer && 'max-lg:fixed! max-lg:inset-0 max-lg:z-[80] max-lg:block! max-lg:bg-forest-950/50'"
               @click.self="drawer = false"
               aria-label="{{ __('Bộ lọc') }}">
            <div class="max-lg:fixed max-lg:inset-y-0 max-lg:right-0 max-lg:flex max-lg:w-full max-lg:max-w-sm max-lg:flex-col max-lg:bg-ivory-50 max-lg:shadow-(--shadow-lift) lg:sticky lg:top-[calc(var(--site-header-h)+1rem)]">
                <div class="flex shrink-0 items-center justify-between border-b border-forest-900/10 px-5 py-4 lg:hidden">
                    <p class="text-lg font-bold">{{ __('Bộ lọc') }}</p>
                    <button type="button" @click="drawer = false" class="rounded-full p-2 hover:bg-forest-900/5" aria-label="{{ __('Đóng bộ lọc') }}"><x-heroicon-m-x-mark class="h-5 w-5" /></button>
                </div>
                <div class="max-lg:min-h-0 max-lg:flex-1 max-lg:overflow-y-auto max-lg:px-5 max-lg:py-4">

                <button type="button" wire:click="$set('view', 'map')" @click="drawer = false"
                        class="group relative mb-5 flex h-28 w-full items-end overflow-hidden rounded-(--radius-card) border border-forest-900/10 bg-forest-100 p-3 text-left">
                    <x-art.landscape :seed="11" mood="mist" :tent="false" class="absolute inset-0 opacity-70" />
                    <span class="relative inline-flex items-center gap-1.5 rounded-full bg-white px-3 py-1.5 text-sm font-semibold text-forest-900 shadow-sm group-hover:bg-forest-50">
                        <x-heroicon-m-map class="h-4 w-4 text-ember-500" /> {{ __('Xem trên bản đồ') }}
                    </span>
                </button>

                <div class="divide-y divide-forest-900/10 rounded-(--radius-card) border border-forest-900/10 bg-white">
                    <div class="flex items-center justify-between px-4 py-3">
                        <p class="font-bold">{{ __('Lọc theo') }}</p>
                        @if ($filterCount > 0)
                            <button type="button" wire:click="clearFilters" class="text-sm font-semibold text-forest-700 hover:underline">{{ __('Xóa tất cả') }}</button>
                        @endif
                    </div>

                    <div class="px-4 py-4">
                        <label for="branch-search" class="mb-2 block text-sm font-semibold">{{ __('Tìm theo tên') }}</label>
                        <div class="relative">
                            <x-heroicon-m-magnifying-glass class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-forest-900/40" />
                            <input id="branch-search" type="search" wire:model.live.debounce.350ms="search" placeholder="{{ __('VD: Sa Pa, đồi chè…') }}" class="field-input py-2 pl-9" maxlength="80">
                        </div>
                    </div>

                    <fieldset class="px-4 py-4">
                        <legend class="float-left mb-2 w-full text-sm font-semibold">{{ __('Loại chỗ ở') }}</legend>
                        <ul class="clear-both grid gap-1">
                            @foreach (\App\Enums\Accommodation\AccommodationKind::cases() as $kind)
                                @php $count = $facets['kinds'][$kind->value] ?? 0; $checked = in_array($kind->value, $kindValues, true); @endphp
                                <li>
                                    <label @class(['flex cursor-pointer items-center gap-3 rounded-lg px-2 py-1.5 text-sm hover:bg-forest-50', 'opacity-45' => $count === 0 && ! $checked])>
                                        <input type="checkbox" class="h-4 w-4 rounded border-forest-900/30 text-forest-700 focus:ring-forest-600" wire:click="toggleKind('{{ $kind->value }}')" @checked($checked) @disabled($count === 0 && ! $checked)>
                                        <x-icon.camp :name="$kind->value" class="h-4 w-4 text-forest-600" />
                                        <span class="flex-1">{{ __($kind->getLabel()) }}</span>
                                        <span class="text-xs text-forest-900/50 tabular-nums">{{ $count }}</span>
                                    </label>
                                </li>
                            @endforeach
                        </ul>
                    </fieldset>

                    <fieldset class="px-4 py-4">
                        <legend class="float-left mb-2 w-full text-sm font-semibold">{{ __('Giá mỗi đêm') }}</legend>
                        <ul class="clear-both grid gap-1" role="radiogroup">
                            @foreach (\App\Data\BranchSearchCriteria::PRICE_BANDS as $band => $range)
                                @php $count = $facets['prices'][$band] ?? 0; $checked = $priceBand === $band; @endphp
                                <li>
                                    <label @class(['flex cursor-pointer items-center gap-3 rounded-lg px-2 py-1.5 text-sm hover:bg-forest-50', 'opacity-45' => $count === 0 && ! $checked])>
                                        <input type="radio" name="price-band" class="h-4 w-4 border-forest-900/30 text-forest-700 focus:ring-forest-600" wire:click="setPrice('{{ $band }}')" @checked($checked) @disabled($count === 0 && ! $checked)>
                                        <span class="flex-1">{{ \App\Livewire\Discovery\DestinationExplorer::priceLabel($band) }}</span>
                                        <span class="text-xs text-forest-900/50 tabular-nums">{{ $count }}</span>
                                    </label>
                                </li>
                            @endforeach
                        </ul>
                        <p class="mt-2 px-2 text-xs text-forest-900/50">{{ __('Có ít nhất một loại chỗ ở trong khoảng giá này.') }}</p>
                    </fieldset>

                    @if ($amenities->isNotEmpty())
                        <fieldset class="px-4 py-4">
                            <legend class="float-left mb-2 w-full text-sm font-semibold">{{ __('Tiện ích') }}</legend>
                            <ul class="clear-both grid gap-1">
                                @foreach ($amenities as $i => $amenity)
                                    @php $checked = in_array($amenity->id, $amenityIds, true); @endphp
                                    @if ($showAllAmenities || $i < 6 || $checked)
                                        <li>
                                            <label class="flex cursor-pointer items-center gap-3 rounded-lg px-2 py-1.5 text-sm hover:bg-forest-50">
                                                <input type="checkbox" class="h-4 w-4 rounded border-forest-900/30 text-forest-700 focus:ring-forest-600" wire:click="toggleAmenity({{ $amenity->id }})" @checked($checked)>
                                                <span class="flex-1">{{ $amenity->name }}</span>
                                                <span class="text-xs text-forest-900/50 tabular-nums">{{ $facets['amenities'][$amenity->id] ?? 0 }}</span>
                                            </label>
                                        </li>
                                    @endif
                                @endforeach
                            </ul>
                            @if ($amenities->count() > 6)
                                <button type="button" wire:click="$toggle('showAllAmenities')" class="mt-2 inline-flex items-center gap-1 px-2 text-sm font-semibold text-forest-700 hover:underline">
                                    {{ $showAllAmenities ? __('Thu gọn') : __('Xem thêm :n tiện ích', ['n' => $amenities->count() - 6]) }}
                                    <x-heroicon-m-chevron-down @class(['h-4 w-4 transition', 'rotate-180' => $showAllAmenities]) />
                                </button>
                            @endif
                        </fieldset>
                    @endif
                </div>

                </div>
                <div class="shrink-0 border-t border-forest-900/10 bg-white p-4 lg:hidden">
                    <button type="button" @click="drawer = false" class="btn btn-primary w-full">{{ __('Xem :n kết quả', ['n' => $results->total()]) }}</button>
                </div>
            </div>
        </aside>

        {{-- ================= Results ================= --}}
        <section class="min-w-0 lg:col-span-9" aria-labelledby="results-heading">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 id="results-heading" class="text-lg font-bold">
                        {{ __(':n điểm đến', ['n' => $results->total()]) }}{{ $province ? ' '.__('tại :name', ['name' => $province->name]) : '' }}
                    </h2>
                    @if ($stayQuery)
                        <p class="text-sm text-forest-900/60">{{ \Carbon\CarbonImmutable::parse($stayQuery['check_in'])->format('d/m') }} → {{ \Carbon\CarbonImmutable::parse($stayQuery['check_out'])->format('d/m/Y') }} · {{ $stayQuery['guests'] }} {{ __('khách') }}</p>
                    @endif
                </div>
                <div class="flex w-full min-w-0 flex-wrap items-center gap-2 sm:w-auto sm:flex-nowrap">
                    <button type="button" @click="drawer = true" class="btn btn-secondary btn-sm h-15 lg:hidden" aria-controls="filters" :aria-expanded="drawer.toString()">
                        <x-heroicon-m-adjustments-horizontal class="h-4 w-4" /> {{ __('Bộ lọc') }}
                        @if ($filterCount > 0)<span class="rounded-full bg-forest-800 px-1.5 text-xs text-ivory-50">{{ $filterCount }}</span>@endif
                    </button>
                    <x-ui.select wire:model.live="sort" :value="$sort" variant="search" icon="heroicon-o-arrows-up-down" :label="__('Sắp xếp')" :options="$sortOptions"
                                 class="h-15 min-w-0 flex-1 rounded-xl border border-forest-900/15 bg-white sm:w-56 sm:flex-none [&>button]:h-full [&>button]:py-0" />
                    <div class="inline-flex h-15 items-stretch rounded-xl border border-forest-900/15 bg-white p-1" role="group" aria-label="{{ __('Kiểu hiển thị') }}">
                        @foreach (['list' => [__('Danh sách'), 'heroicon-m-list-bullet'], 'map' => [__('Bản đồ'), 'heroicon-m-map']] as $mode => [$label, $icon])
                            <button type="button" wire:click="$set('view', '{{ $mode }}')" aria-pressed="{{ $view === $mode ? 'true' : 'false' }}"
                                    @class(['inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-semibold transition', 'bg-forest-800 text-ivory-50' => $view === $mode, 'text-forest-900 hover:bg-forest-50' => $view !== $mode])>
                                <x-dynamic-component :component="$icon" class="h-4 w-4" /> <span class="max-sm:sr-only">{{ $label }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>
            </div>

            @if ($chips !== [])
                <ul class="mt-3 flex flex-wrap items-center gap-2" aria-label="{{ __('Bộ lọc đang áp dụng') }}">
                    @foreach ($chips as $chip)
                        <li>
                            <button type="button" wire:click="{{ $chip['action'] }}" class="inline-flex items-center gap-1.5 rounded-full border border-forest-800/25 bg-forest-50 px-3 py-1 text-sm text-forest-900 hover:border-forest-800" aria-label="{{ __('Bỏ lọc :name', ['name' => $chip['label']]) }}">
                                {{ $chip['label'] }} <x-heroicon-m-x-mark class="h-3.5 w-3.5" />
                            </button>
                        </li>
                    @endforeach
                    <li><button type="button" wire:click="clearFilters" class="px-2 text-sm font-semibold text-forest-700 hover:underline">{{ __('Xóa tất cả') }}</button></li>
                </ul>
            @endif

            <div class="relative mt-5" aria-live="polite">
                <div wire:loading.delay class="absolute inset-x-0 -top-3 h-0.5 overflow-hidden rounded bg-forest-100"><div class="h-full w-1/3 animate-pulse bg-ember-400"></div></div>

                @if ($results->isEmpty())
                    <x-empty-state :title="$filterCount === 0 && $province ? __('Chưa có Campe tại :name', ['name' => $province->name]) : __('Không có điểm đến phù hợp')" icon="heroicon-o-map">
                        @if ($filterCount > 0)
                            {{ __('Thử bỏ bớt bộ lọc, hoặc') }} <button type="button" wire:click="clearFilters" class="font-semibold text-forest-700 underline">{{ __('xóa tất cả bộ lọc') }}</button>.
                        @else
                            {{ __('Chúng tôi đang tìm thêm địa điểm mới. Trong lúc chờ,') }} <button type="button" wire:click="$set('provinceSlug', '')" class="font-semibold text-forest-700 underline">{{ __('xem tất cả điểm đến') }}</button>.
                        @endif
                    </x-empty-state>
                @elseif ($view === 'map')
                    <div class="grid gap-4 xl:grid-cols-[1fr_20rem]">
                        <div wire:key="map-{{ md5(json_encode($markers)) }}" x-data="campeMap({ markers: @js($markers) })" class="overflow-hidden rounded-(--radius-card) border border-forest-900/10 bg-forest-50">
                            <div x-ref="map" class="h-[32rem] w-full" role="region" aria-label="{{ __('Bản đồ điểm đến') }}"></div>
                            <p x-show="status === 'error'" x-cloak class="p-4 text-sm text-forest-900/70">{{ __('Không tải được bản đồ. Địa chỉ có trên trang của từng điểm đến.') }}</p>
                        </div>
                        <ul class="grid max-h-[32rem] content-start gap-2 overflow-y-auto">
                            @foreach ($results as $branch)
                                <li wire:key="m-{{ $branch->id }}">
                                    <a href="{{ $stayQuery && $branch->isBookable() && $branch->stay_count ? route('branches.rooms', ['branch' => $branch, ...$stayQuery]) : route('branches.show', $branch) }}"
                                       class="flex items-center justify-between gap-3 rounded-xl border border-forest-900/10 bg-white p-3 hover:border-forest-700/40">
                                        <span class="min-w-0">
                                            <span class="block truncate text-sm font-bold">{{ $branch->name }}</span>
                                            <span class="block text-xs text-forest-900/60">{{ $branch->province->name }}</span>
                                        </span>
                                        @if ($branch->from_price)<span class="shrink-0 text-sm font-bold">{{ format_money($branch->from_price) }}</span>@endif
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @else
                    <div class="grid gap-4">
                        @foreach ($results as $branch)
                            <x-branch-result :branch="$branch" :query="$stayQuery" wire:key="branch-{{ $branch->id }}" />
                        @endforeach
                    </div>
                @endif

                @if ($results->hasPages())
                    <div class="mt-8">{{ $results->links() }}</div>
                @endif
            </div>
        </section>
    </div>
</div>
