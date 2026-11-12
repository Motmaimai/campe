@php
    $mood = \App\Support\Artwork::moodFor($branch->scene?->environment?->value, $branch->id);
    $today = $branch->hoursToday();
    $closed = $branch->status === \App\Enums\Branch\BranchStatus::TemporarilyClosed;
    $schema = array_filter([
        '@context' => 'https://schema.org',
        '@type' => 'Campground',
        'name' => $branch->name,
        'description' => $branch->tagline,
        'url' => route('branches.show', $branch),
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
    $checkInTime = substr((string) $branch->check_in_time, 0, 5);
    $checkOutTime = substr((string) $branch->check_out_time, 0, 5);
    $sections = array_filter([
        'overview' => __('Tổng quan'),
        'stays' => $stays->isNotEmpty() ? __('Chỗ nghỉ & giá') : null,
        'menu' => __('Thực đơn'),
        'facilities' => __('Tiện ích'),
        'location' => __('Vị trí & giờ mở cửa'),
        'policies' => __('Chính sách'),
        'reviews' => $branch->publishedReviews->isNotEmpty() ? __('Đánh giá') : null,
    ]);
@endphp
<x-layouts.app :title="$branch->name.' · '.$branch->province->name" :description="$branch->tagline ?? 'Điểm đến cắm trại và cà phê Campe tại '.$branch->province->name.'.'" :overlay-header="true" :og-image="$branch->coverUrl()">
    <x-slot:head>
        @if ($bookable)<style>@media (max-width: 1023.98px) { body { padding-bottom: calc(var(--bottom-nav-h) + 5.5rem) !important; } }</style>@endif
        <script type="application/ld+json">{!! json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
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
        <div class="container-campe grid gap-x-10 gap-y-6 pt-28 pb-12 lg:min-h-[44rem] lg:grid-cols-12 lg:grid-rows-[1fr_auto] lg:pt-40 lg:pb-14">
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

                <div class="mt-6 flex flex-wrap gap-3 lg:mt-8">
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
                <div id="dat-cho" class="scroll-mt-28 rounded-2xl border-[3px] border-ember-400 bg-white p-5 text-forest-950 shadow-(--shadow-lift) sm:p-6">
                    @if ($bookable)
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <p class="text-sm font-bold">{{ __('Đặt chỗ nghỉ tại đây') }}</p>
                                <p class="mt-1 text-sm text-forest-900/60">{{ __('Giá chỉ từ') }}</p>
                                <p><span class="text-3xl font-bold tabular-nums">{{ format_money($fromPrice) }}</span> <span class="text-sm text-forest-900/60">/ {{ __('đêm') }}</span></p>
                            </div>
                            <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-forest-50 text-forest-700"><x-icon.camp name="glamping_tent" class="h-7 w-7" /></span>
                        </div>
                        <form action="{{ route('branches.rooms', $branch) }}" method="GET" class="mt-5 grid gap-3">
                            <x-ui.date-range in-name="check_in" out-name="check_out" :min="$minDate" align="right" :label="__('Ngày nhận – trả chỗ')" :placeholder="__('Chọn ngày nhận và trả')" />
                            <x-ui.guest-picker name="guests" :value="2" :label="__('Số khách')" />
                            <button type="submit" class="btn btn-accent btn-lg mt-1 w-full"><x-heroicon-m-magnifying-glass class="h-5 w-5" /> {{ __('Xem chỗ trống & giá') }}</button>
                        </form>
                        <ul class="mt-5 grid gap-2 border-t border-forest-900/10 pt-4 text-sm text-forest-900/75">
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
            <ul class="flex min-w-0 flex-1 gap-1 overflow-x-auto py-2 text-sm font-medium [scrollbar-width:none]">
                @foreach ($sections as $anchor => $label)
                    <li><a href="#{{ $anchor }}" class="block rounded-full px-4 py-2 whitespace-nowrap hover:bg-forest-900/5">{{ $label }}</a></li>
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
    <section id="overview" class="container-campe scroll-mt-32 py-16">
        <div class="grid gap-12 lg:grid-cols-12">
            <div class="min-w-0 lg:col-span-7">
                <p class="eyebrow">{{ __('Về điểm đến') }}</p>
                <h2 class="mt-3 text-display-md">{{ __('Chào mừng đến :name', ['name' => $branch->name]) }}</h2>
                <div class="prose-campe mt-6 text-lg">
                    @foreach (preg_split('/\n\s*\n/', (string) $branch->description) as $paragraph)
                        @if (trim($paragraph) !== '')<p>{{ $paragraph }}</p>@endif
                    @endforeach
                </div>
            </div>
            <aside class="min-w-0 lg:col-span-5">
                <dl class="card grid gap-5 p-6 text-sm">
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
        @if ($branch->images->isNotEmpty())
            <div x-data="gallery({{ $branch->images->count() }})" class="mt-14">
                <h2 class="sr-only">Thư viện ảnh</h2>
                <ul class="grid grid-cols-2 gap-3 md:grid-cols-4">
                    @foreach ($branch->images->take(8) as $i => $image)
                        <li @class(['md:col-span-2 md:row-span-2' => $i === 0])>
                            <button type="button" @click="show({{ $i }})" class="block h-full w-full overflow-hidden rounded-xl">
                                <img src="{{ $image->url() }}" alt="{{ $image->alt_text }}" loading="lazy" decoding="async" class="aspect-[4/3] h-full w-full object-cover transition hover:scale-[1.02]">
                            </button>
                        </li>
                    @endforeach
                </ul>
                <div x-show="open" x-cloak x-transition.opacity @keydown.escape.window="open = false" @keydown.arrow-right.window="open && next()" @keydown.arrow-left.window="open && prev()"
                     class="fixed inset-0 z-[90] flex items-center justify-center bg-forest-950/95 p-4" role="dialog" aria-modal="true" aria-label="Trình xem ảnh">
                    @foreach ($branch->images->take(8) as $i => $image)
                        <figure x-show="index === {{ $i }}" class="max-h-full max-w-5xl">
                            <img src="{{ $image->url() }}" alt="{{ $image->alt_text }}" class="max-h-[80vh] w-auto rounded-lg">
                            @if ($image->caption)<figcaption class="mt-3 text-center text-sm text-ivory-100/80">{{ $image->caption }}</figcaption>@endif
                        </figure>
                    @endforeach
                    <button type="button" x-ref="close" @click="open = false" class="btn btn-light btn-sm absolute top-4 right-4">Đóng</button>
                    <button type="button" @click="prev()" class="btn btn-light btn-sm absolute left-4" aria-label="Ảnh trước"><x-heroicon-m-chevron-left class="h-5 w-5" /></button>
                    <button type="button" @click="next()" class="btn btn-light btn-sm absolute right-4" aria-label="Ảnh tiếp theo"><x-heroicon-m-chevron-right class="h-5 w-5" /></button>
                </div>
            </div>
        @endif
    </section>

    {{-- ================= Stays ================= --}}
    @if ($stays->isNotEmpty())
        <section id="stays" class="scroll-mt-32 bg-ivory-100 py-16">
            <div class="container-campe">
                <div class="flex flex-wrap items-end justify-between gap-4">
                    <x-section-heading :eyebrow="__('Nơi bạn nghỉ đêm')" :title="__('Chỗ nghỉ & giá')" :lead="__('Chọn ngày để xem chính xác chỗ còn trống và tổng giá cho kỳ nghỉ của bạn.')" />
                    @if ($bookable)
                        <a href="{{ route('branches.rooms', $branch) }}" class="btn btn-primary"><x-heroicon-m-calendar-days class="h-5 w-5" /> {{ __('Kiểm tra chỗ trống') }}</a>
                    @endif
                </div>
                <ul class="mt-10 grid gap-5">
                    @foreach ($stays as $stay)
                        <li id="stay-{{ $stay->slug }}" class="card grid scroll-mt-32 overflow-hidden md:grid-cols-[minmax(0,17rem)_minmax(0,1fr)] lg:grid-cols-[minmax(0,19rem)_minmax(0,1fr)_minmax(0,15rem)]">
                            <div class="relative aspect-[16/10] overflow-hidden bg-forest-100 md:aspect-auto md:min-h-56">
                                @if ($stay->cover_image_path)
                                    <img src="{{ Storage::disk('public')->url($stay->cover_image_path) }}" alt="{{ $stay->name }}" loading="lazy" class="absolute inset-0 h-full w-full object-cover">
                                @else
                                    <x-art.landscape :seed="$stay->id + 40" :mood="$mood" class="absolute inset-0" />
                                @endif
                                <span class="absolute top-3 left-3 rounded-full bg-white/90 px-2.5 py-1 text-xs font-semibold text-forest-900 backdrop-blur">{{ __($stay->kind->getLabel()) }}</span>
                            </div>
                            <div class="min-w-0 p-5 sm:p-6">
                                <h3 class="text-xl font-bold">{{ $stay->name }}</h3>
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
                            <div class="flex flex-col justify-between gap-4 border-t border-forest-900/8 bg-forest-50/40 p-5 sm:p-6 md:col-span-2 md:flex-row md:items-center lg:col-span-1 lg:flex-col lg:items-stretch lg:border-t-0 lg:border-l">
                                <div class="lg:text-right">
                                    <p class="text-xs text-forest-900/55">{{ __('Giá từ') }}</p>
                                    <p class="text-2xl font-bold tabular-nums">{{ format_money($stay->base_price) }}</p>
                                    <p class="text-xs text-forest-900/55">{{ __('mỗi đêm · giá theo ngày có thể thay đổi') }}</p>
                                </div>
                                @if ($bookable)
                                    <a href="{{ route('branches.rooms', ['branch' => $branch, 'stay' => $stay->kind->value]) }}" class="btn btn-accent w-full md:w-auto lg:w-full">{{ __('Chọn ngày & đặt') }} <x-heroicon-m-arrow-right class="h-4 w-4" /></a>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    {{-- ================= Menu (printed-menu style) ================= --}}
    <section id="menu" class="container-campe scroll-mt-32 py-16">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <x-section-heading :eyebrow="__('Quầy cà phê')" :title="__('Thực đơn')" :lead="__('Gọi món trên điện thoại, nhận tại quầy:delivery.', ['delivery' => $branch->offers_site_delivery ? __(' hoặc được mang tới tận lều') : ''])" />
            @if ($branch->isOrderable() && $menu->isNotEmpty())
                <a href="{{ route('branches.menu', $branch) }}" class="btn btn-accent"><x-icon.camp name="coffee" class="h-5 w-5" /> {{ __('Gọi món ngay') }}</a>
            @endif
        </div>
        @if ($menu->isEmpty())
            <x-empty-state class="mt-10" :title="__('Thực đơn sắp ra mắt')" icon="heroicon-o-beaker">{{ __('Thực đơn trực tuyến của điểm đến này chưa được công bố.') }}</x-empty-state>
        @else
            <div class="relative mt-10 rounded-(--radius-card) border border-forest-900/10 bg-ivory-100 p-2 shadow-(--shadow-soft)">
                <div class="rounded-[calc(var(--radius-card)-0.4rem)] border border-dashed border-forest-900/20 bg-ivory-50 px-5 py-8 sm:px-10 sm:py-10">
                    <div class="text-center">
                        <p class="text-xs font-semibold tracking-[0.06em] text-ember-600 uppercase">{{ $branch->name }}</p>
                        <p class="mt-1 text-3xl font-bold text-forest-950">{{ __('Thực đơn') }}</p>
                        <p class="mx-auto mt-2 flex max-w-xs items-center gap-3 text-forest-900/30" aria-hidden="true"><span class="h-px flex-1 bg-current"></span><x-icon.camp name="coffee" class="h-5 w-5 text-ember-500" /><span class="h-px flex-1 bg-current"></span></p>
                    </div>
                    <div class="mt-8 gap-x-12 md:columns-2">
                        @foreach ($menu as $group)
                            <x-menu.category :group="$group" :limit="6" :more-url="route('branches.menu', $branch)" class="mb-9" />
                        @endforeach
                    </div>
                    <p class="mt-2 border-t border-forest-900/10 pt-4 text-center text-xs text-forest-900/55">{{ __('Giá tính theo nghìn đồng (k = 1.000 ₫). Món “Đặc biệt” chỉ có tại điểm đến này.') }}</p>
                </div>
            </div>
        @endif
    </section>

    {{-- Facilities --}}
    <section id="facilities" class="scroll-mt-32 border-y border-forest-900/10 bg-white py-16">
        <div class="container-campe grid gap-10 lg:grid-cols-12">
            <x-section-heading class="lg:col-span-4" eyebrow="Tại chỗ" title="Tiện ích" />
            @if ($branch->amenities->isEmpty())
                <p class="text-forest-900/70 lg:col-span-8">Tiện ích của điểm đến này chưa được cập nhật. Vui lòng liên hệ chi nhánh để biết thêm chi tiết.</p>
            @else
                <ul class="grid gap-4 sm:grid-cols-2 lg:col-span-8 lg:grid-cols-3">
                    @foreach ($branch->amenities as $amenity)
                        <li class="flex items-center gap-3 text-sm">
                            <span class="flex h-9 w-9 items-center justify-center rounded-full bg-forest-50 text-forest-700">
                                @if ($amenity->icon && \Illuminate\Support\Str::startsWith($amenity->icon, 'heroicon-'))
                                    <x-dynamic-component :component="$amenity->icon" class="h-4.5 w-4.5" />
                                @else
                                    <x-heroicon-o-check class="h-4.5 w-4.5" />
                                @endif
                            </span>
                            {{ $amenity->name }}
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>

    {{-- Location & hours --}}
    <section id="location" class="container-campe scroll-mt-32 py-16">
        <div class="grid gap-10 lg:grid-cols-12">
            <div class="lg:col-span-5">
                <x-section-heading eyebrow="Đường đến" title="Vị trí & giờ mở cửa" />
                <p class="mt-6 text-forest-900/80">{{ $branch->address }}, {{ $branch->province->name }}</p>
                @if ($directions = $branch->directionsUrl())
                    <a href="{{ $directions }}" target="_blank" rel="noopener" class="btn btn-secondary mt-4">Chỉ đường <x-heroicon-m-arrow-top-right-on-square class="h-4 w-4" /></a>
                @endif
                <table class="mt-8 w-full text-sm">
                    <caption class="sr-only">Giờ mở cửa trong tuần</caption>
                    <tbody class="divide-y divide-forest-900/10">
                        @foreach ($branch->openingHours->sortBy(fn ($h) => ($h->day_of_week + 6) % 7) as $hours)
                            <tr @class(['font-semibold' => $today && $today->is($hours)])>
                                <th scope="row" class="py-2 text-left font-medium">{{ $hours->dayName() }}</th>
                                <td class="py-2 text-right tabular-nums">{{ $hours->summary() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="lg:col-span-7">
                @if ($branch->latitude !== null)
                    <div x-data="campeMap({ markers: @js([['lat' => (float) $branch->latitude, 'lng' => (float) $branch->longitude, 'title' => $branch->name, 'subtitle' => $branch->address]]), zoom: 11 })"
                         class="h-full min-h-[22rem] overflow-hidden rounded-(--radius-card) border border-forest-900/10 bg-forest-50">
                        <div x-ref="map" class="h-full min-h-[22rem] w-full" role="region" aria-label="Bản đồ hiển thị {{ $branch->name }}"></div>
                    </div>
                @endif
            </div>
        </div>
    </section>

    {{-- Policies --}}
    <section id="policies" class="scroll-mt-32 bg-ivory-100 py-16">
        <div class="container-campe grid gap-10 md:grid-cols-2">
            <div>
                <h2 class="font-display text-2xl">Nội quy</h2>
                <p class="mt-4 text-sm leading-relaxed whitespace-pre-line text-forest-900/80">{{ $branch->reservation_policy ?: 'Áp dụng nội quy chung của Campe. Vui lòng hỏi nhân viên khi nhận phòng.' }}</p>
            </div>
            <div>
                <h2 class="font-display text-2xl">Hủy đặt chỗ</h2>
                <p class="mt-4 text-sm leading-relaxed whitespace-pre-line text-forest-900/80">{{ $branch->cancellation_policy ?: "Miễn phí hủy đến {$branch->free_cancellation_hours} giờ trước giờ nhận phòng." }}</p>
                <p class="mt-3 text-xs text-forest-900/60">Thời hạn hủy miễn phí: {{ $branch->free_cancellation_hours }} giờ trước giờ nhận phòng.</p>
            </div>
        </div>
    </section>

    {{-- Reviews --}}
    @if ($branch->publishedReviews->isNotEmpty())
        <section id="reviews" class="container-campe scroll-mt-32 py-16">
            <x-section-heading eyebrow="Lưu trú đã xác thực" title="Khách nói gì về chúng tôi" />
            <ul class="mt-10 grid gap-5 md:grid-cols-3">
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
        <section class="container-campe py-16" aria-labelledby="nearby-title">
            <x-section-heading id="nearby-title" eyebrow="Cũng tại {{ $branch->province->name }}" title="Điểm đến lân cận" />
            <div class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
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
