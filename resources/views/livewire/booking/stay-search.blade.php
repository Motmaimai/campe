<div @if ($showCatalog) x-data @endif>
    <form wire:submit.prevent data-analytics-event="availability_search" @class(['grid gap-1 rounded-2xl bg-white p-1.5 shadow-(--shadow-soft) md:grid-cols-[1.6fr_1fr_1fr] md:items-center', 'border border-forest-900/15' => $showCatalog, 'border-[3px] border-ember-400' => ! $showCatalog]) aria-label="{{ __('Tìm phòng trống') }}">
        <x-ui.date-range variant="search" wire-in="checkIn" wire-out="checkOut" :min="$today" data-stay-date class="md:border-r md:border-forest-900/10" />
        <x-ui.guest-picker wire:model.live="guests" :value="$guests" variant="search" class="md:border-r md:border-forest-900/10" />
        <x-ui.select wire:model.live="kind" :value="$kind" variant="search" icon="heroicon-o-home-modern" :label="__('Loại chỗ ở')" :options="$kindOptions" :placeholder="__('Tất cả loại chỗ ở')" />
    </form>

    <div class="mt-8" aria-live="polite">
        @if ($error)
            <p class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $error }}</p>
        @elseif (! $period)
            @if ($showCatalog)
                <div class="mb-5">
                    <h2 class="text-xl sm:text-2xl">{{ __('Các hạng chỗ nghỉ') }}</h2>
                    <p class="mt-1 text-sm text-forest-900/70">{{ __('Chọn ngày để xem chỗ còn trống và tổng giá cho kỳ nghỉ.') }}</p>
                </div>
                <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3" wire:loading.class="opacity-50">
                    @forelse ($catalog as $type)
                        <article id="stay-{{ $type->slug }}" wire:key="catalog-{{ $type->id }}" class="flex min-w-0 scroll-mt-32 flex-col overflow-hidden rounded-(--radius-card) border border-forest-900/10 bg-white shadow-(--shadow-soft)">
                            <x-branch.stay-photos :stay="$type" :mood="\App\Support\Artwork::moodFor(null, $type->id)" :thumbnails="true" />
                            <div class="flex flex-1 flex-col p-5">
                                <h3 class="text-xl">{{ $type->name }}</h3>
                                <p class="mt-2 text-sm text-forest-900/75">
                                    {{ __('Tối đa :count khách', ['count' => $type->max_guests]) }}
                                    @if ($type->bed_configuration) · {{ $type->bed_configuration }} @endif
                                    @if ($type->size_sqm) · {{ $type->size_sqm }} m² @endif
                                </p>
                                @if ($type->description)
                                    <p class="mt-3 line-clamp-2 text-sm text-forest-900/70">{{ $type->description }}</p>
                                @endif
                                @if ($type->amenities->isNotEmpty())
                                    <ul class="mt-3 flex flex-wrap gap-1.5">
                                        @foreach ($type->amenities->take(4) as $amenity)
                                            <li class="rounded-md bg-forest-50 px-2 py-1 text-xs text-forest-800">{{ $amenity->name }}</li>
                                        @endforeach
                                    </ul>
                                @endif
                                <div class="mt-auto pt-5">
                                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-forest-900/10 pt-4">
                                        <div>
                                            <p class="text-xs text-forest-900/70">{{ __('Giá tham khảo / đêm') }}</p>
                                            <p class="text-lg font-bold tabular-nums">{{ format_money($type->base_price) }}</p>
                                        </div>
                                        <button type="button" @click.stop="const trigger = $root.querySelector('[data-stay-date] button'); trigger.focus(); trigger.click()" class="btn btn-secondary btn-sm">{{ __('Chọn ngày') }}</button>
                                    </div>
                                </div>
                            </div>
                        </article>
                    @empty
                        <x-empty-state class="sm:col-span-2 xl:col-span-3" :title="__('Không có chỗ ở phù hợp')" icon="heroicon-o-home-modern">{{ __('Thử chọn loại chỗ ở khác.') }}</x-empty-state>
                    @endforelse
                </div>
            @else
                <x-empty-state :title="__('Chọn ngày ở của bạn')" icon="heroicon-o-calendar-days">{{ __('Chọn ngày nhận và trả phòng để xem chỗ còn trống. Ngày trả phòng không tính là một đêm.') }}</x-empty-state>
            @endif
        @else
            <p class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-forest-900/70">
                <span><span class="font-bold text-forest-950">{{ $period->nights() }} {{ __('đêm') }}</span> · {{ $period->checkIn->format('d/m') }} → {{ $period->checkOut->format('d/m/Y') }} · {{ $guests }} {{ __('khách') }}</span>
                <span wire:loading class="text-forest-900/50">{{ __('Đang kiểm tra…') }}</span>
            </p>

            <div wire:loading.class="opacity-50" class="mt-5 grid gap-5 transition-opacity">
                @forelse ($results as $result)
                    @php $type = $result->type; @endphp
                    <article id="stay-{{ $type->slug }}" wire:key="type-{{ $type->id }}" @class(['grid scroll-mt-32 overflow-hidden rounded-(--radius-card) border border-forest-900/10 bg-white shadow-(--shadow-soft) md:grid-cols-[18rem_1fr]', 'opacity-70' => ! $result->isBookable()])>
                        @if ($showCatalog)
                            <x-branch.stay-photos :stay="$type" :mood="\App\Support\Artwork::moodFor(null, $type->id)" />
                        @else
                            <div class="aspect-[16/10] md:aspect-auto">
                                @if ($type->cover_image_path)
                                    <img src="{{ Storage::disk('public')->url($type->cover_image_path) }}" alt="{{ $type->name }}" loading="lazy" class="h-full w-full object-cover">
                                @else
                                    <x-art.landscape :seed="$type->id + 40" :mood="\App\Support\Artwork::moodFor(null, $type->id)" />
                                @endif
                            </div>
                        @endif
                        <div class="flex min-w-0 flex-col gap-4 p-5 sm:flex-row sm:items-end sm:justify-between">
                            <div class="min-w-0">
                                <p class="inline-flex items-center gap-1.5 text-xs font-semibold text-ember-600"><x-icon.camp :name="$type->kind->value" class="h-4 w-4" /> {{ __($type->kind->getLabel()) }}</p>
                                <h2 class="mt-1 text-xl">{{ $type->name }}</h2>
                                <p class="mt-1 text-sm text-forest-900/70">{{ __('Tối đa :count khách mỗi chỗ', ['count' => $type->max_guests]) }} @if ($type->bed_configuration)· {{ $type->bed_configuration }}@endif</p>
                                @if ($showCatalog && $type->description)
                                    <p class="mt-2 line-clamp-2 text-sm text-forest-900/70">{{ $type->description }}</p>
                                @endif
                                @if ($type->amenities->isNotEmpty())
                                    <ul class="mt-3 flex flex-wrap gap-1.5">
                                        @foreach ($type->amenities->take(5) as $amenity)<li class="rounded-md bg-forest-50 px-2 py-0.5 text-xs text-forest-800">{{ $amenity->name }}</li>@endforeach
                                    </ul>
                                @endif
                                <p class="mt-3 text-sm">
                                    @if ($result->availableUnits === 0)
                                        <span class="font-semibold text-red-700">{{ __('Đã kín chỗ cho ngày này') }}</span>
                                    @elseif ($result->availableUnits < $result->unitsNeeded)
                                        <span class="font-semibold text-red-700">{{ __('Chỉ còn :n chỗ — chưa đủ cho :g khách', ['n' => $result->availableUnits, 'g' => $guests]) }}</span>
                                    @elseif ($result->availableUnits <= 2)
                                        <span class="font-semibold text-earth-600">{{ __('Chỉ còn :n chỗ', ['n' => $result->availableUnits]) }}</span>
                                    @else
                                        <span class="font-medium text-forest-700">{{ __('Còn :n chỗ', ['n' => $result->availableUnits]) }}</span>
                                    @endif
                                    @if ($result->unitsNeeded > 1)<span class="text-forest-900/60"> · {{ __('cần :n chỗ cho nhóm của bạn', ['n' => $result->unitsNeeded]) }}</span>@endif
                                </p>
                            </div>
                            <div class="shrink-0 sm:text-right">
                                @if ($result->quote)
                                    <p class="text-xs text-forest-900/60">{{ __('Tổng cho :n đêm', ['n' => $period->nights()]) }}@if ($result->unitsNeeded > 1) · {{ $result->unitsNeeded }} {{ __('chỗ') }}@endif</p>
                                    <p class="text-2xl font-bold">{{ $result->quote->total->format() }}</p>
                                    @php($rateNames = collect($result->quote->nights)->pluck('rate')->filter()->unique())
                                    @if ($rateNames->isNotEmpty() || $result->quote->nightCount() > 1)
                                        {{-- Explains why the total differs from "giá từ … / đêm". --}}
                                        <p class="text-xs text-forest-900/60">
                                            {{ __('TB :price / đêm', ['price' => $result->quote->averageNightly()->format()]) }}@if ($rateNames->isNotEmpty()) · {{ __('gồm giá :rates', ['rates' => $rateNames->implode(', ')]) }}@endif
                                        </p>
                                    @endif
                                @else
                                    <p class="text-sm text-forest-900/60">{{ __('Nhóm quá đông để đặt trực tuyến — vui lòng liên hệ điểm đến.') }}</p>
                                @endif
                                @if ($result->isBookable() && $branch->isBookable())
                                    <a href="{{ route('checkout.stay', ['branch' => $branch, 'type' => $type->id, 'check_in' => $period->checkIn->toDateString(), 'check_out' => $period->checkOut->toDateString(), 'guests' => $guests, 'quantity' => $result->unitsNeeded]) }}"
                                       class="btn btn-primary mt-3">{{ __('Đặt ngay') }}</a>
                                @endif
                            </div>
                        </div>
                    </article>
                @empty
                    <x-empty-state :title="__('Không có chỗ ở phù hợp')" icon="heroicon-o-home-modern">{{ __('Thử loại chỗ ở hoặc ngày khác.') }}</x-empty-state>
                @endforelse
            </div>
        @endif
    </div>
</div>
