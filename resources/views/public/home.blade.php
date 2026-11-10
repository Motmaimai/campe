<x-layouts.app :overlay-header="true">
    <x-slot:head>
        <script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'Organization', 'name' => 'Campe', 'url' => url('/'), 'logo' => asset('favicon.svg')], JSON_UNESCAPED_SLASHES) !!}</script>
    </x-slot:head>

    {{-- Hero --}}
    <section class="relative isolate flex min-h-[92svh] items-end overflow-hidden bg-forest-950 text-ivory-50" aria-labelledby="hero-title">
        <div class="absolute inset-0 -z-10">
            @if ($hero = config('campe.brand.hero_image'))
                <img src="{{ $hero }}" alt="" class="h-full w-full object-cover" fetchpriority="high">
            @else
                <x-art.landscape :seed="5" mood="dawn" />
            @endif
            <div class="absolute inset-0 bg-gradient-to-t from-forest-950 via-forest-950/45 to-forest-950/10"></div>
        </div>

        <div class="container-campe pt-40 pb-14 sm:pb-20">
            <p class="eyebrow text-ember-300">Cắm trại &amp; Cà phê · Việt Nam</p>
            <h1 id="hero-title" class="mt-4 max-w-4xl text-display-xl font-medium">Thức dậy giữa rừng thông. Pha chậm buổi sáng.</h1>
            <p class="mt-6 max-w-xl text-lg leading-relaxed text-ivory-100/85">
                Các điểm đến của Campe kết hợp những khu cắm trại yên tĩnh, nhà gỗ và lều glamping cùng quầy cà phê chất lượng — tại các vùng cao nguyên, thung lũng và bờ biển của Việt Nam.
            </p>

            <form action="{{ route('destinations.index') }}" method="GET" class="mt-10 flex max-w-xl flex-col gap-3 rounded-2xl bg-ivory-50/95 p-2 text-forest-950 shadow-(--shadow-lift) sm:flex-row" role="search" aria-label="Tìm điểm đến">
                <label for="hero-province" class="sr-only">Tỉnh hoặc thành phố</label>
                <select id="hero-province" name="province" class="w-full flex-1 rounded-xl border-0 bg-transparent px-4 py-3 text-base focus:ring-2 focus:ring-forest-600">
                    <option value="">Mọi miền Việt Nam</option>
                    @foreach ($provinces as $province)
                        <option value="{{ $province->slug }}">{{ $province->name }} ({{ $province->public_branches_count }})</option>
                    @endforeach
                </select>
                <button type="submit" class="btn btn-primary btn-lg">
                    <x-heroicon-m-magnifying-glass class="h-5 w-5" /> Khám phá điểm đến
                </button>
            </form>
        </div>
    </section>

    {{-- Discovery by region --}}
    <section class="container-campe py-20 sm:py-28" aria-labelledby="discover-title">
        <div class="grid gap-12 lg:grid-cols-12">
            <x-section-heading class="lg:col-span-5" id="discover-title" eyebrow="Điểm đến tiếp theo" title="Từ cao nguyên sương mù đến cồn cát lộng gió"
                lead="Chọn một tỉnh thành để xem tất cả điểm đến của Campe tại đó, các loại hình lưu trú và quầy cà phê." />
            <div class="grid gap-8 lg:col-span-7">
                @forelse ($provinces->groupBy(fn ($p) => $p->region->value) as $region => $items)
                    <div>
                        <h3 class="text-sm font-semibold text-forest-900/60">{{ \App\Enums\Geography\Region::from($region)->getLabel() }}</h3>
                        <ul class="mt-3 flex flex-wrap gap-2">
                            @foreach ($items as $province)
                                <li><a href="{{ route('destinations.province', $province) }}" class="chip"><x-heroicon-m-map-pin class="h-4 w-4 text-ember-500" />{{ $province->name }} <span class="text-forest-900/50">{{ $province->public_branches_count }}</span></a></li>
                            @endforeach
                        </ul>
                    </div>
                @empty
                    <x-empty-state title="Các điểm đến mới đang được cập nhật">Chúng tôi đang chuẩn bị những địa điểm Campe đầu tiên. Hãy quay lại sớm nhé.</x-empty-state>
                @endforelse
            </div>
        </div>
    </section>

    {{-- Featured destinations --}}
    @if ($featured->isNotEmpty())
        <section class="container-campe pb-20 sm:pb-28" aria-labelledby="featured-title">
            <div class="flex flex-wrap items-end justify-between gap-6">
                <x-section-heading id="featured-title" eyebrow="Điểm đến nổi bật" title="Những nơi chúng tôi luôn muốn quay lại" />
                <a href="{{ route('destinations.index') }}" class="btn btn-secondary">Tất cả điểm đến <x-heroicon-m-arrow-right class="h-4 w-4" /></a>
            </div>
            <div class="mt-12 grid gap-5 lg:grid-cols-3 lg:grid-rows-2">
                @foreach ($featured as $i => $branch)
                    <x-branch-card :branch="$branch" :size="$i === 0 ? 'lg' : 'md'" @class(['lg:col-span-2 lg:row-span-2' => $i === 0, 'lg:col-span-1' => $i > 0, 'lg:hidden' => $i === 3]) />
                @endforeach
            </div>
        </section>
    @endif

    {{-- Signature experiences (brand content) --}}
    <section class="bg-ivory-100 py-20 sm:py-28" aria-labelledby="experiences-title">
        <div class="container-campe">
            <x-section-heading align="center" id="experiences-title" eyebrow="Nhịp điệu Campe" title="Những ngày đong đầy bên tách cà phê và lửa trại"
                lead="Mỗi điểm đến là khác biệt, nhưng nhịp sống thì như nhau. Tiện ích khác nhau tùy theo chi nhánh — trang thông tin của mỗi điểm đến sẽ liệt kê chính xác những gì họ cung cấp." />
            <ul class="mt-14 grid gap-px overflow-hidden rounded-(--radius-card) border border-forest-900/8 bg-forest-900/8 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ([
                    ['heroicon-o-sun', 'Cà phê bình minh', 'Robusta pha phin hoặc Pour-over chậm rãi khi thung lũng vừa thức giấc.'],
                    ['heroicon-o-fire', 'Buổi tối bên lửa trại', 'Bếp lửa ấm cúng, bắp nướng thơm lừng và những câu chuyện kéo dài muộn màng.'],
                    ['heroicon-o-star', 'Đêm trời sao', 'Tách biệt khỏi ánh đèn thành phố, Dải Ngân Hà là nhà trang trí tuyệt vời nhất.'],
                    ['heroicon-o-map', 'Đường mòn từ cửa lều', 'Bước thẳng từ lều của bạn vào những cánh rừng, đồi chè hoặc cồn cát.'],
                ] as [$icon, $title, $text])
                    <li class="bg-ivory-50 p-8">
                        <x-dynamic-component :component="$icon" class="h-7 w-7 text-ember-500" />
                        <h3 class="mt-5 font-display text-xl">{{ $title }}</h3>
                        <p class="mt-2 text-sm leading-relaxed text-forest-900/70">{{ $text }}</p>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>

    {{-- Stays --}}
    @if ($stays->isNotEmpty())
        <section id="stays" class="container-campe py-20 sm:py-28" aria-labelledby="stays-title">
            <x-section-heading id="stays-title" eyebrow="Ngủ ngoài trời, thật thoải mái" title="Lều, nhà gỗ và nhà vòm"
                lead="Mang theo lều của riêng bạn hoặc để chúng tôi chuẩn bị sẵn sự tiện nghi cho bạn. Giá hiển thị là mức giá khởi điểm mỗi đêm tại điểm đến tương ứng." />
            <ul class="mt-12 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($stays as $stay)
                    <li class="card flex flex-col overflow-hidden">
                        <div class="aspect-[4/3] overflow-hidden">
                            @if ($stay->cover_image_path)
                                <img src="{{ Storage::disk('public')->url($stay->cover_image_path) }}" alt="{{ $stay->name }}" loading="lazy" class="h-full w-full object-cover">
                            @else
                                <x-art.landscape :seed="$stay->id + 40" :mood="\App\Support\Artwork::moodFor(null, $stay->id)" />
                            @endif
                        </div>
                        <div class="flex flex-1 flex-col p-5">
                            <p class="text-xs font-semibold tracking-wide text-ember-600 uppercase">{{ $stay->kind->getLabel() }}</p>
                            <h3 class="mt-1 font-display text-xl">{{ $stay->name }}</h3>
                            <p class="mt-1 text-sm text-forest-900/60">{{ $stay->branch->name }} · tối đa {{ $stay->max_guests }} khách</p>
                            <p class="mt-auto pt-4 text-sm">Từ <span class="font-semibold">{{ format_money($stay->base_price) }}</span> / đêm</p>
                            <a href="{{ route('branches.rooms', $stay->branch) }}#stay-{{ $stay->slug }}" class="btn btn-secondary btn-sm mt-4 self-start">Kiểm tra ngày trống</a>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- Coffee & ordering --}}
    @if ($drinks->isNotEmpty())
        <section class="relative overflow-hidden bg-forest-900 py-20 text-ivory-50 sm:py-28" aria-labelledby="coffee-title">
            <div class="container-campe grid gap-14 lg:grid-cols-12">
                <div class="lg:col-span-5">
                    <x-section-heading :dark="true" id="coffee-title" eyebrow="Quầy cà phê" title="Đặt trước. Nhận đồ uống bên ngọn lửa."
                        lead="Mỗi cơ sở Campe đều vận hành một quầy cà phê chất lượng. Đặt món qua điện thoại và nhận tại quầy — tại một số điểm đến, chúng tôi sẽ mang đến tận lều cho bạn." />
                    <a href="{{ route('destinations.index') }}" class="btn btn-accent mt-8">Chọn điểm đến của bạn</a>
                </div>
                <ul class="grid gap-3 sm:grid-cols-2 lg:col-span-7">
                    @foreach ($drinks as $drink)
                        <li class="flex items-start justify-between gap-4 rounded-xl border border-ivory-50/10 bg-ivory-50/5 p-5">
                            <div>
                                <p class="text-xs text-ember-300">{{ $drink->category?->name }}</p>
                                <h3 class="mt-1 font-display text-lg">{{ $drink->name }}</h3>
                                @if ($drink->description)<p class="mt-1 line-clamp-2 text-sm text-ivory-100/65">{{ $drink->description }}</p>@endif
                            </div>
                            @if ($v = $drink->variants->first())
                                <p class="shrink-0 text-sm font-semibold">{{ format_money($v->price) }}</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    {{-- Brand story --}}
    <section id="story" class="container-campe py-20 sm:py-28" aria-labelledby="story-title">
        <div class="grid items-center gap-12 lg:grid-cols-2">
            <div class="aspect-[5/4] overflow-hidden rounded-(--radius-card)">
                <x-art.landscape :seed="19" mood="dusk" />
            </div>
            <div>
                <x-section-heading id="story-title" eyebrow="Câu chuyện của chúng tôi" title="Trải nghiệm hiếu khách theo phong cách ngoài trời" />
                <div class="prose-campe mt-6 text-lg">
                    <p>Campe bắt đầu từ một ý tưởng đơn giản: những buổi sáng tuyệt vời nhất diễn ra ở ngoài trời, và chúng bắt đầu bằng một ly cà phê ngon. Chúng tôi tìm kiếm những mảnh đất có tầm nhìn đáng để thức dậy, giữ tác động đến môi trường ở mức tối thiểu, và khiến cho những nhu cầu thiết yếu — giường ấm, nước nóng, đồ ăn thức uống chân thực — trở nên thật nhẹ nhàng.</p>
                    <p>Mỗi điểm đến được vận hành bởi một đội ngũ địa phương am hiểu về các đường mòn, thời tiết và góc ngắm bình minh đẹp nhất. Hãy đến cho một đêm; bạn sẽ muốn ở lại cho những ngày tiếp theo.</p>
                </div>
            </div>
        </div>
    </section>

    {{-- Reviews: only genuine, moderated reviews from completed stays --}}
    @if ($reviews->isNotEmpty())
        <section class="bg-ivory-100 py-20 sm:py-28" aria-labelledby="reviews-title">
            <div class="container-campe">
                <x-section-heading id="reviews-title" eyebrow="Từ khách hàng của chúng tôi" title="Trải nghiệm thực tế qua lời kể của khách" />
                <ul class="mt-12 grid gap-5 md:grid-cols-3">
                    @foreach ($reviews as $review)
                        <li class="card p-6">
                            <p class="text-ember-500" aria-label="{{ $review->rating }} trên 5 sao">{{ str_repeat('★', $review->rating) }}<span class="text-forest-900/20">{{ str_repeat('★', 5 - $review->rating) }}</span></p>
                            @if ($review->title)<h3 class="mt-3 font-display text-lg">{{ $review->title }}</h3>@endif
                            <p class="mt-2 text-sm leading-relaxed text-forest-900/75">{{ \Illuminate\Support\Str::limit($review->body, 260) }}</p>
                            <p class="mt-4 text-xs text-forest-900/55">{{ $review->user->name }} · <a href="{{ route('branches.show', $review->branch) }}" class="underline">{{ $review->branch->name }}</a></p>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    {{-- Closing CTA --}}
    <section class="container-campe pt-20 sm:pt-28">
        <div class="relative overflow-hidden rounded-[1.5rem] bg-forest-800 px-6 py-16 text-center text-ivory-50 sm:px-16">
            <div class="absolute inset-0 -z-0 opacity-25"><x-art.landscape :seed="31" mood="mist" :tent="false" /></div>
            <div class="relative">
                <h2 class="text-display-md">Khu cắm trại của bạn đang chờ.</h2>
                <p class="mx-auto mt-4 max-w-xl text-ivory-100/80">Khám phá điểm đến dưới góc nhìn 3D, chọn chiếc lều hoặc nhà gỗ yêu thích, và chúng tôi sẽ chuẩn bị sẵn cà phê.</p>
                <div class="mt-8 flex flex-wrap justify-center gap-3">
                    <a href="{{ route('destinations.index') }}" class="btn btn-accent btn-lg">Tìm chỗ ở</a>
                    @guest<a href="{{ route('register') }}" class="btn btn-light btn-lg">Tạo tài khoản</a>@endguest
                </div>
            </div>
        </div>
    </section>
</x-layouts.app>
