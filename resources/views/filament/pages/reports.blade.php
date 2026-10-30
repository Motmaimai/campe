<x-filament-panels::page>
    <x-filament::section>
        <div class="campe-filters">
            <label>From
                <x-filament::input.wrapper><x-filament::input type="date" wire:model.live="from" /></x-filament::input.wrapper>
            </label>
            <label>To
                <x-filament::input.wrapper><x-filament::input type="date" wire:model.live="to" /></x-filament::input.wrapper>
            </label>
            <p class="campe-muted" wire:loading.remove>{{ $range->label() }} · {{ config('campe.display_timezone') }}</p>
            <x-filament::loading-indicator style="height:1.25rem;width:1.25rem" wire:loading />
        </div>
    </x-filament::section>

    <div class="campe-stat-grid">
        @foreach (['Reservations' => number_format($summary['reservations']), 'Orders' => number_format($summary['orders']), 'Gross sales' => $summary['gross_sales']->format(), 'Recognized revenue' => $summary['recognized_revenue']->format()] as $label => $value)
            <x-filament::section>
                <p class="campe-muted" style="font-size:.875rem">{{ $label }}</p>
                <p class="campe-stat-value">{{ $value }}</p>
            </x-filament::section>
        @endforeach
    </div>

    <x-filament::section :heading="$isGlobal ? 'By branch' : 'Your branch'"
        description="Gross sales: committed reservations and orders created in the period. Recognized revenue: payments captured in the period minus refunds processed in the period.">
        <div class="campe-scroll">
            <table class="campe-table">
                <thead>
                    <tr><th>Branch</th><th class="num">Reservations</th><th class="num">Room sales</th><th class="num">Orders</th><th class="num">Drink sales</th><th class="num">Recognized revenue</th></tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td class="strong">{{ $row['branch']->name }}</td>
                            <td class="num">{{ number_format($row['reservations']) }}</td>
                            <td class="num">{{ $row['room_sales']->format() }}</td>
                            <td class="num">{{ number_format($row['orders']) }}</td>
                            <td class="num">{{ $row['order_sales']->format() }}</td>
                            <td class="num strong">{{ $row['revenue']->format() }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="campe-muted">No branches in your scope.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
