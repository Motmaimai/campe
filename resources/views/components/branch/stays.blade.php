@props(['branch', 'stays', 'bookable', 'mood'])
@if ($stays->isNotEmpty())
    <section id="stays" class="scroll-mt-32 bg-ivory-100 py-12 lg:py-16">
        <div class="container-campe">
            <div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-4">
                <x-section-heading :eyebrow="__('Nơi bạn nghỉ đêm')" :title="__('Chỗ nghỉ & giá')" :lead="__('Chọn ngày để xem chính xác chỗ còn trống và tổng giá cho kỳ nghỉ của bạn.')" />
                @if ($bookable)
                    <a href="{{ route('branches.rooms', $branch) }}" class="btn btn-primary max-sm:hidden"><x-heroicon-m-calendar-days class="h-5 w-5" /> {{ __('Kiểm tra chỗ trống') }}</a>
                @endif
            </div>
            <ul class="mt-8 grid gap-4 lg:gap-5">
                @foreach ($stays as $stay)
                    <li id="stay-{{ $stay->slug }}" class="card grid scroll-mt-32 overflow-hidden md:grid-cols-[minmax(0,17rem)_minmax(0,1fr)] lg:grid-cols-[minmax(0,19rem)_minmax(0,1fr)_minmax(0,15rem)]">
                        <x-branch.stay-photos :stay="$stay" :mood="$mood" />
                        <div class="min-w-0 p-4 sm:p-6">
                            <h3 class="text-xl font-bold"><a class="hover:underline" href="{{ route('branches.accommodation', ['branch' => $branch, 'stay' => $stay->slug]) }}">{{ $stay->name }}</a></h3>
                            <ul class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm text-forest-900/70">
                                <li class="flex items-center gap-1.5"><x-heroicon-o-user-group class="h-4 w-4" /> {{ __('Tối đa :n khách', ['n' => $stay->max_guests]) }}</li>
                                @if ($stay->bed_configuration)<li class="flex items-center gap-1.5"><x-heroicon-o-moon class="h-4 w-4" /> {{ $stay->bed_configuration }}</li>@endif
                                @if ($stay->size_sqm)<li class="flex items-center gap-1.5"><x-heroicon-o-arrows-pointing-out class="h-4 w-4" /> {{ $stay->size_sqm }} m²</li>@endif
                            </ul>
                            @if ($stay->description)<p class="mt-3 line-clamp-3 text-sm text-forest-900/75">{{ $stay->description }}</p>@endif
                            @if ($stay->amenities->isNotEmpty())
                                <ul class="mt-4 flex flex-wrap gap-1.5">
                                    @foreach ($stay->amenities->take(6) as $amenity)<li class="flex items-center gap-1 rounded-full bg-forest-50 px-2.5 py-1 text-xs text-forest-800"><x-heroicon-m-check class="h-3.5 w-3.5" /> {{ $amenity->name }}</li>@endforeach
                                    @if ($stay->amenities->count() > 6)<li class="rounded-full px-2 py-1 text-xs text-forest-900/55">+{{ $stay->amenities->count() - 6 }}</li>@endif
                                </ul>
                            @endif
                        </div>
                        <div class="flex flex-wrap items-end justify-between gap-x-4 gap-y-3 border-t border-forest-900/8 bg-forest-50/40 p-4 sm:p-6 md:col-span-2 md:items-center lg:col-span-1 lg:flex-col lg:flex-nowrap lg:items-stretch lg:justify-center lg:border-t-0 lg:border-l">
                            <div class="lg:text-right">
                                <p class="text-xs text-forest-900/55">{{ __('Giá từ') }}</p>
                                <p class="text-2xl font-bold tabular-nums">{{ format_money($stay->base_price) }}</p>
                                <p class="text-xs text-forest-900/55">{{ __('mỗi đêm · giá theo ngày có thể thay đổi') }}</p>
                            </div>
                            @if ($bookable)
                                <a href="{{ route('branches.rooms', ['branch' => $branch, 'stay' => $stay->kind->value]) }}" class="btn btn-accent max-[24rem]:w-full lg:w-full">{{ __('Chọn ngày & đặt') }} <x-heroicon-m-arrow-right class="h-4 w-4" /></a>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>
@endif
