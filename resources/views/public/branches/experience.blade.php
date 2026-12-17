<x-layouts.app :title="__('Tham quan 3D').' · '.$branch->name" :description="__('Tham quan :name bằng mô hình 3D và tìm hiểu các điểm nổi bật tại cơ sở.', ['name' => $branch->name])" :canonical="route('branches.experience', $branch)" :noindex="(bool) $branch->seo_noindex" :og-image="$branch->seoImageUrl()">
    <section x-data="campeExperience(@js($sceneConfig))" class="relative flex h-[100svh] flex-col bg-forest-950 pt-(--site-header-h) text-ivory-50" aria-label="3D tour of {{ $branch->name }}">

        {{-- Top bar --}}
        <div class="relative z-20 flex flex-wrap items-center justify-between gap-3 border-b border-ivory-50/10 px-4 py-3 sm:px-6">
            <div class="flex min-w-0 items-center gap-3">
                <a href="{{ route('branches.show', $branch) }}" class="btn btn-sm border border-ivory-50/20 text-ivory-50 hover:bg-ivory-50/10"><x-heroicon-m-arrow-left class="h-4 w-4" /> Back</a>
                <div class="min-w-0">
                    <h1 class="truncate font-display text-lg sm:text-xl">{{ $branch->name }}</h1>
                    <p class="truncate text-xs text-ivory-100/60">{{ $branch->province->name }}</p>
                </div>
                @if ($scene->is_demonstration)
                    <span class="hidden rounded-full bg-ember-500/20 px-3 py-1 text-xs font-semibold text-ember-300 ring-1 ring-ember-400/40 sm:inline" title="This scene is an illustrative layout, not an exact model of the site.">Demonstration scene</span>
                @endif
            </div>
            <div class="flex items-center gap-2" role="group" aria-label="View">
                <button type="button" @click="view = '3d'" :aria-pressed="(view === '3d').toString()" :disabled="status === 'error'"
                        class="btn btn-sm" :class="view === '3d' ? 'bg-ivory-50 text-forest-900' : 'text-ivory-50 hover:bg-ivory-50/10'">3D</button>
                <button type="button" @click="view = 'map'" :aria-pressed="(view === 'map').toString()"
                        class="btn btn-sm" :class="view === 'map' ? 'bg-ivory-50 text-forest-900' : 'text-ivory-50 hover:bg-ivory-50/10'">Map &amp; photos</button>
            </div>
        </div>

        <div class="relative flex-1 overflow-hidden">
            {{-- 3D view --}}
            <div x-show="view === '3d'" class="absolute inset-0">
                <div x-ref="stage" class="absolute inset-0 cursor-grab active:cursor-grabbing"></div>

                {{-- Hotspot markers, positioned by the scene every frame --}}
                <div x-ref="overlay" class="pointer-events-none absolute inset-0 z-0 isolate overflow-hidden" x-show="status === 'ready'">
                    <template x-for="h in hotspots" :key="h.id">
                        <button type="button" :data-hotspot-id="h.id" @click="select(h.id)" :aria-label="h.label + ' (' + h.kindLabel + ')'"
                                class="group absolute top-0 left-0 flex items-center gap-1.5 rounded-full py-1 pr-3 pl-1 text-xs font-semibold shadow-lg ring-1 transition-colors will-change-transform"
                                :class="selectedId === h.id ? 'bg-ember-500 text-white ring-ember-300' : 'bg-ivory-50/95 text-forest-900 ring-forest-900/10 hover:bg-white'">
                            <span class="flex h-6 w-6 items-center justify-center rounded-full" :class="selectedId === h.id ? 'bg-white/20' : 'bg-forest-800 text-ivory-50'" aria-hidden="true" x-text="h.kind === 'coffee' ? '☕' : (h.kind === 'accommodation' ? '⛺' : (h.kind === 'parking' ? 'P' : '•'))"></span>
                            <span class="max-w-[10rem] truncate" x-text="h.label"></span>
                        </button>
                    </template>
                </div>

                {{-- Loading / error --}}
                <div x-show="status === 'loading'" x-transition.opacity class="absolute inset-0 z-10 flex flex-col items-center justify-center gap-4 bg-forest-950" role="status">
                    <div class="h-1.5 w-56 overflow-hidden rounded-full bg-ivory-50/10"><div class="h-full bg-ember-400 transition-all" :style="`width: ${Math.max(progress, 8)}%`"></div></div>
                    <p class="text-sm text-ivory-100/70">Setting up camp… <span x-text="progress ? progress + '%' : ''"></span></p>
                </div>

                {{-- Hotspot list --}}
                <div class="absolute top-4 left-4 z-10 w-72 max-w-[calc(100%-2rem)]">
                    <button type="button" @click="listOpen = !listOpen" :aria-expanded="listOpen.toString()" aria-controls="hotspot-list"
                            class="btn btn-sm bg-forest-950/80 text-ivory-50 ring-1 ring-ivory-50/15 backdrop-blur hover:bg-forest-950">
                        <x-heroicon-m-list-bullet class="h-4 w-4" /> Places <span class="text-ivory-100/60" x-text="hotspots.length"></span>
                    </button>
                    <div id="hotspot-list" x-show="listOpen" x-transition class="mt-2 max-h-[60vh] overflow-y-auto rounded-2xl bg-forest-950/85 p-2 ring-1 ring-ivory-50/10 backdrop-blur">
                        <template x-for="[group, items] in groups" :key="group">
                            <div class="py-1">
                                <p class="px-3 pt-2 pb-1 text-[0.65rem] font-semibold tracking-[0.16em] text-ember-300 uppercase" x-text="group"></p>
                                <template x-for="h in items" :key="h.id">
                                    <button type="button" @click="select(h.id)" class="block w-full rounded-xl px-3 py-2 text-left text-sm hover:bg-ivory-50/10" :class="selectedId === h.id && 'bg-ivory-50/15'" x-text="h.label"></button>
                                </template>
                            </div>
                        </template>
                    </div>
                </div>

                {{-- Info panel --}}
                <div x-show="selected" x-cloak x-transition
                     class="absolute inset-x-3 bottom-20 z-10 rounded-2xl bg-ivory-50 p-5 text-forest-950 shadow-(--shadow-lift) sm:inset-x-auto sm:top-4 sm:right-4 sm:bottom-auto sm:w-96"
                     role="dialog" aria-modal="false" :aria-label="selected?.label">
                    <template x-if="selected">
                        <div>
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="eyebrow" x-text="selected.kindLabel"></p>
                                    <h2 class="mt-1 font-display text-2xl" x-text="selected.label"></h2>
                                </div>
                                <button type="button" @click="clear()" class="rounded-full p-1.5 hover:bg-forest-900/5" aria-label="Close details"><x-heroicon-m-x-mark class="h-5 w-5" /></button>
                            </div>
                            <p class="mt-3 text-sm leading-relaxed text-forest-900/75" x-show="selected.description" x-text="selected.description"></p>
                            <template x-if="selected.accommodation">
                                <div class="mt-4 rounded-xl bg-forest-50 p-4 text-sm">
                                    <p class="font-semibold" x-text="selected.accommodation.name"></p>
                                    <p class="mt-1 text-forest-900/70"><span x-text="selected.accommodation.kind"></span> · up to <span x-text="selected.accommodation.maxGuests"></span> guests · <span x-text="selected.accommodation.units"></span> units</p>
                                    <p class="mt-2">From <strong x-text="selected.accommodation.fromPrice"></strong> / night</p>
                                    @if ($branch->isBookable())
                                        <a :href="selected.accommodation.url" class="btn btn-primary btn-sm mt-4">Check availability &amp; book</a>
                                    @endif
                                </div>
                            </template>
                            <template x-if="selected.kind === 'coffee'">
                                @if ($branch->isOrderable())
                                    <a href="{{ route('branches.menu', $branch) }}" class="btn btn-accent btn-sm mt-4">See menu &amp; order</a>
                                @else
                                    <span></span>
                                @endif
                            </template>
                            <div class="mt-5 flex justify-between border-t border-forest-900/10 pt-3">
                                <button type="button" @click="step(-1)" class="btn btn-ghost btn-sm"><x-heroicon-m-chevron-left class="h-4 w-4" /> Previous</button>
                                <button type="button" @click="step(1)" class="btn btn-ghost btn-sm">Next <x-heroicon-m-chevron-right class="h-4 w-4" /></button>
                            </div>
                        </div>
                    </template>
                </div>

                {{-- Camera controls --}}
                <div class="absolute right-4 bottom-4 z-10 flex gap-2" role="group" aria-label="Camera">
                    <button type="button" @click="api?.zoom(0.75)" class="btn btn-sm bg-forest-950/80 text-ivory-50 ring-1 ring-ivory-50/15 hover:bg-forest-950" aria-label="Zoom in"><x-heroicon-m-plus class="h-4 w-4" /></button>
                    <button type="button" @click="api?.zoom(1.33)" class="btn btn-sm bg-forest-950/80 text-ivory-50 ring-1 ring-ivory-50/15 hover:bg-forest-950" aria-label="Zoom out"><x-heroicon-m-minus class="h-4 w-4" /></button>
                    <button type="button" @click="clear()" class="btn btn-sm bg-forest-950/80 text-ivory-50 ring-1 ring-ivory-50/15 hover:bg-forest-950"><x-heroicon-m-arrows-pointing-out class="h-4 w-4" /> Overview</button>
                </div>
                <p class="pointer-events-none absolute bottom-4 left-4 z-10 hidden text-xs text-ivory-100/60 md:block">Drag to orbit · scroll to zoom · right-drag to pan</p>
                @if ($scene->is_demonstration)
                    <p class="absolute bottom-16 left-4 z-10 rounded-lg bg-forest-950/80 px-3 py-2 text-xs text-ivory-100/80 sm:hidden">Demonstration scene — layout is illustrative.</p>
                @elseif ($scene->model_attribution)
                    <p class="absolute bottom-16 left-4 z-10 text-xs text-ivory-100/60">Model: {{ $scene->model_attribution }}</p>
                @endif
            </div>

            {{-- 2D fallback: always available; default when WebGL fails --}}
            <div x-show="view === 'map'" x-cloak class="absolute inset-0 overflow-y-auto bg-ivory-50 text-forest-950">
                <div class="container-campe py-8">
                    <template x-if="status === 'error'">
                        <p class="mb-6 rounded-xl border border-earth-400/40 bg-ivory-100 px-4 py-3 text-sm" role="alert">
                            The 3D view isn't available on this device<span x-show="errorKind === 'webgl'"> (WebGL is unsupported or disabled)</span>. Here's the map, photos and places instead.
                        </p>
                    </template>
                    <div class="grid gap-8 lg:grid-cols-2">
                        @if ($branch->latitude !== null)
                            <div x-data="campeMap({ markers: @js([['lat' => (float) $branch->latitude, 'lng' => (float) $branch->longitude, 'title' => $branch->name, 'subtitle' => $branch->address]]), zoom: 12 })" class="overflow-hidden rounded-(--radius-card) border border-forest-900/10">
                                <div x-ref="map" class="h-80 w-full bg-forest-50" role="region" aria-label="{{ __('Bản đồ :name', ['name' => $branch->name]) }}"></div>
                            </div>
                        @endif
                        <div>
                            <h2 class="font-display text-2xl">Places at {{ $branch->name }}</h2>
                            <ul class="mt-4 divide-y divide-forest-900/10">
                                @foreach ($scene->hotspots as $hotspot)
                                    <li class="py-3">
                                        <p class="text-xs font-semibold text-ember-600 uppercase">{{ $hotspot->kind->getLabel() }}</p>
                                        <p class="font-medium">{{ $hotspot->label }}</p>
                                        @if ($hotspot->description)<p class="text-sm text-forest-900/70">{{ $hotspot->description }}</p>@endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                    @if ($branch->images->isNotEmpty())
                        <ul class="mt-8 grid grid-cols-2 gap-3 md:grid-cols-4">
                            @foreach ($branch->images as $image)
                                <li><img src="{{ $image->url() }}" alt="{{ $image->alt_text }}" loading="lazy" class="aspect-[4/3] w-full rounded-xl object-cover"></li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        </div>
    </section>
</x-layouts.app>
