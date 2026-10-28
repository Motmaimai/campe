<x-filament-widgets::widget>
    <x-filament::section heading="Upcoming arrivals">
        @forelse ($arrivals as $reservation)
            <div class="flex items-center justify-between gap-3 border-b border-gray-100 py-2 last:border-0 dark:border-white/5">
                <div class="min-w-0">
                    <p class="truncate text-sm font-medium">{{ $reservation->guest_name }} · {{ $reservation->accommodationType->name }} × {{ $reservation->quantity }}</p>
                    <p class="text-xs text-gray-500">{{ $reservation->check_in->format('D d M') }} → {{ $reservation->check_out->format('D d M') }} · {{ $reservation->guests }} guests · {{ $reservation->code }}</p>
                </div>
                <x-filament::badge :color="$reservation->status->getColor()">{{ $reservation->status->getLabel() }}</x-filament::badge>
            </div>
        @empty
            <p class="text-sm text-gray-500">No upcoming arrivals.</p>
        @endforelse
    </x-filament::section>
</x-filament-widgets::widget>
