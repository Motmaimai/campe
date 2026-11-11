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
@endphp
<x-layouts.app :title="$branch->name.' · '.$branch->province->name" :description="$branch->tagline ?? 'Điểm đến cắm trại và cà phê Campe tại '.$branch->province->name.'.'" :overlay-header="true" :og-image="$branch->coverUrl()">
    <x-slot:head>
        <script type="application/ld+json">{!! json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
    </x-slot:head>

    {{-- Hero --}}
    <section class="relative isolate flex min-h-[78svh] items-end overflow-hidden bg-forest-950 text-ivory-50">
        <div class="absolute inset-0 -z-10">
            @if ($cover = $branch->coverUrl())
                <img src="{{ $cover }}" alt="" class="h-full w-full object-cover" fetchpriority="high">
            @else
                <x-art.landscape :seed="$branch->id" :mood="$mood" />
            @endif
            <div class="absolute inset-0 bg-gradient-to-t from-forest-950 via-forest-950/40 to-forest-950/10"></div>
        </div>
        <div class="container-campe pt-36 pb-12">
            <nav aria-label="Đường dẫn" class="text-sm text-ivory-100/70">
                <ol class="flex flex-wrap gap-2">
                    <li><a href="{{ route('destinations.index') }}" class="hover:text-ivory-50">Điểm đến</a></li>
                    <li aria-hidden="true">/</li>
                    <li><a href="{{ route('destinations.province', $branch->province) }}" class="hover:text-ivory-50">{{ $branch->province->name }}</a></li>
                </ol>
            </nav>
            <h1 class="mt-4 max-w-4xl text-display-lg font-medium">{{ $branch->name }}</h1>
            @if ($branch->tagline)
                <p class="mt-4 max-w-2xl text-lg text-ivory-100/85">{{ $branch->tagline }}</p>
            @endif
            @if ($closed)
                <p class="mt-6 inline-flex items-center gap-2 rounded-full bg-ivory-50 px-4 py-2 text-sm font-semibold text-earth-700"><x-heroicon-m-exclamation-triangle class="h-4 w-4" /> Tạm thời đóng cửa — tạm ngưng nhận đặt chỗ và đặt món.</p>
            @endif
            <div class="mt-8 flex flex-wrap gap-3">
                @if ($hasScene)
                    <a href="{{ route('branches.experience', $branch) }}" class="btn btn-accent btn-lg"><x-heroicon-m-cube class="h-5 w-5" /> Khám phá 3D</a>
                @endif
                @if ($branch->isBookable() && $branch->accommodationTypes->isNotEmpty())
                    <a href="{{ route('branches.rooms', $branch) }}" class="btn btn-light btn-lg">Đặt chỗ nghỉ</a>
                @endif
                @if ($branch->isOrderable())
                    <a href="{{ route('branches.menu', $branch) }}" class="btn btn-secondary btn-lg !bg-ivory-50/10 !text-ivory-50 !border-ivory-50/30">Đặt đồ uống</a>
                @endif
            </div>
        </div>
    </section>

    {{-- Section navigation --}}
    <nav aria-label="Trên trang này" class="sticky top-(--site-header-h) z-30 border-b border-forest-900/10 bg-ivory-50/90 backdrop-blur">
        <ul class="container-campe flex gap-1 overflow-x-auto py-2 text-sm font-medium [scrollbar-width:none]">
            @foreach (['overview' => 'Tổng quan', 'stays' => 'Chỗ nghỉ', 'menu' => 'Cà phê & thực đơn', 'facilities' => 'Tiện ích', 'location' => 'Vị trí & giờ mở cửa', 'policies' => 'Chính sách'] as $anchor => $label)
                <li><a href="#{{ $anchor }}" class="block rounded-full px-4 py-2 whitespace-nowrap hover:bg-forest-900/5">{{ $label }}</a></li>
            @endforeach
            @if ($branch->publishedReviews->isNotEmpty())
                <li><a href="#reviews" class="block rounded-full px-4 py-2 whitespace-nowrap hover:bg-forest-900/5">Đánh giá</a></li>
            @endif
        </ul>
    </nav>

    {{-- Overview --}}
    <section id="overview" class="container-campe scroll-mt-32 py-16">
        <div class="grid gap-12 lg:grid-cols-12">
            <div class="lg:col-span-7">
                <p class="eyebrow">{{ $branch->type->getLabel() }}</p>
                <h2 class="mt-3 text-display-md">Về điểm đến này</h2>
                <div class="prose-campe mt-6 text-lg">
                    @foreach (preg_split('/\n\s*\n/', (string) $branch->description) as $paragraph)
                        @if (trim($paragraph) !== '')<p>{{ $paragraph }}</p>@endif
                    @endforeach
                </div>
            </div>
            <aside class="lg:col-span-5">
                <dl class="card grid gap-5 p-6 text-sm">
                    <div class="flex gap-3"><x-heroicon-o-map-pin class="h-5 w-5 shrink-0 text-ember-500" /><div><dt class="font-semibold">Địa chỉ</dt><dd class="text-forest-900/75">{{ $branch->address }}@if ($branch->ward), {{ $branch->ward }}@endif, {{ $branch->province->name }}</dd></div></div>
                    <div class="flex gap-3"><x-heroicon-o-clock class="h-5 w-5 shrink-0 text-ember-500" /><div><dt class="font-semibold">Mở cửa hôm nay</dt><dd class="text-forest-900/75">{{ $today?->summary() ?? 'Xem giờ mở cửa trong tuần' }}</dd></div></div>
                    <div class="flex gap-3"><x-heroicon-o-key class="h-5 w-5 shrink-0 text-ember-500" /><div><dt class="font-semibold">Nhận phòng / trả phòng</dt><dd class="text-forest-900/75">Từ {{ substr((string) $branch->check_in_time, 0, 5) }} · trước {{ substr((string) $branch->check_out_time, 0, 5) }}</dd></div></div>
                    @if ($branch->phone || $branch->email)
                        <div class="flex gap-3"><x-heroicon-o-phone class="h-5 w-5 shrink-0 text-ember-500" /><div><dt class="font-semibold">Liên hệ</dt><dd class="text-forest-900/75">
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

    {{-- Stays --}}
    <section id="stays" class="scroll-mt-32 bg-ivory-100 py-16">
        <div class="container-campe">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <x-section-heading eyebrow="Nơi bạn nghỉ đêm" title="Chỗ nghỉ tại {{ $branch->name }}" />
                @if ($branch->isBookable() && $branch->accommodationTypes->isNotEmpty())
                    <a href="{{ route('branches.rooms', $branch) }}" class="btn btn-primary">Kiểm tra chỗ trống</a>
                @endif
            </div>
            @if ($branch->accommodationTypes->isEmpty())
                <x-empty-state class="mt-10" title="Không có chỗ nghỉ qua đêm" icon="heroicon-o-home-modern">Điểm đến này là vườn cà phê hoạt động ban ngày. Ghé qua thưởng thức đồ uống nhé!</x-empty-state>
            @else
                <ul class="mt-10 grid gap-5 md:grid-cols-2 lg:grid-cols-3">
                    @foreach ($branch->accommodationTypes as $stay)
                        <li id="stay-{{ $stay->slug }}" class="card flex scroll-mt-32 flex-col overflow-hidden">
                            <div class="aspect-[16/10] overflow-hidden">
                                @if ($stay->cover_image_path)
                                    <img src="{{ Storage::disk('public')->url($stay->cover_image_path) }}" alt="{{ $stay->name }}" loading="lazy" class="h-full w-full object-cover">
                                @else
                                    <x-art.landscape :seed="$stay->id + 40" :mood="$mood" />
                                @endif
                            </div>
                            <div class="flex flex-1 flex-col p-6">
                                <p class="text-xs font-semibold tracking-wide text-ember-600 uppercase">{{ $stay->kind->getLabel() }}</p>
                                <h3 class="mt-1 font-display text-2xl">{{ $stay->name }}</h3>
                                <p class="mt-2 text-sm text-forest-900/70">
                                    Tối đa {{ $stay->max_guests }} khách
                                    @if ($stay->bed_configuration) · {{ $stay->bed_configuration }}@endif
                                    @if ($stay->size_sqm) · {{ $stay->size_sqm }} m²@endif
                                </p>
                                @if ($stay->description)<p class="mt-3 text-sm text-forest-900/75">{{ $stay->description }}</p>@endif
                                @if ($stay->amenities->isNotEmpty())
                                    <ul class="mt-4 flex flex-wrap gap-1.5">
                                        @foreach ($stay->amenities as $amenity)<li class="rounded-full bg-forest-50 px-2.5 py-1 text-xs text-forest-800">{{ $amenity->name }}</li>@endforeach
                                    </ul>
                                @endif
                                <p class="mt-auto pt-5 text-sm">Từ <span class="text-lg font-semibold">{{ format_money($stay->base_price) }}</span> / đêm</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>

    {{-- Menu preview --}}
    <section id="menu" class="container-campe scroll-mt-32 py-16">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <x-section-heading eyebrow="Quầy cà phê" title="Cà phê & thực đơn" lead="Đặt món trên điện thoại và nhận tại quầy{{ $branch->offers_site_delivery ? ', hoặc được mang đến tận lều' : '' }}." />
            @if ($branch->isOrderable() && $menu->isNotEmpty())
                <a href="{{ route('branches.menu', $branch) }}" class="btn btn-accent">Xem thực đơn &amp; đặt món</a>
            @endif
        </div>
        @if ($menu->isEmpty())
            <x-empty-state class="mt-10" title="Thực đơn sắp ra mắt" icon="heroicon-o-beaker">Thực đơn trực tuyến của điểm đến này chưa được công bố.</x-empty-state>
        @else
            <div class="mt-10 grid gap-8 md:grid-cols-3">
                @foreach ($menu as $group)
                    <div>
                        <h3 class="font-display text-xl">{{ $group['category']->name }}</h3>
                        <ul class="mt-4 divide-y divide-forest-900/10">
                            @foreach ($group['items']->take(4) as $item)
                                <li class="flex items-baseline justify-between gap-4 py-3 text-sm">
                                    <span>{{ $item->product->name }}@if (! $item->is_available) <span class="ml-1 text-xs text-earth-600">· hết hàng</span>@endif</span>
                                    <span class="shrink-0 font-semibold">{{ format_money($item->product->variants->min('price')) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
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
</x-layouts.app>
