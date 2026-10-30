<x-filament-widgets::widget>
    <x-filament::section heading="Upcoming arrivals">
        @forelse ($arrivals as $reservation)
            <div class="campe-list-row">
                <div style="min-width:0">
                    <p class="strong" style="font-size:.875rem">{{ $reservation->guest_name }} · {{ $reservation->accommodationType->name }} × {{ $reservation->quantity }}</p>
                    <p class="campe-muted">{{ $reservation->check_in->format('D d M') }} → {{ $reservation->check_out->format('D d M') }} · {{ $reservation->guests }} guests · {{ $reservation->code }}</p>
                </div>
                <x-filament::badge :color="$reservation->status->getColor()">{{ $reservation->status->getLabel() }}</x-filament::badge>
            </div>
        @empty
            <p class="campe-muted">No upcoming arrivals.</p>
        @endforelse
    </x-filament::section>
</x-filament-widgets::widget>
