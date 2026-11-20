{{--
    Homepage when Campe shows one branch (HomepageService: Single layout).
    All data is loaded by HomepageService::singleBranchData(); availability and
    prices come only from the embedded StaySearch (the shared booking engine).
--}}
@php
    use App\Enums\Branch\BranchStatus;
    use Illuminate\Support\Facades\Storage;

    $brand = config('campe.brand.name');
    $closed = $branch->status === BranchStatus::TemporarilyClosed;
    $bookable = $branch->isBookable() && $stays->isNotEmpty();
    $checkIn = substr((string) $branch->check_in_time, 0, 5);
    $checkOut = substr((string) $branch->check_out_time, 0, 5);
    $hoursToday = $branch->hoursToday();
    $fromPrice = $stays->min('base_price');
    $reviewCount = (int) ($branch->published_reviews_count ?? 0);
    $avgRating = $reviewCount > 0 ? round((float) $branch->published_reviews_avg_rating, 1) : null;
    $exploreUrl = $config->ctaUrl ?? ($branch->hasPublishedScene() ? route('branches.experience', $branch) : '#gioi-thieu');
    $exploreLabel = $config->ctaLabel ?? __('Khám phá không gian');
    $seoTitle = $config->seoTitle ?? $branch->name;
    $seoDescription = $config->seoDescription ?? \Illuminate\Support\Str::limit(trim($branch->tagline.'. '.strip_tags((string) $branch->description)), 165);
    $schema = array_filter([
        '@context' => 'https://schema.org',
        '@type' => 'Campground',
        // Same @id as the branch page: one entity, described canonically at the branch URL.
        '@id' => route('branches.show', $branch),
        'url' => route('branches.show', $branch),
        'name' => $branch->name,
        'description' => $branch->tagline,
        'telephone' => $branch->phone,
        'image' => $heroImage,
        'address' => ['@type' => 'PostalAddress', 'streetAddress' => $branch->address, 'addressRegion' => $branch->province->name, 'addressCountry' => 'VN'],
        'geo' => $branch->latitude !== null ? ['@type' => 'GeoCoordinates', 'latitude' => (float) $branch->latitude, 'longitude' => (float) $branch->longitude] : null,
        'checkinTime' => $checkIn,
        'checkoutTime' => $checkOut,
        'aggregateRating' => $avgRating ? ['@type' => 'AggregateRating', 'ratingValue' => $avgRating, 'reviewCount' => $reviewCount] : null,
    ]);
@endphp
<x-layouts.app header-variant="forest" :title="$seoTitle" :description="$seoDescription" :canonical="url('/')" :og-image="$config->seoImageUrl() ?? $heroImage">
    <x-slot:head>
        <script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => $brand, 'url' => url('/')], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
        <script type="application/ld+json">{!! json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
        @if ($heroImage)<link rel="preload" as="image" href="{{ $heroImage }}">@endif
    </x-slot:head>

    {{-- ================= 1. Hero ================= --}}
    <section class="relative isolate flex min-h-[34rem] items-end overflow-hidden bg-forest-950 pt-(--site-header-h) text-ivory-50 sm:min-h-[40rem] lg:min-h-[44rem]" aria-labelledby="hero-title">
        <div class="absolute inset-0 -z-10">
            @if ($heroImage)
                <img src="{{ $heroImage }}" alt="" fetchpriority="high" decoding="async" class="h-full w-full object-cover">
            @else
                <x-art.landscape :seed="$branch->id" :mood="\App\Support\Artwork::moodFor($branch->scene?->environment?->value, $branch->id)" class="h-full w-full" />
            @endif
            <div class="absolute inset-0 bg-gradient-to-t from-forest-950/90 via-forest-950/35 to-forest-950/10"></div>
        </div>
        <div class="container-campe w-full pt-16 pb-12 sm:pb-16">
            <p class="text-sm font-semibold tracking-[0.12em] text-ember-300 uppercase">{{ $brand }} · {{ $branch->province->name }}</p>
            <h1 id="hero-title" class="mt-3 max-w-3xl text-display-xl text-white">{{ $config->heroTitle ?? $branch->name }}</h1>
            @if ($subtitle = $config->heroSubtitle ?? $branch->tagline)
                <p class="mt-4 max-w-2xl text-lg text-ivory-100/90">{{ $subtitle }}</p>
            @endif
            <p class="mt-4 flex items-start gap-2 text-sm text-ivory-100/80"><x-heroicon-m-map-pin class="mt-0.5 h-4 w-4 shrink-0 text-ember-300" /> {{ $branch->address }}, {{ $branch->province->name }}</p>
            @if ($closed)
                <p class="mt-4 inline-flex items-center gap-2 rounded-md bg-earth-600/90 px-3 py-1.5 text-sm font-medium">{{ __('Điểm đến đang tạm đóng cửa — chưa nhận đặt chỗ mới.') }}</p>
            @endif
            <div class="mt-8 flex flex-wrap gap-3">
                @if ($bookable)
                    <a href="#dat-cho" class="btn btn-accent">{{ __('Đặt chỗ ngay') }}</a>
                @endif
                <a href="{{ $exploreUrl }}" class="btn btn-light">{{ $exploreLabel }} <x-heroicon-m-arrow-right class="h-4 w-4" /></a>
            </div>
        </div>
    </section>

    {{-- ================= 2. Booking: the shared booking engine, branch fixed ================= --}}
    <section id="dat-cho" class="scroll-mt-24 border-b border-forest-900/8 bg-ivory-50 py-12 sm:py-14" aria-labelledby="booking-title">
        <div class="container-campe">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <p class="eyebrow">{{ __('Đặt chỗ trực tuyến') }}</p>
                    <h2 id="booking-title" class="mt-2 text-2xl sm:text-3xl">{{ __('Chọn ngày ở tại :name', ['name' => $branch->name]) }}</h2>
                </div>
                <p class="text-sm text-forest-900/65">{{ __('Nhận chỗ từ :in · trả chỗ trước :out', ['in' => $checkIn, 'out' => $checkOut]) }}</p>
            </div>
            <div class="mt-6">
                @if ($bookable)
                    <livewire:booking.stay-search :branch="$branch" />
                @else
                    <x-empty-state :title="$closed ? __('Tạm ngưng nhận đặt chỗ') : __('Chưa mở đặt chỗ trực tuyến')" icon="heroicon-o-calendar-days">
                        {{ __('Vui lòng liên hệ điểm đến để được hỗ trợ.') }} @if ($branch->phone)<a href="tel:{{ preg_replace('/\s+/', '', $branch->phone) }}" class="font-semibold underline">{{ $branch->phone }}</a>@endif
                    </x-empty-state>
                @endif
            </div>
        </div>
    </section>

    {{-- ================= 3. About ================= --}}
    @if ($config->shows('about'))
        <section id="gioi-thieu" class="container-campe scroll-mt-24 py-16 sm:py-20" aria-labelledby="about-title">
            <div class="grid gap-12 lg:grid-cols-12">
                <div class="min-w-0 lg:col-span-7">
                    <p class="eyebrow">{{ __('Về :brand', ['brand' => $brand]) }}</p>
                    <h2 id="about-title" class="mt-3 text-display-md">{{ __('Chào mừng đến :name', ['name' => $branch->name]) }}</h2>
                    <div class="prose-campe mt-6 text-lg">
                        @foreach (preg_split('/\n\s*\n/', (string) $branch->description) as $paragraph)
                            @if (trim($paragraph) !== '')<p>{{ $paragraph }}</p>@endif
                        @endforeach
                    </div>
                </div>
                <dl class="grid content-start gap-6 text-sm lg:col-span-5 lg:border-l lg:border-forest-900/10 lg:pl-10">
                    <div>
                        <dt class="font-semibold">{{ __('Chỗ ở') }}</dt>
                        <dd class="mt-1 text-forest-900/75">
                            @if ($stays->isNotEmpty())
                                {{ $stays->map(fn ($s) => __($s->kind->getLabel()))->unique()->join(', ') }} · {{ trans_choice(':count loại chỗ ở', $stays->count(), ['count' => $stays->count()]) }}
                            @else
                                {{ __('Chỉ phục vụ cà phê, chưa có chỗ ở.') }}
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="font-semibold">{{ __('Mở cửa hôm nay') }}</dt>
                        <dd class="mt-1 text-forest-900/75">{{ $hoursToday?->summary() ?? __('Chưa cập nhật') }}</dd>
                    </div>
                    @if ($avgRating)
                        <div>
                            <dt class="font-semibold">{{ __('Khách đánh giá') }}</dt>
                            <dd class="mt-1 flex items-center gap-1 text-forest-900/75"><x-heroicon-s-star class="h-4 w-4 text-ember-500" /> {{ number_format($avgRating, 1, ',', '.') }}/5 · {{ trans_choice(':count đánh giá', $reviewCount, ['count' => $reviewCount]) }}</dd>
                        </div>
                    @endif
                    @if ($amenities->isNotEmpty())
                        <div>
                            <dt class="font-semibold">{{ __('Dịch vụ & tiện ích') }}</dt>
                            <dd class="mt-2">
                                <ul class="grid grid-cols-2 gap-x-4 gap-y-2">
                                    @foreach ($amenities as $amenity)
                                        <li class="flex items-center gap-2 text-forest-900/80"><x-heroicon-o-check class="h-4 w-4 shrink-0 text-forest-600" /> {{ $amenity->name }}</li>
                                    @endforeach
                                </ul>
                            </dd>
                        </div>
                    @endif
                </dl>
            </div>
        </section>
    @endif

    {{-- ================= 4. Stays (indicative base price; real prices appear once dates are picked) ================= --}}
    @if ($config->shows('rooms') && $stays->isNotEmpty())
        <section id="cho-o" class="scroll-mt-24 bg-ivory-100 py-16 sm:py-20" aria-labelledby="stays-title">
            <div class="container-campe">
                <x-section-heading id="stays-title" :eyebrow="__('Chỗ ở')" :title="__('Lều, nhà gỗ & glamping')"
                                   :lead="__('Giá hiển thị là giá cơ bản mỗi đêm. Giá thực tế theo từng ngày (cuối tuần, mùa cao điểm) được tính khi bạn chọn ngày.')" />
                <ul class="mt-10 grid gap-x-6 gap-y-10 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($stays as $stay)
                        <li class="flex flex-col">
                            <div class="aspect-[4/3] overflow-hidden rounded-lg bg-forest-100">
                                @if ($stay->cover_image_path)
                                    <img src="{{ Storage::disk('public')->url($stay->cover_image_path) }}" alt="{{ $stay->name }}" loading="lazy" decoding="async" class="h-full w-full object-cover">
                                @else
                                    <x-art.landscape :seed="$stay->id + 40" :mood="\App\Support\Artwork::moodFor(null, $stay->id)" />
                                @endif
                            </div>
                            <p class="mt-4 inline-flex items-center gap-1.5 text-xs font-semibold text-ember-600"><x-icon.camp :name="$stay->kind->value" class="h-4 w-4" /> {{ __($stay->kind->getLabel()) }}</p>
                            <h3 class="mt-1 text-xl">{{ $stay->name }}</h3>
                            <p class="mt-1 text-sm text-forest-900/70">
                                {{ __('Tối đa :n khách', ['n' => $stay->max_guests]) }}@if ($stay->bed_configuration) · {{ $stay->bed_configuration }}@endif
                                · {{ trans_choice(':count chỗ', (int) $stay->sellable_units_count, ['count' => (int) $stay->sellable_units_count]) }}
                            </p>
                            @if ($stay->amenities->isNotEmpty())
                                <p class="mt-2 text-sm text-forest-900/60">{{ $stay->amenities->take(4)->pluck('name')->join(' · ') }}</p>
                            @endif
                            <div class="mt-auto flex items-end justify-between gap-3 pt-4">
                                <p class="leading-tight">
                                    <span class="block text-xs text-forest-900/55">{{ __('Giá cơ bản từ') }}</span>
                                    <span class="text-lg font-bold">{{ format_money($stay->base_price) }}</span><span class="text-sm text-forest-900/60"> / {{ __('đêm') }}</span>
                                </p>
                                @if ($bookable && (int) $stay->sellable_units_count > 0)
                                    <a href="{{ route('home', ['stay' => $stay->kind->value]) }}#dat-cho" class="btn btn-secondary btn-sm">{{ __('Xem ngày trống') }}</a>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    {{-- ================= 5. Coffee & experiences (ordering stays a separate flow) ================= --}}
    @if ($config->shows('coffee') && ($drinks->isNotEmpty() || $branch->hasPublishedScene()))
        <section id="ca-phe" class="scroll-mt-24 bg-forest-900 py-16 text-ivory-50 sm:py-20" aria-labelledby="coffee-title">
            <div class="container-campe grid gap-12 lg:grid-cols-12">
                <div class="lg:col-span-5">
                    <p class="inline-flex items-center gap-2 text-sm font-semibold text-ember-300"><x-icon.camp name="coffee" class="h-5 w-5" /> {{ __('Cắm trại & cà phê') }}</p>
                    <h2 id="coffee-title" class="mt-3 text-display-md text-white">{{ __('Quầy cà phê bên lửa trại') }}</h2>
                    <p class="mt-4 text-ivory-100/80">{{ __('Cà phê pha chậm buổi sáng, trà thảo mộc buổi tối. Khách lưu trú gọi món trên điện thoại và nhận tại quầy:delivery.', ['delivery' => $branch->offers_site_delivery ? __(' hoặc tại lều') : '']) }}</p>
                    <div class="mt-8 flex flex-wrap gap-3">
                        @if ($branch->isOrderable() && $menu->isNotEmpty())
                            <a href="{{ route('branches.menu', $branch) }}" class="btn btn-accent">{{ __('Xem thực đơn & gọi món') }}</a>
                        @endif
                        @if ($branch->hasPublishedScene())
                            <a href="{{ route('branches.experience', $branch) }}" class="btn btn-light">{{ __('Tham quan 3D (mô phỏng)') }}</a>
                        @endif
                    </div>
                </div>
                @if ($drinks->isNotEmpty())
                    <ul class="divide-y divide-ivory-50/10 lg:col-span-7">
                        @foreach ($drinks as $drink)
                            <li class="flex items-baseline justify-between gap-4 py-4">
                                <div class="min-w-0">
                                    <p class="font-semibold text-white">{{ $drink->name }}</p>
                                    @if ($drink->description)<p class="mt-1 line-clamp-1 text-sm text-ivory-100/60">{{ $drink->description }}</p>@endif
                                </div>
                                @if ($price = $drink->variants->min('price'))
                                    <p class="shrink-0 font-semibold tabular-nums text-ember-300">{{ format_menu_price($price) }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </section>
    @endif

    {{-- ================= 6. Gallery ================= --}}
    @if ($config->shows('gallery') && $branch->images->isNotEmpty())
        <section id="hinh-anh" class="container-campe scroll-mt-24 py-16 sm:py-20" aria-labelledby="gallery-title">
            <x-section-heading id="gallery-title" :eyebrow="__('Hình ảnh')" :title="__('Không gian thực tế')" />
            <x-branch.gallery :images="$branch->images" class="mt-8" />
        </section>
    @endif

    {{-- ================= Reviews ================= --}}
    @if ($config->shows('reviews') && $branch->publishedReviews->isNotEmpty())
        <section class="border-t border-forest-900/8 py-16 sm:py-20" aria-labelledby="reviews-title">
            <div class="container-campe">
                <x-section-heading id="reviews-title" :eyebrow="__('Khách nói gì')" :title="__('Đánh giá sau kỳ lưu trú')" />
                <ul class="mt-8 grid gap-8 md:grid-cols-3">
                    @foreach ($branch->publishedReviews->take(3) as $review)
                        <li>
                            <p class="flex gap-0.5 text-ember-500" aria-label="{{ __(':n trên 5 sao', ['n' => $review->rating]) }}">@for ($i = 0; $i < $review->rating; $i++)<x-heroicon-s-star class="h-4 w-4" />@endfor</p>
                            @if ($review->title)<h3 class="mt-3 text-lg">{{ $review->title }}</h3>@endif
                            <p class="mt-2 line-clamp-5 text-forest-900/80">{{ $review->body }}</p>
                            <p class="mt-3 text-sm text-forest-900/55">{{ $review->user?->name }}</p>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    {{-- ================= 7. Location ================= --}}
    @if ($config->shows('location'))
        <section id="vi-tri" class="scroll-mt-24 bg-ivory-100 py-16 sm:py-20" aria-labelledby="location-title">
            <div class="container-campe grid gap-10 lg:grid-cols-12">
                <div class="lg:col-span-5">
                    <x-section-heading id="location-title" :eyebrow="__('Đường đến')" :title="__('Vị trí')" />
                    <p class="mt-6 text-forest-900/80">{{ $branch->address }}@if ($branch->ward), {{ $branch->ward }}@endif, {{ $branch->province->name }}</p>
                    <div class="mt-6 flex flex-wrap gap-3">
                        @if ($directions = $branch->directionsUrl())
                            <a href="{{ $directions }}" target="_blank" rel="noopener" class="btn btn-primary">{{ __('Chỉ đường') }} <x-heroicon-m-arrow-top-right-on-square class="h-4 w-4" /></a>
                        @endif
                        <a href="https://www.google.com/maps/search/?api=1&query={{ urlencode($branch->latitude !== null ? $branch->latitude.','.$branch->longitude : $branch->address.', '.$branch->province->name) }}"
                           target="_blank" rel="noopener" class="btn btn-secondary">{{ __('Xem trên Google Maps') }}</a>
                    </div>
                </div>
                <div class="lg:col-span-7"><x-branch.map :branch="$branch" /></div>
            </div>
        </section>
    @endif

    {{-- ================= 8. FAQ ================= --}}
    @if ($config->shows('faq'))
        <section id="hoi-dap" class="container-campe scroll-mt-24 py-16 sm:py-20" aria-labelledby="faq-title">
            <div class="grid gap-10 lg:grid-cols-12">
                <div class="lg:col-span-4">
                    <x-section-heading id="faq-title" :eyebrow="__('Trước chuyến đi')" :title="__('Câu hỏi thường gặp')" />
                    <dl class="mt-6 space-y-3 text-sm">
                        @if ($branch->phone)<div><dt class="font-semibold">{{ __('Điện thoại') }}</dt><dd><a href="tel:{{ preg_replace('/\s+/', '', $branch->phone) }}" class="hover:underline">{{ $branch->phone }}</a></dd></div>@endif
                        @if ($branch->email)<div><dt class="font-semibold">{{ __('Email') }}</dt><dd><a href="mailto:{{ $branch->email }}" class="hover:underline">{{ $branch->email }}</a></dd></div>@endif
                    </dl>
                </div>
                <div class="divide-y divide-forest-900/10 border-y border-forest-900/10 lg:col-span-8">
                    @php
                        $faqs = [
                            __('Giờ nhận và trả chỗ?') => __('Nhận chỗ từ :in, trả chỗ trước :out. Ngày trả chỗ không tính là một đêm lưu trú.', ['in' => $checkIn, 'out' => $checkOut]),
                            __('Chính sách đặt chỗ') => $branch->reservation_policy ?: __('Áp dụng nội quy chung của Campe. Vui lòng hỏi nhân viên khi nhận chỗ.'),
                            __('Chính sách hủy') => $branch->cancellation_policy ?: __('Miễn phí hủy đến :h giờ trước giờ nhận chỗ.', ['h' => $branch->free_cancellation_hours]),
                            __('Thanh toán thế nào?') => __('Giá được xác nhận lại khi bạn đặt. Bạn có thể thanh toán theo các phương thức hiển thị ở bước xác nhận (VD: chuyển khoản VietQR).'),
                            __('Gọi đồ uống khi đang lưu trú?') => __('Mở thực đơn trên điện thoại, gọi món và nhận tại quầy. Khách đang lưu trú có thể ghi vào hóa đơn lưu trú và thanh toán khi trả chỗ.'),
                        ];
                    @endphp
                    @foreach ($faqs as $q => $a)
                        <details class="group py-4" @if ($loop->first) open @endif>
                            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 font-semibold">
                                {{ $q }} <x-heroicon-m-chevron-down class="h-5 w-5 shrink-0 text-forest-900/50 transition group-open:rotate-180" />
                            </summary>
                            <p class="mt-3 text-sm leading-relaxed whitespace-pre-line text-forest-900/80">{{ $a }}</p>
                        </details>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- Mobile: persistent booking action --}}
    @if ($bookable)
        <div x-data="{ show: false }" x-init="const o = new IntersectionObserver(([e]) => show = !e.isIntersecting && e.boundingClientRect.top < 0); o.observe(document.getElementById('dat-cho'))"
             x-show="show" x-cloak x-transition.opacity class="fixed inset-x-0 bottom-(--bottom-nav-h) z-30 border-t border-forest-900/10 bg-white/95 px-4 py-3 backdrop-blur lg:hidden">
            <div class="flex items-center justify-between gap-3">
                <p class="text-sm leading-tight">
                    @if ($fromPrice)<span class="block text-xs text-forest-900/60">{{ __('Giá cơ bản từ') }}</span><span class="font-bold">{{ format_money($fromPrice) }}</span> / {{ __('đêm') }}@else {{ $branch->name }} @endif
                </p>
                <a href="#dat-cho" class="btn btn-accent btn-sm">{{ __('Chọn ngày') }}</a>
            </div>
        </div>
    @endif
</x-layouts.app>
