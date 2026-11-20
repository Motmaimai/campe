{{-- Interactive map of one branch (MapLibre, loaded on demand). --}}
@props(['branch'])
@if ($branch->latitude !== null)
                    <div x-data="campeMap({ markers: @js([['lat' => (float) $branch->latitude, 'lng' => (float) $branch->longitude, 'title' => $branch->name, 'subtitle' => $branch->address]]), zoom: 11 })"
                         class="h-full min-h-[22rem] overflow-hidden rounded-(--radius-card) border border-forest-900/10 bg-forest-50">
                        <div x-ref="map" class="h-full min-h-[22rem] w-full" role="region" aria-label="Bản đồ hiển thị {{ $branch->name }}"></div>
                    </div>
                @endif
