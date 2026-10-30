@php
    $title = $province ? "Camping & coffee in {$province->name}" : 'Destinations';
    $description = $province
        ? "Campe camping and coffee destinations in {$province->name}, Vietnam: tents, cabins, glamping and a specialty coffee bar."
        : 'Find a Campe camping and coffee destination anywhere in Vietnam. Filter by province, type of stay and facilities.';
@endphp
<x-layouts.app :title="$title" :description="$description" :canonical="$province ? route('destinations.province', $province) : route('destinations.index')">
    <section class="container-campe pt-32 pb-6">
        <nav aria-label="Breadcrumb" class="text-sm text-forest-900/60">
            <ol class="flex gap-2">
                <li><a href="{{ route('home') }}" class="hover:underline">Home</a></li>
                <li aria-hidden="true">/</li>
                <li @if (! $province) aria-current="page" @endif><a href="{{ route('destinations.index') }}" class="hover:underline">Destinations</a></li>
                @if ($province)
                    <li aria-hidden="true">/</li>
                    <li aria-current="page">{{ $province->name }}</li>
                @endif
            </ol>
        </nav>
        <h1 class="mt-4 text-display-lg">{{ $province ? $province->name : 'Find your Campe' }}</h1>
        <p class="mt-4 max-w-2xl text-lg text-forest-900/70">Pick a province, then filter by type of stay or facilities. Every destination page has photos, opening hours, accommodation and a 3D tour where available.</p>
    </section>
    <section class="container-campe">
        <livewire:discovery.destination-explorer :province="$province" />
    </section>
</x-layouts.app>
