<x-filament-panels::page>
    <x-filament::section>
        <div class="campe-filters">
            <label>Từ ngày
                <x-filament::input.wrapper><x-filament::input type="date" wire:model.live="from" /></x-filament::input.wrapper>
            </label>
            <label>Đến ngày
                <x-filament::input.wrapper><x-filament::input type="date" wire:model.live="to" /></x-filament::input.wrapper>
            </label>
            <p class="campe-muted" wire:loading.remove>{{ $range->label() }} · {{ config('campe.display_timezone') }}</p>
            <x-filament::loading-indicator style="height:1.25rem;width:1.25rem" wire:loading />
        </div>
    </x-filament::section>

    <div class="campe-stat-grid">
        @foreach (['Đặt chỗ' => number_format($summary['reservations']), 'Đơn hàng' => number_format($summary['orders']), 'Doanh số' => $summary['gross_sales']->format(), 'Doanh thu ghi nhận' => $summary['recognized_revenue']->format()] as $label => $value)
            <x-filament::section>
                <p class="campe-muted" style="font-size:.875rem">{{ $label }}</p>
                <p class="campe-stat-value">{{ $value }}</p>
            </x-filament::section>
        @endforeach
    </div>

    <x-filament::section :heading="$isGlobal ? 'Theo chi nhánh' : 'Chi nhánh của bạn'"
        description="Doanh số: đặt chỗ và đơn hàng đã chốt được tạo trong kỳ. Doanh thu ghi nhận: tiền thu trong kỳ trừ khoản hoàn tiền trong kỳ.">
        <div class="campe-scroll">
            <table class="campe-table">
                <thead>
                    <tr><th>Chi nhánh</th><th class="num">Đặt chỗ</th><th class="num">Doanh số phòng</th><th class="num">Đơn hàng</th><th class="num">Doanh số đồ uống</th><th class="num">Doanh thu ghi nhận</th></tr>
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
                        <tr><td colspan="6" class="campe-muted">Không có chi nhánh trong phạm vi của bạn.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
