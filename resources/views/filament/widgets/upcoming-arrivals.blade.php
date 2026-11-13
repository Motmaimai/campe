<x-filament-widgets::widget>
    <x-filament::section heading="Khách sắp đến">
        @forelse ($arrivals as $reservation)
            <div class="campe-list-row">
                <div style="min-width:0">
                    <p class="strong" style="font-size:.875rem">{{ $reservation->guest_name }} · {{ $reservation->accommodationType->name }} × {{ $reservation->quantity }}</p>
                    <p class="campe-muted">{{ $reservation->check_in->format('d/m') }} → {{ $reservation->check_out->format('d/m') }} · {{ $reservation->guests }} khách · {{ $reservation->code }}</p>
                </div>
                <x-filament::badge :color="$reservation->status->getColor()">{{ $reservation->status->getLabel() }}</x-filament::badge>
            </div>
        @empty
            <p class="campe-muted">Chưa có khách sắp đến.</p>
        @endforelse
    </x-filament::section>
</x-filament-widgets::widget>
