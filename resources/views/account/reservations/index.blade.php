<x-layouts.app title="My reservations" :noindex="true">
    <x-page-header eyebrow="Your account" title="Reservations" :back="route('account')" back-label="My trips" />
    <div class="container-campe">
        @forelse ($reservations as $reservation)
            <a href="{{ route('reservations.show', $reservation) }}" class="card mb-3 flex flex-wrap items-center justify-between gap-4 p-5 transition hover:shadow-(--shadow-lift)">
                <div>
                    <p class="font-semibold">{{ $reservation->branch->name }} <span class="text-sm font-normal text-forest-900/55">· {{ $reservation->code }}</span></p>
                    <p class="text-sm text-forest-900/65">{{ $reservation->accommodationType->name }} × {{ $reservation->quantity }} · {{ $reservation->check_in->format('d M Y') }} → {{ $reservation->check_out->format('d M Y') }}</p>
                </div>
                <div class="flex items-center gap-4"><span class="text-sm font-semibold">{{ format_money($reservation->total) }}</span><x-status-pill :status="$reservation->status" /></div>
            </a>
        @empty
            <x-empty-state title="No reservations yet" icon="heroicon-o-calendar-days"><a href="{{ route('destinations.index') }}" class="font-semibold text-forest-700 underline">Explore destinations</a></x-empty-state>
        @endforelse
        <div class="mt-6">{{ $reservations->links() }}</div>
    </div>
</x-layouts.app>
