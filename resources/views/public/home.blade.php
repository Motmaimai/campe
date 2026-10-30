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
            <p class="eyebrow text-ember-300">Camping &amp; Coffee · Vietnam</p>
            <h1 id="hero-title" class="mt-4 max-w-4xl text-display-xl font-medium">Wake up in the pines. Brew the morning slow.</h1>
            <p class="mt-6 max-w-xl text-lg leading-relaxed text-ivory-100/85">
                Campe destinations pair quiet campsites, cabins and glamping tents with a serious coffee bar — in the highlands, valleys and coasts of Vietnam.
            </p>

            <form action="{{ route('destinations.index') }}" method="GET" class="mt-10 flex max-w-xl flex-col gap-3 rounded-2xl bg-ivory-50/95 p-2 text-forest-950 shadow-(--shadow-lift) sm:flex-row" role="search" aria-label="Find a destination">
                <label for="hero-province" class="sr-only">Province or city</label>
                <select id="hero-province" name="province" class="w-full flex-1 rounded-xl border-0 bg-transparent px-4 py-3 text-base focus:ring-2 focus:ring-forest-600">
                    <option value="">Anywhere in Vietnam</option>
                    @foreach ($provinces as $province)
                        <option value="{{ $province->slug }}">{{ $province->name }} ({{ $province->public_branches_count }})</option>
                    @endforeach
                </select>
                <button type="submit" class="btn btn-primary btn-lg">
                    <x-heroicon-m-magnifying-glass class="h-5 w-5" /> Explore destinations
                </button>
            </form>
        </div>
    </section>

    {{-- Discovery by region --}}
    <section class="container-campe py-20 sm:py-28" aria-labelledby="discover-title">
        <div class="grid gap-12 lg:grid-cols-12">
            <x-section-heading class="lg:col-span-5" id="discover-title" eyebrow="Where to next" title="From misty highlands to sea-breeze dunes"
                lead="Choose a province to see every Campe destination there, its stays and its coffee bar." />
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
                    <x-empty-state title="New destinations are on the way">We are preparing our first Campe locations. Check back soon.</x-empty-state>
                @endforelse
            </div>
        </div>
    </section>

    {{-- Featured destinations --}}
    @if ($featured->isNotEmpty())
        <section class="container-campe pb-20 sm:pb-28" aria-labelledby="featured-title">
            <div class="flex flex-wrap items-end justify-between gap-6">
                <x-section-heading id="featured-title" eyebrow="Featured destinations" title="Places we keep coming back to" />
                <a href="{{ route('destinations.index') }}" class="btn btn-secondary">All destinations <x-heroicon-m-arrow-right class="h-4 w-4" /></a>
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
            <x-section-heading align="center" id="experiences-title" eyebrow="The Campe rhythm" title="Days measured in cups and campfires"
                lead="Every destination is different, but the rhythm is the same. Facilities vary by branch — each destination page lists exactly what it offers." />
            <ul class="mt-14 grid gap-px overflow-hidden rounded-(--radius-card) border border-forest-900/8 bg-forest-900/8 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ([
                    ['heroicon-o-sun', 'Sunrise brew', 'Phin-dripped robusta or a slow pour-over while the valley wakes up.'],
                    ['heroicon-o-fire', 'Campfire evenings', 'Marked fire pits, grilled corn and stories that run late.'],
                    ['heroicon-o-star', 'Dark-sky nights', 'Away from city glow, the Milky Way does the decorating.'],
                    ['heroicon-o-map', 'Trails from your tent', 'Walk straight from your pitch into forests, tea hills or dunes.'],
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
            <x-section-heading id="stays-title" eyebrow="Sleep outside, comfortably" title="Tents, cabins and domes"
                lead="Bring your own tent or let us pitch the comfort for you. Prices shown are starting nightly rates at the listed destination." />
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
                            <p class="mt-1 text-sm text-forest-900/60">{{ $stay->branch->name }} · up to {{ $stay->max_guests }} guests</p>
                            <p class="mt-auto pt-4 text-sm">From <span class="font-semibold">{{ format_money($stay->base_price) }}</span> / night</p>
                            <a href="{{ route('branches.rooms', $stay->branch) }}#stay-{{ $stay->slug }}" class="btn btn-secondary btn-sm mt-4 self-start">Check dates</a>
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
                    <x-section-heading :dark="true" id="coffee-title" eyebrow="The coffee bar" title="Order ahead. Pick up by the fire."
                        lead="Every Campe runs a proper coffee bar. Order from your phone and collect at the counter — at some destinations we bring it to your tent." />
                    <a href="{{ route('destinations.index') }}" class="btn btn-accent mt-8">Choose your destination</a>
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
                <x-section-heading id="story-title" eyebrow="Our story" title="Hospitality, the outdoor way" />
                <div class="prose-campe mt-6 text-lg">
                    <p>Campe started with a simple idea: the best mornings happen outside, and they start with good coffee. We look for land with a view worth waking up to, keep our footprint light, and make the essentials — warm beds, hot showers, honest food and drink — feel effortless.</p>
                    <p>Each destination is run by a local team who knows the trails, the weather and the best spot for sunrise. Come for one night; you'll want to stay for the next.</p>
                </div>
            </div>
        </div>
    </section>

    {{-- Reviews: only genuine, moderated reviews from completed stays --}}
    @if ($reviews->isNotEmpty())
        <section class="bg-ivory-100 py-20 sm:py-28" aria-labelledby="reviews-title">
            <div class="container-campe">
                <x-section-heading id="reviews-title" eyebrow="From our guests" title="Verified stays, in their words" />
                <ul class="mt-12 grid gap-5 md:grid-cols-3">
                    @foreach ($reviews as $review)
                        <li class="card p-6">
                            <p class="text-ember-500" aria-label="{{ $review->rating }} out of 5 stars">{{ str_repeat('★', $review->rating) }}<span class="text-forest-900/20">{{ str_repeat('★', 5 - $review->rating) }}</span></p>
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
                <h2 class="text-display-md">Your campsite is waiting.</h2>
                <p class="mx-auto mt-4 max-w-xl text-ivory-100/80">Explore a destination in 3D, pick your tent or cabin, and we'll have the coffee ready.</p>
                <div class="mt-8 flex flex-wrap justify-center gap-3">
                    <a href="{{ route('destinations.index') }}" class="btn btn-accent btn-lg">Find a stay</a>
                    @guest<a href="{{ route('register') }}" class="btn btn-light btn-lg">Create an account</a>@endguest
                </div>
            </div>
        </div>
    </section>
</x-layouts.app>
