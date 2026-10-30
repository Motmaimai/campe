<x-filament-widgets::widget>
    <x-filament::section heading="Branch performance" :description="'Last 30 days · '.$range->label()">
        @if ($rows->isEmpty())
            <p class="campe-muted">No branches yet.</p>
        @else
            <div class="campe-scroll">
                <table class="campe-table">
                    <thead>
                        <tr><th>Branch</th><th class="num">Reservations</th><th class="num">Room sales</th><th class="num">Orders</th><th class="num">Drink sales</th><th class="num">Recognized revenue</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <td><span class="strong">{{ $row['branch']->name }}</span>
                                    <x-filament::badge :color="$row['branch']->status->getColor()" size="sm" style="display:inline-flex;margin-inline-start:.5rem">{{ $row['branch']->status->getLabel() }}</x-filament::badge></td>
                                <td class="num">{{ number_format($row['reservations']) }}</td>
                                <td class="num">{{ $row['room_sales']->format() }}</td>
                                <td class="num">{{ number_format($row['orders']) }}</td>
                                <td class="num">{{ $row['order_sales']->format() }}</td>
                                <td class="num strong">{{ $row['revenue']->format() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
