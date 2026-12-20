@php
    $mood = \App\Support\Artwork::moodFor($branch->scene?->environment?->value, $branch->id);
    $today = $branch->hoursToday();
    $closed = $branch->status === \App\Enums\Branch\BranchStatus::TemporarilyClosed;
    $schema = array_filter([
        '@context' => 'https://schema.org',
        '@type' => 'Campground',
        'name' => $branch->name,
        'description' => $branch->tagline,
        '@id' => \App\Support\PublicSeo::canonical(route('branches.show', $branch)),
        'url' => \App\Support\PublicSeo::canonical(route('branches.show', $branch)),
        'telephone' => $branch->phone,
        'email' => $branch->email,
        'image' => $branch->coverUrl(),
        'address' => ['@type' => 'PostalAddress', 'streetAddress' => $branch->address, 'addressRegion' => $branch->province->name, 'addressCountry' => 'VN'],
        'geo' => $branch->latitude !== null ? ['@type' => 'GeoCoordinates', 'latitude' => (float) $branch->latitude, 'longitude' => (float) $branch->longitude] : null,
        'openingHoursSpecification' => $branch->openingHours->reject->is_closed->map(fn ($h) => [
            '@type' => 'OpeningHoursSpecification',
            'dayOfWeek' => $h->dayName(),
            'opens' => substr((string) $h->opens_at, 0, 5),
            'closes' => substr((string) $h->closes_at, 0, 5),
        ])->values()->all(),
    ]);
    $stays = $branch->accommodationTypes;
    $bookable = $branch->isBookable() && $stays->isNotEmpty();
    $fromPrice = $stays->min('base_price');
    $reviewCount = (int) ($branch->published_reviews_count ?? 0);
    $avgRating = $reviewCount > 0 ? round((float) $branch->published_reviews_avg_rating, 1) : null;
    $minDate = $branch->today()->toDateString();
    $checkInTime = $bookingRules['check_in_time'];
    $checkOutTime = $bookingRules['check_out_time'];
    $hasMap = $branch->latitude !== null;
    $sections = array_filter([
        'overview' => __('Tổng quan'),
        'stays' => $stays->isNotEmpty() ? __('Chỗ nghỉ & giá') : null,
        'menu' => __('Thực đơn'),
        'facilities' => $branch->amenities->isNotEmpty() ? __('Tiện ích') : null,
        'location' => __('Vị trí & giờ mở cửa'),
        'policies' => __('Chính sách'),
        'reviews' => $branch->publishedReviews->isNotEmpty() ? __('Đánh giá') : null,
    ]);
@endphp
<x-layouts.app :title="$branch->seo_title ?: $branch->name.' · '.$branch->province->name"
    :description="\App\Support\PublicSeo::description($branch->seo_description ?: ($branch->tagline ?: $branch->description), 'Điểm đến cắm trại và cà phê tại '.$branch->province->name.'.')"
    :overlay-header="true" :og-image="$branch->seoImageUrl()" :noindex="(bool) $branch->seo_noindex">
    <x-slot:head>
        @if ($bookable)<style>@media (max-width: 1023.98px) { body { padding-bottom: calc(var(--bottom-nav-h) + 5.5rem) !important; } }</style>@endif
        <x-seo.schema :data="$schema" />
        <x-seo.schema :data="\App\Support\PublicSeo::breadcrumbs([
            __('Trang chủ') => route('home'), __('Điểm đến') => route('destinations.index'), $branch->name => route('branches.show', $branch),
        ])" />
    </x-slot:head>

    {{-- ================= Hero + booking panel ================= --}}
    <section class="relative isolate overflow-hidden bg-forest-950 text-ivory-50">
        <div class="absolute inset-0 -z-10">
            @if ($cover = $branch->coverUrl())
                <img src="{{ $cover }}" alt="" class="h-full w-full object-cover" fetchpriority="high">
            @else
                <x-art.landscape :seed="$branch->id" :mood="$mood" />
            @endif
            <div class="absolute inset-0 bg-gradient-to-t from-forest-950 via-forest-950/55 to-forest-950/15 lg:bg-gradient-to-r lg:from-forest-950/90 lg:via-forest-950/50 lg:to-forest-950/20"></div>
        </div>

        {{-- Mobile order: title → booking panel → facts. Desktop: title + facts left, panel right. --}}
        <div class="container-campe grid gap-x-10 gap-y-5 pt-24 pb-8 sm:pt-28 sm:pb-10 lg:min-h-[38rem] lg:grid-cols-12 lg:grid-rows-[1fr_auto] lg:gap-y-6 lg:pt-32 lg:pb-12">
            <div class="min-w-0 lg:col-span-7 lg:row-start-1 lg:self-end">
                <nav aria-label="{{ __('Đường dẫn') }}" class="hidden text-sm text-ivory-100/70 sm:block">
                    <ol class="flex flex-wrap gap-2">
                        <li><a href="{{ route('destinations.index') }}" class="hover:text-ivory-50">{{ __('Điểm đến') }}</a></li>
                        <li aria-hidden="true">/</li>
                        <li><a href="{{ route('destinations.province', $branch->province) }}" class="hover:text-ivory-50">{{ $branch->province->name }}</a></li>
                    </ol>
                </nav>
                <p class="inline-flex items-center gap-2 rounded-full sm:mt-5 bg-ivory-50/12 px-3 py-1 text-xs font-semibold text-ivory-50 ring-1 ring-ivory-50/20 backdrop-blur">
                    <x-icon.camp name="campfire" class="h-4 w-4 text-ember-300" /> {{ __($branch->type->getLabel()) }}
                </p>
                <h1 class="mt-3 max-w-3xl text-display-lg text-white">{{ $branch->name }}</h1>
                @if ($branch->tagline)
                    <p class="mt-3 max-w-2xl text-ivory-100/85 sm:mt-4 sm:text-lg">{{ $branch->tagline }}</p>
                @endif
            </div>

            <div class="min-w-0 max-lg:order-last lg:col-span-7 lg:row-start-2">
                <ul class="flex flex-wrap gap-x-5 gap-y-2 text-sm text-ivory-100/85">
                    <li class="flex items-center gap-1.5"><x-heroicon-m-map-pin class="h-4 w-4 text-ember-300" /> {{ $branch->province->name }}</li>
                    @if ($avgRating)
                        <li class="flex items-center gap-1.5"><x-heroicon-s-star class="h-4 w-4 text-ember-300" /> <strong class="text-white">{{ number_format($avgRating, 1, ',', '.') }}</strong> <a href="#reviews" class="underline-offset-2 hover:underline">({{ __(':n đánh giá', ['n' => $reviewCount]) }})</a></li>
                    @endif
                    @if ($today)
                        <li class="flex items-center gap-1.5"><x-heroicon-m-clock class="h-4 w-4 text-ember-300" /> {{ __('Hôm nay: :hours', ['hours' => $today->summary()]) }}</li>
                    @endif
                    @if ($stays->isNotEmpty())
                        <li class="flex items-center gap-1.5"><x-heroicon-m-key class="h-4 w-4 text-ember-300" /> {{ __('Nhận :in · Trả :out', ['in' => $checkInTime, 'out' => $checkOutTime]) }}</li>
                    @endif
                </ul>

                @if ($closed)
                    <p class="mt-6 inline-flex items-center gap-2 rounded-full bg-ivory-50 px-4 py-2 text-sm font-semibold text-earth-700"><x-heroicon-m-exclamation-triangle class="h-4 w-4" /> {{ __('Tạm thời đóng cửa — tạm ngưng nhận đặt chỗ và đặt món.') }}</p>
                @endif

                <div class="mt-5 grid grid-cols-2 gap-3 sm:flex sm:flex-wrap lg:mt-6">
                    @if ($hasScene)
                        <a href="{{ route('branches.experience', $branch) }}" class="btn btn-secondary !border-ivory-50/30 !bg-ivory-50/10 !text-ivory-50 hover:!bg-ivory-50/20"><x-heroicon-m-cube class="h-5 w-5" /> {{ __('Khám phá 3D') }}</a>
                    @endif
                    @if ($branch->isOrderable())
                        <a href="{{ route('branches.menu', $branch) }}" class="btn btn-secondary !border-ivory-50/30 !bg-ivory-50/10 !text-ivory-50 hover:!bg-ivory-50/20"><x-icon.camp name="coffee" class="h-5 w-5" /> {{ __('Gọi đồ uống') }}</a>
                    @endif
                </div>
            </div>

            {{-- Booking panel --}}
            <div class="min-w-0 lg:col-span-5 lg:col-start-8 lg:row-span-2 lg:row-start-1 lg:self-end">
                <div id="dat-cho" class="scroll-mt-28 rounded-2xl border-2 border-ember-400 bg-white p-5 text-forest-950 shadow-(--shadow-lift) sm:p-6">
                    @if ($bookable)
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <p class="text-sm font-bold">{{ __('Đặt chỗ nghỉ tại đây') }}</p>
                                <p class="mt-1 text-sm text-forest-900/60">{{ __('Giá chỉ từ') }}</p>
                                <p><span class="text-3xl font-bold tabular-nums">{{ format_money($fromPrice) }}</span> <span class="text-sm text-forest-900/60">/ {{ __('đêm') }}</span></p>
                            </div>
                            <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-forest-50 text-forest-700"><x-icon.camp name="glamping_tent" class="h-7 w-7" /></span>
                        </div>
                        <form action="{{ route('branches.rooms', $branch) }}" method="GET" class="mt-4 grid gap-3">
                            <x-ui.date-range in-name="check_in" out-name="check_out" :min="$minDate" align="right" :label="__('Ngày nhận – trả chỗ')" :placeholder="__('Chọn ngày nhận và trả')" />
                            <x-ui.guest-picker name="guests" :value="2" :label="__('Số khách')" />
                            <button type="submit" class="btn btn-accent btn-lg mt-1 w-full"><x-heroicon-m-magnifying-glass class="h-5 w-5" /> {{ __('Xem chỗ trống & giá') }}</button>
                        </form>
                        <ul class="mt-4 grid gap-2 border-t border-forest-900/10 pt-4 text-sm text-forest-900/75">
                            <li class="flex gap-2"><x-heroicon-m-check-circle class="h-5 w-5 shrink-0 text-forest-600" /> {{ __('Miễn phí hủy trước giờ nhận chỗ :hours tiếng', ['hours' => $branch->free_cancellation_hours]) }}</li>
                            <li class="flex gap-2"><x-heroicon-m-home-modern class="h-5 w-5 shrink-0 text-forest-600" /> {{ __(':count loại chỗ nghỉ: :names', ['count' => $stays->count(), 'names' => $stays->pluck('name')->join(', ')]) }}</li>
                            @if ($branch->phone)
                                <li class="flex gap-2"><x-heroicon-m-phone class="h-5 w-5 shrink-0 text-forest-600" /> {{ __('Hỗ trợ đặt chỗ:') }} <a href="tel:{{ preg_replace('/[^0-9+]/', '', $branch->phone) }}" class="font-semibold text-forest-700 hover:underline">{{ $branch->phone }}</a></li>
                            @endif
                        </ul>
                    @else
                        <p class="text-sm font-bold">{{ $stays->isEmpty() ? __('Vườn cà phê ban ngày') : __('Tạm ngưng đặt chỗ trực tuyến') }}</p>
                        <p class="mt-2 text-sm text-forest-900/70">
                            {{ $stays->isEmpty() ? __('Điểm đến này không có chỗ nghỉ qua đêm — ghé qua thưởng thức cà phê và đồ ăn nhẹ nhé.') : __('Vui lòng liên hệ điểm đến để được hỗ trợ đặt chỗ.') }}
                        </p>
                        <div class="mt-5 grid gap-2">
                            @if ($branch->isOrderable())
                                <a href="{{ route('branches.menu', $branch) }}" class="btn btn-accent btn-lg w-full">{{ __('Xem thực đơn & gọi món') }}</a>
                            @endif
                            @if ($branch->phone)
                                <a href="tel:{{ preg_replace('/[^0-9+]/', '', $branch->phone) }}" class="btn btn-secondary w-full"><x-heroicon-m-phone class="h-4 w-4" /> {{ $branch->phone }}</a>
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </section>

    {{-- ================= Section navigation with a persistent booking action ================= --}}
    <nav aria-label="{{ __('Trên trang này') }}" class="sticky top-(--site-header-h) z-30 border-b border-forest-900/10 bg-ivory-50/95 backdrop-blur">
        <div class="container-campe flex items-center gap-4">
            <ul class="-mx-3 flex min-w-0 flex-1 gap-0.5 overflow-x-auto py-1.5 text-sm font-medium [scrollbar-width:none] sm:mx-0 sm:gap-1 sm:py-2">
                @foreach ($sections as $anchor => $label)
                    <li><a href="#{{ $anchor }}" class="block rounded-full px-3 py-2 whitespace-nowrap hover:bg-forest-900/5 sm:px-4">{{ $label }}</a></li>
                @endforeach
            </ul>
            @if ($bookable)
                <div class="hidden shrink-0 items-center gap-3 lg:flex">
                    <p class="text-right text-xs leading-tight text-forest-900/60">{{ __('Từ') }}<br><span class="text-sm font-bold text-forest-950 tabular-nums">{{ format_money($fromPrice) }}</span></p>
                    <a href="{{ route('branches.rooms', $branch) }}" class="btn btn-accent btn-sm">{{ __('Đặt chỗ ngay') }}</a>
                </div>
            @endif
        </div>
    </nav>

    {{-- ================= Overview ================= --}}
    <section id="overview" class="container-campe scroll-mt-32 py-12 lg:py-16">
        <div class="grid gap-8 lg:grid-cols-12 lg:gap-12">
            <div class="min-w-0 lg:col-span-7">
                <p class="eyebrow">{{ __('Về điểm đến') }}</p>
                <h2 class="mt-3 text-display-md">{{ __('Chào mừng đến :name', ['name' => $branch->name]) }}</h2>
                <div class="prose-campe mt-4 sm:mt-5 sm:text-lg">
                    @foreach (preg_split('/\n\s*\n/', (string) $branch->description) as $paragraph)
                        @if (trim($paragraph) !== '')<p>{{ $paragraph }}</p>@endif
                    @endforeach
                </div>
            </div>
            <aside class="min-w-0 lg:col-span-5 lg:pt-2">
                <dl class="card grid gap-4 p-5 text-sm sm:grid-cols-2 sm:p-6 lg:grid-cols-1">
                    <div class="flex gap-3"><x-heroicon-o-map-pin class="h-5 w-5 shrink-0 text-ember-500" /><div><dt class="font-semibold">{{ __('Địa chỉ') }}</dt><dd class="text-forest-900/75">{{ $branch->address }}@if ($branch->ward), {{ $branch->ward }}@endif, {{ $branch->province->name }}</dd></div></div>
                    <div class="flex gap-3"><x-heroicon-o-clock class="h-5 w-5 shrink-0 text-ember-500" /><div><dt class="font-semibold">{{ __('Mở cửa hôm nay') }}</dt><dd class="text-forest-900/75">{{ $today?->summary() ?? __('Xem giờ mở cửa trong tuần') }}</dd></div></div>
                    @if ($stays->isNotEmpty())
                        <div class="flex gap-3"><x-heroicon-o-key class="h-5 w-5 shrink-0 text-ember-500" /><div><dt class="font-semibold">{{ __('Nhận chỗ / trả chỗ') }}</dt><dd class="text-forest-900/75">{{ __('Từ :in · trước :out', ['in' => $checkInTime, 'out' => $checkOutTime]) }}</dd></div></div>
                    @endif
                    @if ($branch->phone || $branch->email)
                        <div class="flex gap-3"><x-heroicon-o-phone class="h-5 w-5 shrink-0 text-ember-500" /><div><dt class="font-semibold">{{ __('Liên hệ') }}</dt><dd class="text-forest-900/75">
                            @if ($branch->phone)<a href="tel:{{ preg_replace('/\s+/', '', $branch->phone) }}" class="hover:underline">{{ $branch->phone }}</a>@endif
                            @if ($branch->phone && $branch->email) · @endif
                            @if ($branch->email)<a href="mailto:{{ $branch->email }}" class="hover:underline">{{ $branch->email }}</a>@endif
                        </dd></div></div>
                    @endif
                </dl>
            </aside>
        </div>
        <x-branch.gallery :images="$branch->images" class="mt-10 lg:mt-12" />
    </section>

    <x-branch.stays :branch="$branch" :stays="$stays" :bookable="$bookable" :mood="$mood" />
    <x-branch.menu :branch="$branch" :menu="$menu" />

    {{-- Facilities: hidden (with its nav link) until the branch lists some. --}}
    @if ($branch->amenities->isNotEmpty())
    <section id="facilities" class="scroll-mt-32 border-y border-forest-900/10 bg-white py-12 lg:py-16">
        <div class="container-campe grid gap-6 lg:grid-cols-12 lg:gap-10">
            <x-section-heading class="lg:col-span-4" :eyebrow="__('Tại chỗ')" :title="__('Tiện ích')" />
                <ul class="grid grid-cols-2 gap-x-4 gap-y-3 sm:grid-cols-3 lg:col-span-8 lg:self-end">
                    @foreach ($branch->amenities as $amenity)
                        <li class="flex min-w-0 items-center gap-3 text-sm">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-forest-50 text-forest-700">
                                @if ($amenity->icon && \Illuminate\Support\Str::startsWith($amenity->icon, 'heroicon-'))
                                    <x-dynamic-component :component="$amenity->icon" class="h-4.5 w-4.5" />
                                @else
                                    <x-heroicon-o-check class="h-4.5 w-4.5" />
                                @endif
                            </span>
                            <span class="min-w-0">{{ $amenity->name }}</span>
                        </li>
                    @endforeach
                </ul>
        </div>
    </section>
    @endif

    {{-- Location & hours: with a map, hours sit under the address; without one, the hours card takes the map's column. --}}
    <section id="location" class="container-campe scroll-mt-32 py-12 lg:py-16">
        <div @class(['grid gap-8 lg:grid-cols-12 lg:gap-12', 'lg:items-center' => ! $hasMap])>
            <div class="min-w-0 lg:col-span-5">
                <x-section-heading :eyebrow="__('Đường đến')" :title="__('Vị trí & giờ mở cửa')" />
                <p class="mt-4 flex gap-2 text-forest-900/80"><x-heroicon-o-map-pin class="mt-0.5 h-5 w-5 shrink-0 text-ember-500" /> <span>{{ $branch->address }}@if ($branch->ward), {{ $branch->ward }}@endif, {{ $branch->province->name }}</span></p>
                <div class="mt-4 flex flex-wrap gap-3">
                    @if ($directions = $branch->directionsUrl())
                        <a href="{{ $directions }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">{{ __('Chỉ đường') }} <x-heroicon-m-arrow-top-right-on-square class="h-4 w-4" /></a>
                    @endif
                    @if ($branch->phone)
                        <a href="tel:{{ preg_replace('/[^0-9+]/', '', $branch->phone) }}" class="btn btn-secondary btn-sm"><x-heroicon-m-phone class="h-4 w-4" /> {{ $branch->phone }}</a>
                    @endif
                </div>
                @if ($hasMap)
                    <x-branch.opening-hours :branch="$branch" :today="$today" class="mt-6" />
                @endif
            </div>
            <div class="min-w-0 lg:col-span-7">
                @if ($hasMap)
                    <x-branch.map :branch="$branch" />
                @else
                    <x-branch.opening-hours :branch="$branch" :today="$today" />
                @endif
            </div>
        </div>
    </section>

    {{-- Policies --}}
    <section id="policies" class="scroll-mt-32 bg-ivory-100 py-12 lg:py-16">
        <div class="container-campe">
            <x-section-heading :eyebrow="__('Trước khi đến')" :title="__('Chính sách')" />
            <div class="mt-6 grid gap-4 md:grid-cols-2 md:gap-5">
                <div class="card p-5 sm:p-6">
                    <h3 class="flex items-center gap-2 font-semibold"><x-heroicon-o-clipboard-document-list class="h-5 w-5 text-ember-500" /> {{ __('Nội quy') }}</h3>
                    <p class="mt-2 text-sm leading-relaxed whitespace-pre-line text-forest-900/80">{{ $branch->reservation_policy ?: __('Áp dụng nội quy chung của Campe. Vui lòng hỏi nhân viên khi nhận phòng.') }}</p>
                </div>
                <div class="card p-5 sm:p-6">
                    <h3 class="flex items-center gap-2 font-semibold"><x-heroicon-o-arrow-uturn-left class="h-5 w-5 text-ember-500" /> {{ __('Hủy đặt chỗ') }}</h3>
                    <p class="mt-2 text-sm leading-relaxed whitespace-pre-line text-forest-900/80">{{ $branch->cancellation_policy ?: __('Miễn phí hủy đến :hours giờ trước giờ nhận phòng.', ['hours' => $branch->free_cancellation_hours]) }}</p>
                    <p class="mt-3 inline-flex items-center gap-1.5 rounded-full bg-forest-50 px-3 py-1 text-xs font-medium text-forest-800"><x-heroicon-m-check-circle class="h-4 w-4" /> {{ __('Hủy miễn phí trước :hours giờ', ['hours' => $branch->free_cancellation_hours]) }}</p>
                </div>
            </div>
        </div>
    </section>

    {{-- Reviews --}}
    @if ($branch->publishedReviews->isNotEmpty())
        <section id="reviews" class="container-campe scroll-mt-32 py-12 lg:py-16">
            <x-section-heading eyebrow="Lưu trú đã xác thực" title="Khách nói gì về chúng tôi" />
            <ul class="mt-8 grid gap-4 md:grid-cols-3 md:gap-5">
                @foreach ($branch->publishedReviews as $review)
                    <li class="card p-6">
                        <p class="text-ember-500" aria-label="{{ $review->rating }} trên 5 sao">{{ str_repeat('★', $review->rating) }}<span class="text-forest-900/20">{{ str_repeat('★', 5 - $review->rating) }}</span></p>
                        @if ($review->title)<h3 class="mt-3 font-display text-lg">{{ $review->title }}</h3>@endif
                        <p class="mt-2 text-sm text-forest-900/75">{{ $review->body }}</p>
                        <p class="mt-4 text-xs text-forest-900/55">{{ $review->user->name }} · {{ $review->published_at?->format('M Y') }}</p>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- Nearby --}}
    @if ($nearby->isNotEmpty())
        <section class="container-campe py-12 lg:py-16" aria-labelledby="nearby-title">
            <x-section-heading id="nearby-title" eyebrow="Cũng tại {{ $branch->province->name }}" title="Điểm đến lân cận" />
            <div class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($nearby as $other)
                    <x-branch-card :branch="$other" />
                @endforeach
            </div>
        </section>
    @endif
    {{-- Mobile: booking bar pinned to the bottom once the booking panel scrolls out of view --}}
    @if ($bookable)
        <div x-data="{ show: false }"
             x-init="const t = document.getElementById('dat-cho'); if (t) new IntersectionObserver(([e]) => show = !e.isIntersecting).observe(t)"
             x-show="show" x-cloak x-transition.opacity
             class="fixed inset-x-0 bottom-(--bottom-nav-h) z-40 border-t border-forest-900/10 bg-white/95 px-4 pt-3 shadow-[0_-8px_24px_rgb(13_25_18/0.08)] backdrop-blur lg:hidden"
             style="padding-bottom: 0.75rem">
            <div class="mx-auto flex max-w-xl items-center justify-between gap-4">
                <p class="text-xs leading-tight text-forest-900/60">{{ __('Giá từ') }}<br><span class="text-lg font-bold text-forest-950 tabular-nums">{{ format_money($fromPrice) }}</span> <span>/ {{ __('đêm') }}</span></p>
                <a href="{{ route('branches.rooms', $branch) }}" class="btn btn-accent">{{ __('Chọn ngày & đặt') }}</a>
            </div>
        </div>
    @endif
</x-layouts.app>
