@php
    $mood = \App\Support\Artwork::moodFor(null, $branch->id);
@endphp
<x-layouts.app :title="$branch->name.' · '.__('Điểm đến')" :description="$branch->tagline" :overlay-header="true" :canonical="route('destinations.index')" :og-image="$cover"
    :noindex="(bool) $branch->seo_noindex" :robots="request()->hasAny(['stay','check_in','check_out','guests']) ? 'noindex, follow' : null">
    <section class="relative isolate grid min-h-[32rem] items-end overflow-hidden bg-forest-950 pt-(--site-header-h) text-ivory-50 sm:min-h-[40rem]" aria-labelledby="destination-title">
        <div class="absolute inset-0 -z-20">
            @if ($cover)
                <img src="{{ $cover }}" alt="" fetchpriority="high" class="h-full w-full object-cover">
            @else
                <x-art.landscape :seed="$branch->id" :mood="$mood" class="h-full w-full" />
            @endif
        </div>
        <div class="absolute inset-0 -z-10 bg-linear-to-t from-forest-950 via-forest-950/60 to-forest-950/35"></div>
        <div class="container-campe pt-20 pb-12 sm:pb-16">
            <p class="mb-3 flex items-center gap-2 text-sm font-semibold text-ivory-100">
                <x-heroicon-o-map-pin class="h-5 w-5 text-ember-300" /> {{ $branch->province->name }}
            </p>
            <h1 id="destination-title" class="max-w-4xl text-display-xl text-white">{{ $branch->name }}</h1>
            @if ($branch->tagline)
                <p class="mt-4 max-w-2xl text-base text-ivory-100 sm:text-lg">{{ $branch->tagline }}</p>
            @endif
            <div class="mt-7 flex flex-wrap gap-3">
                @if ($bookable)
                    <a href="#dat-cho" class="btn btn-accent"><x-heroicon-o-calendar-days class="h-5 w-5" /> {{ __('Kiểm tra chỗ trống') }}</a>
                @endif
                <a href="{{ route('branches.show', $branch) }}" class="btn btn-light">{{ __('Thông tin cơ sở') }} <x-heroicon-m-arrow-right class="h-4 w-4" /></a>
            </div>
        </div>
    </section>

    <nav aria-label="{{ __('Nội dung điểm đến') }}" class="border-b border-forest-900/10 bg-white">
        <ul class="container-campe flex flex-wrap gap-x-6 gap-y-3 py-4 text-sm font-semibold text-forest-900 sm:gap-x-9">
            <li><a href="#stays" class="hover:underline focus-visible:ring-2">{{ __('Chỗ nghỉ & giá') }}</a></li>
            <li><a href="#menu" class="hover:underline focus-visible:ring-2">{{ __('Thực đơn') }}</a></li>
            @if ($branch->images->isNotEmpty())
                <li><a href="#hinh-anh" class="hover:underline focus-visible:ring-2">{{ __('Hình ảnh') }}</a></li>
            @endif
        </ul>
    </nav>

    @if ($stays->isNotEmpty())
        <x-branch.stays :branch="$branch" :stays="$stays" :bookable="$bookable" :mood="$mood" />
    @else
        <section id="stays" class="scroll-mt-32 bg-ivory-100 py-14">
            <div class="container-campe">
                <x-section-heading :title="__('Chỗ nghỉ & giá')" />
                <x-empty-state class="mt-6" :title="__('Chưa công bố hạng phòng')" />
            </div>
        </section>
    @endif

    @if ($bookable)
        <section id="dat-cho" class="scroll-mt-32 border-b border-forest-900/10 bg-white py-12" aria-labelledby="destination-booking-title">
            <div class="container-campe">
                <x-section-heading id="destination-booking-title" :title="__('Chọn ngày ở tại :name', ['name' => $branch->name])" />
                <div class="mt-6">
                    @if ($roomsUrl)
                        <a href="{{ $roomsUrl }}" class="btn btn-primary">{{ __('Xem chỗ trống') }}</a>
                    @else
                        <livewire:booking.stay-search :branch="$branch" />
                    @endif
                </div>
            </div>
        </section>
    @elseif ($stays->isNotEmpty())
        <div class="container-campe pt-8">
            <p class="rounded-xl border border-earth-400/40 bg-ivory-100 px-4 py-3 text-sm" role="status">{{ __('Điểm đến hiện chưa nhận đặt chỗ trực tuyến. Vui lòng liên hệ cơ sở để được hỗ trợ.') }}</p>
        </div>
    @endif

    <x-branch.menu :branch="$branch" :menu="$menu" />

    @if ($branch->images->isNotEmpty())
        <section id="hinh-anh" class="scroll-mt-32 border-t border-forest-900/10 bg-ivory-100 py-14 sm:py-16" aria-labelledby="destination-gallery-title">
            <div class="container-campe">
                <x-section-heading id="destination-gallery-title" :title="__('Hình ảnh tại :name', ['name' => $branch->name])" />
                <x-branch.gallery :images="$branch->images" :limit="$branch->images->count()" class="mt-8" />
            </div>
        </section>
    @endif
</x-layouts.app>
