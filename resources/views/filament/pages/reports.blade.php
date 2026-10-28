<x-filament-panels::page>
    <x-filament::section>
        <div class="flex flex-wrap items-end gap-4">
            <label class="grid gap-1 text-sm">
                <span class="font-medium">From</span>
                <x-filament::input.wrapper>
                    <x-filament::input type="date" wire:model.live="from" />
                </x-filament::input.wrapper>
            </label>
            <label class="grid gap-1 text-sm">
                <span class="font-medium">To</span>
                <x-filament::input.wrapper>
                    <x-filament::input type="date" wire:model.live="to" />
                </x-filament::input.wrapper>
            </label>
            <p class="text-sm text-gray-500" wire:loading.remove>{{ $range->label() }} · {{ config('campe.display_timezone') }}</p>
            <x-filament::loading-indicator class="h-5 w-5" wire:loading />
        </div>
    </x-filament::section>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ([
            'Reservations' => number_format($summary['reservations']),
            'Orders' => number_format($summary['orders']),
            'Gross sales' => $summary['gross_sales']->format(),
            'Recognized revenue' => $summary['recognized_revenue']->format(),
        ] as $label => $value)
            <x-filament::section>
                <p class="text-sm text-gray-500">{{ $label }}</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums">{{ $value }}</p>
            </x-filament::section>
        @endforeach
    </div>

    <x-filament::section :heading="$isGlobal ? 'By branch' : 'Your branch'"
        description="Gross sales: committed reservations and orders created in the period. Recognized revenue: payments captured in the period minus refunds processed in the period.">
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
                    @forelse ($rows as $row)
                        <tr class="border-b border-gray-100 last:border-0 dark:border-white/5">
                            <td class="py-2 pe-4 font-medium">{{ $row['branch']->name }}</td>
                            <td class="py-2 pe-4 text-right tabular-nums">{{ number_format($row['reservations']) }}</td>
                            <td class="py-2 pe-4 text-right tabular-nums">{{ $row['room_sales']->format() }}</td>
                            <td class="py-2 pe-4 text-right tabular-nums">{{ number_format($row['orders']) }}</td>
                            <td class="py-2 pe-4 text-right tabular-nums">{{ $row['order_sales']->format() }}</td>
                            <td class="py-2 text-right font-medium tabular-nums">{{ $row['revenue']->format() }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-6 text-center text-gray-500">No branches in your scope.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
