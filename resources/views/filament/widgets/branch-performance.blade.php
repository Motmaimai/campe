<x-filament-widgets::widget>
    <x-filament::section heading="Hiệu quả chi nhánh" :description="'30 ngày qua · '.$range->label()">
        @if ($rows->isEmpty())
            <p class="campe-muted">Chưa có chi nhánh.</p>
        @else
            <div class="campe-scroll">
                <table class="campe-table">
                    <thead>
                        <tr><th>Chi nhánh</th><th class="num">Đặt chỗ</th><th class="num">Doanh số phòng</th><th class="num">Đơn hàng</th><th class="num">Doanh số đồ uống</th><th class="num">Doanh thu ghi nhận</th></tr>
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
