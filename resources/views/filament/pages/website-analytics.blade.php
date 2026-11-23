<x-filament-panels::page>
    <x-filament::section heading="Phạm vi đo lường" icon="heroicon-o-adjustments-horizontal">
        <div class="campe-filters">
            <label>Chi nhánh
                <x-filament::input.wrapper><x-filament::input.select wire:model.live="branchId">
                    <option value="">Tất cả trong phạm vi quyền</option>
                    @foreach ($branches as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                </x-filament::input.select></x-filament::input.wrapper>
            </label>
            <label>Kỳ báo cáo
                <x-filament::input.wrapper><x-filament::input.select wire:model.live.number="days">
                    @foreach ([1 => 'Hôm nay', 7 => '7 ngày', 30 => '30 ngày', 90 => '90 ngày'] as $days => $name)<option value="{{ $days }}">{{ $name }}</option>@endforeach
                </x-filament::input.select></x-filament::input.wrapper>
            </label>
            <x-filament::button wire:click="$refresh" color="gray" icon="heroicon-o-arrow-path">Tải lại</x-filament::button>
        </div>
        <p class="campe-muted" wire:loading role="status">Đang cập nhật báo cáo…</p>
        <p class="campe-muted" wire:loading.remove>{{ $range->from->format('d/m/Y') }} – {{ $range->to->format('d/m/Y') }} · Chỉ đo các phiên đã đồng ý.</p>
    </x-filament::section>

    <div class="campe-stat-grid">
        @foreach (['Lượt xem' => $metrics['views'], 'Phiên truy cập' => $metrics['sessions'], 'Phiên tương tác' => $metrics['engaged'], 'Booking đã xác nhận' => $metrics['confirmed'], 'Thực thu ròng quy thuộc' => $metrics['revenue']->format()] as $label => $value)
            <x-filament::section><div class="campe-muted">{{ $label }}</div><div class="campe-stat-value">{{ $value }}</div></x-filament::section>
        @endforeach
    </div>

    <x-filament::section heading="Hành trình đặt chỗ" icon="heroicon-o-funnel">
        <ul>
            @foreach (['Phiên có lượt xem' => $metrics['sessions'], 'Phiên mở trang đặt chỗ' => $metrics['starts'], 'Phiên gửi yêu cầu' => $metrics['submitted'], 'Phiên có booking được xác nhận trong kỳ' => $metrics['convertedSessions']] as $label => $value)
                <li class="campe-list-row"><span>{{ $label }}</span><strong>{{ $value }} phiên</strong></li>
            @endforeach
        </ul>
        <p>{{ $metrics['sessions'] ? round(100 * $metrics['convertedSessions'] / $metrics['sessions'], 1).'%' : '—' }} phiên có booking xác nhận · {{ $metrics['created'] }} booking tạo · {{ $metrics['paid'] }} booking có khoản thu · {{ $metrics['stayed'] }} đã trả phòng · {{ $metrics['cancelled'] }} booking hủy trong kỳ</p>
    </x-filament::section>

    <x-filament::section heading="Lưu lượng theo ngày" icon="heroicon-o-chart-bar">
        <p>{{ $metrics['activeNow'] }} phiên hoạt động trong 5 phút · {{ $metrics['viewsNow'] }} lượt xem trong 30 phút gần đây</p>
        <details>
            <summary style="cursor:pointer">Xem số liệu từng ngày</summary>
            <div class="campe-scroll"><table class="campe-table">
                <thead><tr><th>Ngày</th><th>Lượt xem</th><th>Phiên có lượt xem</th></tr></thead>
                <tbody>@foreach ($metrics['trend'] as $day)<tr><td>{{ $day['date'] }}</td><td>{{ $day['views'] }}</td><td>{{ $day['sessions'] }}</td></tr>@endforeach</tbody>
            </table></div>
        </details>
    </x-filament::section>

    <x-filament::section heading="Chuyển đổi theo chi nhánh" icon="heroicon-o-building-storefront">
        <div class="campe-scroll"><table class="campe-table">
            <thead><tr><th>Chi nhánh</th><th>Phiên có lượt xem</th><th>Phiên có xác nhận</th><th>Tỷ lệ</th></tr></thead>
            <tbody>@forelse ($metrics['branches'] as $row)
                <tr><td>{{ $row['name'] }}</td><td>{{ $row['sessions'] }}</td><td>{{ $row['converted'] }}</td><td>{{ $row['sessions'] ? round(100 * $row['converted'] / $row['sessions'], 1).'%' : '—' }}</td></tr>
            @empty<tr><td colspan="4">Chưa có chi nhánh trong phạm vi này.</td></tr>@endforelse</tbody>
        </table></div>
    </x-filament::section>

    <div class="campe-stat-grid">
        @foreach ([
            ['Nguồn truy cập', $metrics['sources'], 'source', ['direct' => 'Trực tiếp', 'organic' => 'Tìm kiếm tự nhiên', 'social' => 'Mạng xã hội', 'referral' => 'Giới thiệu', 'paid_search' => 'Tìm kiếm trả phí', 'paid_social' => 'Mạng xã hội trả phí', 'email' => 'Email', 'other' => 'Khác']],
            ['Thiết bị', $metrics['devices'], 'device', ['mobile' => 'Điện thoại', 'tablet' => 'Máy tính bảng', 'desktop' => 'Máy tính']],
            ['Chiến dịch', $metrics['campaigns'], 'campaign', []],
            ['Trang được xem nhiều', $metrics['pages'], 'path', []],
            ['Hạng chỗ ở được quan tâm', $metrics['accommodations'], 'name', []],
            ...((auth()->user()->isSuperAdmin() && $branchId === null) ? [['Trang đích', $metrics['landings'], 'landing', []]] : []),
        ] as [$heading, $rows, $key, $labels])
            <x-filament::section :heading="$heading">
                <ul>@forelse ($rows as $row)<li class="campe-list-row" style="overflow-wrap:anywhere"><span>{{ $labels[$row->{$key}] ?? $row->{$key} }}</span><strong>{{ $row->total }}</strong></li>
                @empty<li class="campe-muted">Chưa có dữ liệu trong kỳ.</li>@endforelse</ul>
            </x-filament::section>
        @endforeach
    </div>
</x-filament-panels::page>
