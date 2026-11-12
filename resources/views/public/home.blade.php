<x-layouts.app header-variant="forest" :title="null">
    <x-slot:head>
        <script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'Organization', 'name' => 'Campe', 'url' => url('/'), 'logo' => asset('favicon.svg')], JSON_UNESCAPED_SLASHES) !!}</script>
        @if ($banners->isNotEmpty())
            <link rel="preload" as="image" href="{{ $banners->first()->imageUrl() }}">
        @endif
    </x-slot:head>

    {{-- ================= Hero: admin-managed banners + search ================= --}}
    <section class="relative bg-forest-900 pt-(--site-header-h)" aria-labelledby="hero-title">
        @php $slideCount = max(1, $banners->count()); @endphp
        <div x-data="heroCarousel({{ $slideCount }})" @mouseenter="paused = true" @mouseleave="paused = false" @focusin="paused = true" @focusout="paused = false"
             class="relative h-[27rem] overflow-hidden sm:h-[30rem] lg:h-[32rem]"
             role="region" aria-roledescription="carousel" aria-label="{{ __('Ưu đãi và điểm đến nổi bật') }}">

            @forelse ($banners as $i => $banner)
                <div x-show="index === {{ $i }}" @if ($i > 0) x-cloak @endif
                     x-transition:enter="transition-opacity duration-700" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
                     x-transition:leave="transition-opacity duration-700 absolute inset-0" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
                     class="absolute inset-0" role="group" aria-roledescription="slide" aria-label="{{ $i + 1 }} / {{ $slideCount }}">
                    <img src="{{ $banner->imageUrl() }}" alt="{{ $banner->image_alt }}" class="absolute inset-0 h-full w-full object-cover" @if ($i === 0) fetchpriority="high" @else loading="lazy" @endif decoding="async">
                    <div class="absolute inset-0 bg-gradient-to-r from-forest-950/85 via-forest-950/45 to-transparent"></div>
                    <div class="absolute inset-0 bg-gradient-to-t from-forest-950/60 via-transparent to-transparent"></div>
                    <div class="container-campe relative flex h-full flex-col justify-center pb-24 text-ivory-50 sm:pb-16">
                        @if ($banner->eyebrow)
                            <p class="inline-flex w-fit items-center gap-2 rounded-full bg-ember-500/90 px-3 py-1 text-xs font-semibold text-white">{{ $banner->eyebrow }}</p>
                        @endif
                        @if ($i === 0)
                            <h1 id="hero-title" class="mt-4 max-w-2xl text-display-xl text-white">{{ $banner->title }}</h1>
                        @else
                            <p class="mt-4 max-w-2xl text-display-xl font-bold text-white">{{ $banner->title }}</p>
                        @endif
                        @if ($banner->subtitle)
                            <p class="mt-3 max-w-xl text-base text-ivory-100/90 sm:text-lg">{{ $banner->subtitle }}</p>
                        @endif
                        @if ($banner->cta_label && $banner->cta_url)
                            <a href="{{ $banner->cta_url }}" class="btn btn-accent mt-6 w-fit" @if (str_starts_with($banner->cta_url, 'https://')) rel="noopener" @endif>
                                {{ $banner->cta_label }} <x-heroicon-m-arrow-right class="h-4 w-4" />
                            </a>
                        @endif
                    </div>
                </div>
            @empty
                {{-- No banners configured: illustrated brand slide (never a stock photo presented as a real branch). --}}
                <div class="absolute inset-0">
                    <x-art.landscape :seed="5" mood="dawn" class="absolute inset-0" />
                    <div class="absolute inset-0 bg-gradient-to-r from-forest-950/80 via-forest-950/35 to-transparent"></div>
                    <div class="container-campe relative flex h-full flex-col justify-center pb-24 text-ivory-50 sm:pb-16">
                        <p class="inline-flex w-fit items-center gap-2 rounded-full bg-ember-500/90 px-3 py-1 text-xs font-semibold text-white">
                            <x-icon.camp name="campfire" class="h-4 w-4" /> {{ __('Cắm trại & Cà phê · Việt Nam') }}
                        </p>
                        <h1 id="hero-title" class="mt-4 max-w-2xl text-display-xl text-white">{{ __('Thức dậy giữa rừng thông. Pha chậm buổi sáng.') }}</h1>
                        <p class="mt-3 max-w-xl text-base text-ivory-100/90 sm:text-lg">{{ __('Lều glamping, nhà gỗ và bãi cắm trại cùng quầy cà phê chất lượng — tại cao nguyên, thung lũng và bờ biển Việt Nam.') }}</p>
                    </div>
                </div>
            @endforelse

            @if ($banners->count() > 1)
                <div class="container-campe pointer-events-none absolute inset-x-0 bottom-24 flex items-center justify-between sm:bottom-16">
                    <div class="pointer-events-auto flex gap-2" role="group" aria-label="{{ __('Chọn banner') }}">
                        @foreach ($banners as $i => $banner)
                            <button type="button" @click="go({{ $i }})" class="h-2 rounded-full transition-all" :class="index === {{ $i }} ? 'w-7 bg-white' : 'w-2 bg-white/50 hover:bg-white/80'"
                                    :aria-current="(index === {{ $i }}).toString()" aria-label="{{ __('Banner :n', ['n' => $i + 1]) }}"></button>
                        @endforeach
                    </div>
                    <div class="pointer-events-auto flex gap-2">
                        <button type="button" @click="prev()" class="flex h-10 w-10 items-center justify-center rounded-full bg-white/15 text-white ring-1 ring-white/30 backdrop-blur hover:bg-white/25" aria-label="{{ __('Banner trước') }}"><x-heroicon-m-chevron-left class="h-5 w-5" /></button>
                        <button type="button" @click="next()" class="flex h-10 w-10 items-center justify-center rounded-full bg-white/15 text-white ring-1 ring-white/30 backdrop-blur hover:bg-white/25" aria-label="{{ __('Banner sau') }}"><x-heroicon-m-chevron-right class="h-5 w-5" /></button>
                    </div>
                </div>
            @endif
        </div>

        {{-- Search bar, overlapping the hero edge --}}
        <div class="relative z-30 bg-ivory-50 pb-6">
            <div class="container-campe -mt-20 sm:-mt-12 lg:-mt-11">
                <form action="{{ route('search') }}" method="GET" role="search" aria-label="{{ __('Tìm chỗ ở') }}"
                      x-data="{ checkIn: @js($defaultCheckIn), checkOut: @js($defaultCheckOut), min: @js($minDate),
                                next(d) { const x = new Date(d + 'T00:00:00'); x.setDate(x.getDate() + 1); return x.toISOString().slice(0, 10); },
                                sync() { if (this.checkIn && (!this.checkOut || this.checkOut <= this.checkIn)) this.checkOut = this.next(this.checkIn); } }"
                      class="grid gap-1 rounded-2xl border-[3px] border-ember-400 bg-white p-1.5 shadow-(--shadow-lift) lg:grid-cols-[1.5fr_1fr_1fr_0.9fr_auto] lg:items-center">
                    <x-ui.select name="destination" variant="search" :label="__('Điểm đến')" icon="heroicon-o-map-pin" :searchable="true"
                                 :placeholder="__('Bạn muốn cắm trại ở đâu?')" :search-placeholder="__('Gõ tên tỉnh hoặc điểm đến…')"
                                 :options="$destinationOptions" class="lg:border-r lg:border-forest-900/10" />

                    <label class="flex cursor-pointer items-center gap-3 rounded-xl px-4 py-2.5 hover:bg-forest-50 lg:border-r lg:border-forest-900/10">
                        <x-heroicon-o-calendar-days class="h-5 w-5 shrink-0 text-ember-500" aria-hidden="true" />
                        <span class="min-w-0 flex-1">
                            <span class="block text-[0.7rem] font-semibold tracking-wide text-forest-900/55 uppercase">{{ __('Nhận phòng') }}</span>
                            <input type="date" name="check_in" x-model="checkIn" @change="sync()" :min="min" class="w-full border-0 bg-transparent p-0 font-semibold text-forest-950 focus:ring-0 focus:outline-none">
                        </span>
                    </label>
                    <label class="flex cursor-pointer items-center gap-3 rounded-xl px-4 py-2.5 hover:bg-forest-50 lg:border-r lg:border-forest-900/10">
                        <x-heroicon-o-calendar-days class="h-5 w-5 shrink-0 text-ember-500" aria-hidden="true" />
                        <span class="min-w-0 flex-1">
                            <span class="block text-[0.7rem] font-semibold tracking-wide text-forest-900/55 uppercase">{{ __('Trả phòng') }}</span>
                            <input type="date" name="check_out" x-model="checkOut" :min="checkIn ? next(checkIn) : min" class="w-full border-0 bg-transparent p-0 font-semibold text-forest-950 focus:ring-0 focus:outline-none">
                        </span>
                    </label>

                    <x-ui.guest-picker name="guests" :value="2" variant="search" />

                    <button type="submit" class="btn btn-primary btn-lg h-full min-h-14 rounded-xl px-8">
                        <x-heroicon-m-magnifying-glass class="h-5 w-5" /> {{ __('Tìm chỗ trống') }}
                    </button>
                </form>
            </div>

            @if ($stayKinds !== [])
                <nav class="container-campe mt-5" aria-label="{{ __('Loại chỗ ở') }}">
                    <ul class="flex gap-2 overflow-x-auto pb-1 [scrollbar-width:none]">
                        @foreach ($stayKinds as $item)
                            <li class="shrink-0">
                                <a href="{{ route('search', ['stay' => $item['kind']->value]) }}" class="group flex items-center gap-2.5 rounded-xl border border-forest-900/10 bg-white px-4 py-2.5 text-sm font-semibold text-forest-900 shadow-xs transition hover:border-forest-700/40 hover:bg-forest-50">
                                    <x-icon.camp :name="$item['kind']->value" class="h-5 w-5 text-forest-700" />
                                    {{ __($item['kind']->getLabel()) }}
                                    <span class="rounded-full bg-forest-50 px-2 py-0.5 text-xs font-medium text-forest-700 group-hover:bg-white">{{ $item['count'] }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </nav>
            @endif
        </div>
    </section>

    {{-- ================= Trust strip: facts about how booking works ================= --}}
    <section class="border-y border-forest-900/8 bg-white" aria-label="{{ __('Đặt chỗ tại Campe') }}">
        <ul class="container-campe grid gap-6 py-6 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ([
                ['heroicon-o-bolt', __('Xác nhận ngay'), __('Chọn thanh toán tại điểm đến, chỗ của bạn được giữ tức thì.')],
                ['heroicon-o-receipt-percent', __('Giá minh bạch'), __('Tính theo từng đêm, hiển thị đầy đủ trước khi đặt.')],
                ['heroicon-o-arrow-uturn-left', __('Hủy linh hoạt'), __('Hủy trực tuyến trước ngày nhận phòng, theo chính sách từng nơi.')],
                ['heroicon-o-cube', __('Xem trước bằng 3D'), __('Tham quan khu cắm trại trước khi chọn lều.')],
            ] as [$icon, $title, $text])
                <li class="flex items-start gap-3">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-forest-50 text-forest-700"><x-dynamic-component :component="$icon" class="h-5 w-5" /></span>
                    <div>
                        <p class="text-sm font-bold">{{ $title }}</p>
                        <p class="mt-0.5 text-sm leading-snug text-forest-900/65">{{ $text }}</p>
                    </div>
                </li>
            @endforeach
        </ul>
    </section>

    {{-- ================= Featured destinations ================= --}}
    <section class="bg-topo py-14 sm:py-16" aria-labelledby="featured-title">
        <div class="container-campe">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h2 id="featured-title" class="text-2xl sm:text-3xl">{{ __('Điểm đến nổi bật') }}</h2>
                    <p class="mt-1 text-forest-900/65">{{ __('Những khu cắm trại được yêu thích, có quầy cà phê riêng.') }}</p>
                </div>
                <a href="{{ route('destinations.index') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-forest-700 hover:underline">{{ __('Xem tất cả') }} <x-heroicon-m-arrow-right class="h-4 w-4" /></a>
            </div>
            @if ($featured->isEmpty())
                <x-empty-state class="mt-8" :title="__('Các điểm đến mới đang được cập nhật')">{{ __('Chúng tôi đang chuẩn bị những địa điểm Campe đầu tiên. Hãy quay lại sớm nhé.') }}</x-empty-state>
            @else
                <div class="scroll-row mt-8">
                    @foreach ($featured as $branch)
                        <x-branch-card :branch="$branch" />
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    {{-- ================= Browse by region ================= --}}
    @if ($provincesByRegion->isNotEmpty())
        @php $firstRegion = $provincesByRegion->keys()->first(); @endphp
        <section class="py-14 sm:py-16" aria-labelledby="regions-title" x-data="{ tab: @js($firstRegion) }">
            <div class="container-campe">
                <h2 id="regions-title" class="text-2xl sm:text-3xl">{{ __('Khám phá theo vùng miền') }}</h2>
                <p class="mt-1 text-forest-900/65">{{ __('Từ cao nguyên sương mù đến cồn cát lộng gió.') }}</p>

                <div class="mt-6 flex gap-2 overflow-x-auto [scrollbar-width:none]" role="tablist" aria-label="{{ __('Vùng miền') }}">
                    @foreach ($provincesByRegion as $region => $items)
                        <button type="button" role="tab" id="tab-{{ $region }}" aria-controls="panel-{{ $region }}" :aria-selected="(tab === @js($region)).toString()" :tabindex="tab === @js($region) ? 0 : -1"
                                @click="tab = @js($region)" class="shrink-0 rounded-full border px-4 py-2 text-sm font-semibold transition"
                                :class="tab === @js($region) ? 'border-forest-800 bg-forest-800 text-ivory-50' : 'border-forest-900/15 bg-white text-forest-900 hover:border-forest-700/40'">
                            {{ __(\App\Enums\Geography\Region::from($region)->getLabel()) }}
                        </button>
                    @endforeach
                </div>

                @foreach ($provincesByRegion as $region => $items)
                    <div id="panel-{{ $region }}" role="tabpanel" aria-labelledby="tab-{{ $region }}" x-show="tab === @js($region)" @if ($region !== $firstRegion) x-cloak @endif
                         class="mt-6 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-5">
                        @foreach ($items as $province)
                            <a href="{{ route('destinations.province', $province) }}" class="group relative aspect-[4/5] overflow-hidden rounded-(--radius-card) bg-forest-900 shadow-(--shadow-soft)">
                                <x-art.landscape :seed="$province->id * 7" :mood="\App\Support\Artwork::moodFor(null, $province->id)" class="transition duration-700 group-hover:scale-105" />
                                <span class="absolute inset-0 bg-gradient-to-t from-forest-950/85 via-forest-950/20 to-transparent"></span>
                                <span class="absolute inset-x-0 bottom-0 p-4 text-ivory-50">
                                    <span class="block text-lg font-bold">{{ $province->name }}</span>
                                    <span class="block text-xs text-ivory-100/80">{{ __(':count điểm đến', ['count' => $province->public_branches_count]) }}</span>
                                </span>
                            </a>
                        @endforeach
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    {{-- ================= Stays ================= --}}
    @if ($stays->isNotEmpty())
        <section id="stays" class="scroll-mt-28 bg-ivory-100 py-14 sm:py-16" aria-labelledby="stays-title">
            <div class="container-campe">
                <div class="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h2 id="stays-title" class="text-2xl sm:text-3xl">{{ __('Lều, nhà gỗ và nhà vòm') }}</h2>
                        <p class="mt-1 text-forest-900/65">{{ __('Giá hiển thị là giá khởi điểm mỗi đêm. Chọn ngày để xem giá chính xác.') }}</p>
                    </div>
                </div>
                <div class="scroll-row mt-8">
                    @foreach ($stays as $stay)
                        <x-stay-card :stay="$stay" />
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- ================= Coffee bar ================= --}}
    @if ($drinks->isNotEmpty())
        <section id="coffee" class="scroll-mt-28" aria-labelledby="coffee-title">
            <x-site.pine-ridge class="bg-ivory-100 text-forest-900" />
            <div class="bg-topo-dark py-14 text-ivory-50 sm:py-16">
                <div class="container-campe grid items-center gap-10 lg:grid-cols-12">
                    <div class="lg:col-span-5">
                        <p class="inline-flex items-center gap-2 text-sm font-semibold text-ember-300"><x-icon.camp name="coffee" class="h-5 w-5" /> {{ __('Quầy cà phê') }}</p>
                        <h2 id="coffee-title" class="mt-3 text-2xl text-white sm:text-3xl">{{ __('Đặt trước. Nhận đồ uống bên ngọn lửa.') }}</h2>
                        <p class="mt-3 text-ivory-100/75">{{ __('Mỗi điểm đến Campe đều có quầy cà phê riêng. Đặt món qua điện thoại và nhận tại quầy — một số nơi còn mang tới tận lều.') }}</p>
                        <a href="{{ route('destinations.index') }}" class="btn btn-accent mt-6">{{ __('Chọn điểm đến để gọi món') }}</a>
                    </div>
                    <ul class="grid gap-3 sm:grid-cols-2 lg:col-span-7">
                        @foreach ($drinks as $drink)
                            <li class="flex items-start justify-between gap-4 rounded-xl border border-ivory-50/10 bg-ivory-50/5 p-4">
                                <div class="min-w-0">
                                    <p class="text-xs text-ember-300">{{ $drink->category?->name }}</p>
                                    <h3 class="mt-0.5 text-base text-white">{{ $drink->name }}</h3>
                                    @if ($drink->description)<p class="mt-1 line-clamp-2 text-sm text-ivory-100/65">{{ $drink->description }}</p>@endif
                                </div>
                                @if ($v = $drink->variants->first())
                                    <p class="shrink-0 text-sm font-bold">{{ format_money($v->price) }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </section>
    @endif

    {{-- ================= Reviews: only genuine, moderated reviews from completed stays ================= --}}
    @if ($reviews->isNotEmpty())
        <section class="py-14 sm:py-16" aria-labelledby="reviews-title">
            <div class="container-campe">
                <h2 id="reviews-title" class="text-2xl sm:text-3xl">{{ __('Khách đã ở nói gì') }}</h2>
                <p class="mt-1 text-forest-900/65">{{ __('Chỉ khách đã hoàn tất kỳ nghỉ mới có thể đánh giá.') }}</p>
                <ul class="mt-8 grid gap-5 md:grid-cols-3">
                    @foreach ($reviews as $review)
                        <li class="card p-6">
                            <p class="text-ember-500" aria-label="{{ __(':n trên 5 sao', ['n' => $review->rating]) }}">{{ str_repeat('★', $review->rating) }}<span class="text-forest-900/20">{{ str_repeat('★', 5 - $review->rating) }}</span></p>
                            @if ($review->title)<h3 class="mt-3 text-lg">{{ $review->title }}</h3>@endif
                            <p class="mt-2 text-sm leading-relaxed text-forest-900/75">{{ \Illuminate\Support\Str::limit($review->body, 260) }}</p>
                            <p class="mt-4 text-xs text-forest-900/55">{{ $review->user->name }} · <a href="{{ route('branches.show', $review->branch) }}" class="underline">{{ $review->branch->name }}</a></p>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif
</x-layouts.app>
