<x-filament-panels::page>
    @php
        $trend = collect($metrics['trend']);
        $peak = $trend->sortByDesc('views')->first();
        $maxViews = max(1, $peak['views'] ?? 0);
        $number = fn ($value) => number_format($value, 0, ',', '.');
        $percent = fn ($value, $base) => $base ? number_format(100 * $value / $base, 1, ',', '.').'%' : '—';
    @endphp

    <div class="campe-analytics">
        <x-filament::section heading="Phạm vi báo cáo" icon="heroicon-o-adjustments-horizontal" compact>
            <x-slot name="afterHeader">
                <x-filament::button wire:click="$refresh" color="gray" icon="heroicon-o-arrow-path">Tải lại</x-filament::button>
            </x-slot>
            <div class="campe-report-filters campe-report-filters-analytics">
                <div class="campe-report-field">
                    <label for="analytics-branch">Chi nhánh</label>
                    <x-filament.branch-picker id="analytics-branch" :options="$branches" model="branchId" :value="$branchId" allow-empty empty-label="Tất cả chi nhánh được phép xem" />
                </div>
                <div class="campe-report-field">
                    <label for="analytics-period">Kỳ báo cáo</label>
                        <x-filament::input.wrapper><x-filament::input.select id="analytics-period" wire:model.live.number="days">
                            @foreach ([1 => 'Hôm nay', 7 => '7 ngày', 30 => '30 ngày', 90 => '90 ngày'] as $period => $name)
                                <option value="{{ $period }}">{{ $name }}</option>
                            @endforeach
                        </x-filament::input.select></x-filament::input.wrapper>
                </div>
            </div>
            <div class="campe-report-meta">
                <p wire:loading.remove>{{ $range->from->format('d/m/Y') }} – {{ $range->to->format('d/m/Y') }} · Chỉ tính các phiên đã đồng ý</p>
                <p wire:loading.remove>{{ $number($metrics['sessions']) }} phiên trong kỳ</p>
                <p wire:loading role="status">Đang cập nhật báo cáo…</p>
            </div>
        </x-filament::section>

        <x-filament::section heading="Tổng quan" icon="heroicon-o-chart-bar">
            <dl class="campe-analytics-kpis">
                @foreach ([
                    ['Lượt xem', $number($metrics['views']), null],
                    ['Phiên truy cập', $number($metrics['sessions']), null],
                    ['Phiên tương tác', $number($metrics['engaged']), $metrics['sessions'] ? $percent($metrics['engaged'], $metrics['sessions']).' trên tổng số phiên' : null],
                    ['Đặt chỗ đã xác nhận', $number($metrics['confirmed']), $metrics['sessions'] ? $percent($metrics['convertedSessions'], $metrics['sessions']).' phiên có xác nhận' : null],
                    ['Thực thu ròng quy thuộc', $metrics['revenue']->format(), null],
                ] as [$label, $value, $hint])
                    <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd>@if ($hint)<small>{{ $hint }}</small>@endif</div>
                @endforeach
            </dl>
        </x-filament::section>

        <div class="campe-analytics-columns">
            <x-filament::section heading="Lưu lượng theo ngày" icon="heroicon-o-chart-bar">
                <p class="campe-muted">{{ $number($metrics['activeNow']) }} phiên hoạt động trong 5 phút · {{ $number($metrics['viewsNow']) }} lượt xem trong 30 phút gần đây</p>
                @if ($peak['views'] ?? 0)
                    <p class="campe-analytics-insight">Ngày có nhiều lượt xem nhất <strong>{{ date('d/m', strtotime($peak['date'])) }}</strong> · {{ $number($peak['views']) }} lượt xem</p>
                    <div class="campe-scroll" tabindex="0" aria-label="Biểu đồ lượt xem theo ngày">
                        <div class="campe-analytics-trend" style="--days: {{ $trend->count() }}" aria-hidden="true">
                            @foreach ($trend as $row)
                                <span class="campe-analytics-column" title="{{ $row['date'] }} · {{ $number($row['views']) }} lượt xem">
                                    <span style="--share: {{ ($row['views'] / $maxViews) * 100 }}%"></span>
                                </span>
                            @endforeach
                        </div>
                    </div>
                    <div class="campe-analytics-axis"><span>{{ $range->from->format('d/m') }}</span><span>{{ $range->to->format('d/m') }}</span></div>
                @else
                    <p class="campe-analytics-insight">Chưa có lượt xem được ghi nhận trong kỳ.</p>
                @endif
                <details class="campe-analytics-details">
                    <summary>Xem số liệu từng ngày</summary>
                    <div class="campe-scroll"><table class="campe-table">
                        <thead><tr><th scope="col">Ngày</th><th scope="col" class="num">Lượt xem</th><th scope="col" class="num">Phiên có lượt xem</th></tr></thead>
                        <tbody>
                            @foreach ($trend as $row)
                                <tr><td>{{ $row['date'] }}</td><td class="num">{{ $number($row['views']) }}</td><td class="num">{{ $number($row['sessions']) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table></div>
                </details>
            </x-filament::section>
            <x-filament::section heading="Chuyển đổi đặt chỗ" icon="heroicon-o-funnel">
                <p class="campe-analytics-insight"><strong>{{ $percent($metrics['convertedSessions'], $metrics['sessions']) }}</strong> phiên có đặt chỗ được xác nhận trong kỳ</p>
                <ul class="campe-analytics-steps">
                    @foreach (['Có lượt xem' => $metrics['sessions'], 'Mở trang đặt chỗ' => $metrics['starts'], 'Gửi yêu cầu' => $metrics['submitted'], 'Có xác nhận' => $metrics['convertedSessions']] as $label => $value)
                        <li><div><span>{{ $label }}</span><strong>{{ $number($value) }} phiên</strong></div>
                            <meter min="0" max="{{ max(1, $metrics['sessions'], $metrics['starts'], $metrics['submitted'], $metrics['convertedSessions']) }}" value="{{ $value }}" aria-label="{{ $label }}"></meter>
                        </li>
                    @endforeach
                </ul>
                <dl class="campe-analytics-bookings">
                    @foreach (['Đặt chỗ đã tạo' => $metrics['created'], 'Có khoản thu' => $metrics['paid'], 'Đã trả phòng' => $metrics['stayed'], 'Đã hủy' => $metrics['cancelled']] as $label => $value)
                        <div><dt>{{ $label }}</dt><dd>{{ $number($value) }}</dd></div>
                    @endforeach
                </dl>
            </x-filament::section>
        </div>

        <x-filament::section heading="Chuyển đổi theo chi nhánh" icon="heroicon-o-building-storefront">
            <div class="campe-scroll"><table class="campe-table">
                <thead><tr><th scope="col">Chi nhánh</th><th scope="col" class="num">Phiên có lượt xem</th><th scope="col" class="num">Phiên có xác nhận</th><th scope="col" class="num">Tỷ lệ</th></tr></thead>
                <tbody>
                    @forelse (collect($metrics['branches'])->sortByDesc('sessions') as $row)
                        <tr><td>{{ $row['name'] }}</td><td class="num">{{ $number($row['sessions']) }}</td><td class="num">{{ $number($row['converted']) }}</td><td class="num">{{ $percent($row['converted'], $row['sessions']) }}</td></tr>
                    @empty
                        <tr><td colspan="4">Chưa có chi nhánh trong phạm vi này.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </x-filament::section>

        <x-filament::section heading="Nguồn truy cập và nội dung" icon="heroicon-o-globe-alt">
            <div class="campe-analytics-breakdowns">
                @foreach ([
                    ['Nguồn truy cập', $metrics['sources'], 'source', ['direct' => 'Trực tiếp', 'organic' => 'Tìm kiếm tự nhiên', 'social' => 'Mạng xã hội', 'referral' => 'Giới thiệu', 'paid_search' => 'Tìm kiếm trả phí', 'paid_social' => 'Mạng xã hội trả phí', 'email' => 'Email', 'other' => 'Khác']],
                    ['Thiết bị', $metrics['devices'], 'device', ['mobile' => 'Điện thoại', 'tablet' => 'Máy tính bảng', 'desktop' => 'Máy tính']],
                    ['Trang được xem nhiều', $metrics['pages'], 'path', []],
                    ['Chiến dịch', $metrics['campaigns'], 'campaign', []],
                    ['Hạng chỗ ở được quan tâm', $metrics['accommodations'], 'name', []],
                    ...((auth()->user()->isSuperAdmin() && $branchId === null) ? [['Trang đích', $metrics['landings'], 'landing', []]] : []),
                ] as [$heading, $rows, $key, $labels])
                    <section>
                        <h3>{{ $heading }}</h3>
                        <ul>
                            @forelse ($rows as $row)
                                <li class="campe-list-row"><span>{{ $labels[$row->{$key}] ?? $row->{$key} }}</span><strong>{{ $number($row->total) }}</strong></li>
                            @empty
                                <li class="campe-muted">Chưa có dữ liệu trong kỳ.</li>
                            @endforelse
                        </ul>
                    </section>
                @endforeach
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
