<x-filament-widgets::widget>
    <x-filament::section heading="Branch performance" :description="'Last 30 days · '.$range->label()">
        @if ($rows->isEmpty())
            <p class="text-sm text-gray-500">No branches yet.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-left text-gray-500 dark:border-white/10">
                            <th class="py-2 pe-4 font-medium">Branch</th>
                            <th class="py-2 pe-4 text-right font-medium">Reservations</th>
                            <th class="py-2 pe-4 text-right font-medium">Room sales</th>
                            <th class="py-2 pe-4 text-right font-medium">Orders</th>
                            <th class="py-2 pe-4 text-right font-medium">Drink sales</th>
                            <th class="py-2 text-right font-medium">Recognized revenue</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr class="border-b border-gray-100 last:border-0 dark:border-white/5">
                                <td class="py-2 pe-4">
                                    <span class="font-medium">{{ $row['branch']->name }}</span>
                                    <x-filament::badge :color="$row['branch']->status->getColor()" size="sm" class="ms-2 inline-flex">{{ $row['branch']->status->getLabel() }}</x-filament::badge>
                                </td>
                                <td class="py-2 pe-4 text-right tabular-nums">{{ number_format($row['reservations']) }}</td>
                                <td class="py-2 pe-4 text-right tabular-nums">{{ $row['room_sales']->format() }}</td>
                                <td class="py-2 pe-4 text-right tabular-nums">{{ number_format($row['orders']) }}</td>
                                <td class="py-2 pe-4 text-right tabular-nums">{{ $row['order_sales']->format() }}</td>
                                <td class="py-2 text-right font-medium tabular-nums">{{ $row['revenue']->format() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
