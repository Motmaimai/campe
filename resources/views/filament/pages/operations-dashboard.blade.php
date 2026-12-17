@use(App\Enums\Handover\IncidentKind)
@use(App\Enums\Handover\IncidentStatus)
@use(App\Enums\Order\OrderStatus)
@use(App\Enums\Reservation\ReservationStatus)
@use(App\Filament\Resources\Reservations\ReservationResource)
@use(App\Filament\Pages\Dashboard)
@use(App\Support\InventoryNumber)
@use(Brick\Math\BigDecimal)

<x-filament-panels::page>
    <style>
        .ops-row { display:flex; flex-wrap:wrap; gap:.75rem; align-items:center; }
        .ops-controls { display:grid; gap:.85rem 1rem; grid-template-columns:repeat(2,minmax(0,1fr)); }
        .ops-field { display:grid; grid-template-rows:auto 1fr; gap:.375rem; min-width:0; }
        .ops-field > label { font-size:.875rem; font-weight:600; line-height:1.35; }
        .ops-field > .fi-input-wrp, .ops-field .campe-branch-trigger { min-height:2.875rem; }
        .ops-field .campe-branch-picker { width:100%; }
        .ops-branch-field { grid-column:1 / -1; }
        .ops-dates { grid-column:1 / -1; display:grid; gap:.75rem 1rem; grid-template-columns:repeat(2,minmax(0,1fr)); }
        .ops-report-meta { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:.4rem 1rem; margin-top:1rem; padding-top:.75rem; border-top:1px solid var(--gray-200); }
        .dark .ops-report-meta { border-color:var(--gray-700); }
        .ops-caption { line-height:1.5; }
        .ops-drink-tags { display:grid; gap:.65rem; margin:.75rem 0 1rem; padding:.75rem; border-radius:.625rem; background:color-mix(in srgb,currentColor 4%,transparent); }
        .ops-drink-tags > div { display:grid; grid-template-columns:7.5rem minmax(0,1fr); align-items:start; gap:.35rem .75rem; }
        .ops-drink-tags dt { padding-top:.15rem; font-size:.8125rem; font-weight:600; line-height:1.4; }
        .ops-drink-tags dd { display:flex; flex-wrap:wrap; align-items:center; gap:.375rem .5rem; min-width:0; margin:0; }
        @media (max-width:520px) { .ops-drink-tags > div { grid-template-columns:minmax(0,1fr); } }
        @media (min-width:768px) { .ops-controls { grid-template-columns:minmax(0,1.65fr) repeat(2,minmax(0,1fr)); } .ops-branch-field { grid-column:auto; } .ops-dates { max-width:32rem; } }
        @media (max-width:420px) { .ops-controls, .ops-dates { grid-template-columns:minmax(0,1fr); } }
        .ops-grid { display:grid;grid-template-columns:minmax(0,1fr);gap:1rem; }
        .ops-grid > * { min-width:0; }
        .ops-list { display:grid;gap:.5rem; }
        .ops-list li { display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.6rem;border-bottom:1px solid var(--gray-200);padding:.5rem 0; }
        .dark .ops-list li { border-color:var(--gray-700); }
        @media (min-width:1100px) { .ops-grid { grid-template-columns:repeat(2,minmax(0,1fr)); } }
    </style>

    <section class="campe-hero" aria-label="Lời chào">
        <div>
            <small>{{ $hero['date'] }} · {{ $hero['scope'] }}</small>
            <h2>{{ $hero['greeting'] }}, {{ $hero['name'] }}</h2>
            <p>{{ $arriving }} khách chờ nhận phòng · {{ $departing }} khách trả phòng · {{ $ordersOpen }} đơn đồ uống đang mở hôm nay.</p>
        </div>
        <nav aria-label="Lối tắt vận hành">
            <a class="campe-hero-primary" href="{{ $links['reservation'] }}"><x-filament::icon icon="heroicon-m-calendar-days" />Đặt chỗ</a>
            <a href="{{ $links['orders'] }}"><x-filament::icon icon="heroicon-m-shopping-bag" />Đơn hàng</a>
            @if ($hero['staff'])
                <a href="{{ $hero['staff'] }}"><x-filament::icon icon="heroicon-m-device-tablet" />Cổng nhân viên</a>
            @endif
            @if ($hero['reports'])
                <a href="{{ $hero['reports'] }}"><x-filament::icon icon="heroicon-m-chart-bar-square" />Báo cáo</a>
            @endif
        </nav>
    </section>

    <x-filament::section heading="Điều hành Campe" icon="heroicon-o-adjustments-horizontal">
        <x-slot name="afterHeader">
            <x-filament::button color="gray" icon="heroicon-o-arrow-path" wire:click="$refresh">Tải lại</x-filament::button>
        </x-slot>
        <div class="ops-controls">
            <div class="ops-field ops-branch-field">
                <label for="ops-branch">Chi nhánh</label>
                <x-filament.branch-picker id="ops-branch" :options="$options" model="branchId" :value="$branchId" allow-empty empty-label="Tất cả chi nhánh được phép xem" />
            </div>
            <div class="ops-field">
                <label for="ops-period">Kỳ báo cáo</label>
                    <x-filament::input.wrapper><x-filament::input.select id="ops-period" wire:model.live="period">
                        @foreach (['today' => 'Hôm nay', 'yesterday' => 'Hôm qua', '7' => '7 ngày', '30' => '30 ngày', 'month' => 'Tháng này', 'custom' => 'Tùy chỉnh'] as $id => $label)
                            <option value="{{ $id }}">{{ $label }}</option>
                        @endforeach
                    </x-filament::input.select></x-filament::input.wrapper>
            </div>
            <div class="ops-field">
                <label for="ops-area">Khu vực</label>
                    <x-filament::input.wrapper><x-filament::input.select id="ops-area" wire:model.live="area">
                        <option value="all">Tất cả</option>
                        @foreach (['Lưu trú', 'Đồ uống', 'Kho', 'Tài sản', 'Thanh toán'] as $label)<option value="{{ $label }}">{{ $label }}</option>@endforeach
                    </x-filament::input.select></x-filament::input.wrapper>
            </div>
            @if ($period === 'custom')
                <div class="ops-dates">
                    <div class="ops-field"><label for="ops-from">Từ ngày</label><x-filament::input.wrapper><x-filament::input id="ops-from" type="date" wire:model.live="from" /></x-filament::input.wrapper></div>
                    <div class="ops-field"><label for="ops-to">Đến ngày</label><x-filament::input.wrapper><x-filament::input id="ops-to" type="date" wire:model.live="to" /></x-filament::input.wrapper></div>
                </div>
            @endif
        </div>
        <div class="ops-report-meta" wire:loading.remove>
            <p class="ops-caption">Kỳ đang xem {{ $range->from->format('d/m/Y') }} – {{ $range->to->format('d/m/Y') }} · Cập nhật {{ $refreshedAt }}</p>
            <p class="ops-caption">{{ $ordersOpen }} đơn đang mở · {{ $guests }} khách lưu trú</p>
        </div>
        <p class="ops-caption" wire:loading role="status">Đang cập nhật số liệu…</p>
        @if ($period === 'custom' && ($from !== $range->from->toDateString() || $to !== $range->to->toDateString()))
            <p class="ops-caption">Chọn khoảng hợp lệ tối đa 366 ngày. Đang hiển thị kỳ 7 ngày.</p>
        @endif
    </x-filament::section>

    <div class="ops-cards">
        <a class="ops-card" href="#ops-alerts" @if ($branches->sum('alerts')) data-tone="alert" @endif><span class="ops-card-icon"><x-filament::icon icon="heroicon-o-bell-alert" /></span><span>Việc cần xử lý · hiện tại</span><strong>{{ $branches->sum('alerts') }}</strong></a>
        <a class="ops-card" href="{{ $links['orders'] }}" data-tone="ember"><span class="ops-card-icon"><x-filament::icon icon="heroicon-o-fire" /></span><span>Đơn đang mở · hiện tại</span><strong>{{ $ordersOpen }}</strong></a>
        <a class="ops-card" href="{{ $links['reservation'] }}"><span class="ops-card-icon"><x-filament::icon icon="heroicon-o-home-modern" /></span><span>Khách đang lưu trú</span><strong>{{ $guests }}</strong></a>
        <a class="ops-card" href="#ops-branches"><span class="ops-card-icon"><x-filament::icon icon="heroicon-o-moon" /></span><span>Lấp đầy theo đặt chỗ hôm nay</span><strong>{{ $units ? round(100 * $occupied / $units).'%' : '—' }}</strong><span>{{ $occupied }} đêm phòng đặt / {{ $units }} chỗ có thể bán</span></a>
        <a class="ops-card" href="#ops-finance" data-tone="ember"><span class="ops-card-icon"><x-filament::icon icon="heroicon-o-banknotes" /></span><span>Thực thu ròng · trong kỳ</span><strong>{{ $net->format() }}</strong></a>
    </div>

    <div class="ops-grid">
        <div id="ops-alerts">
            <x-filament::section heading="Ưu tiên xử lý" icon="heroicon-o-exclamation-triangle" description="Cảnh báo từ dữ liệu hiện tại, ưu tiên kho cạn và sự cố chưa xử lý.">
                <ul class="ops-list">
                    @forelse ($alerts as $alert)
                        <li>
                            <div><strong>{{ $alert['title'] }}</strong><p class="ops-caption">{{ $alert['branch']->name }} · {{ $alert['category'] }}</p></div>
                            <div class="ops-row">
                                <x-filament::badge :color="$alert['severity']">{{ $alert['count'] }}</x-filament::badge>
                                @php
                                    $id = $alert['branch']->id;
                                    $href = match ($alert['target']) {
                                        'orders' => route('staff.orders', ['branch' => $id, 'tab' => 'open']),
                                        'reservation', 'assets' => route('staff.reservations', ['branch' => $id]),
                                        'stock' => $links['stock'].'?branch='.$id,
                                        default => $links[$alert['target']].'?'.http_build_query(['filters' => ['branch_id' => ['value' => $id]]]),
                                    };
                                @endphp
                                <x-filament::link :href="$href">Mở xử lý</x-filament::link>
                            </div>
                        </li>
                    @empty
                        <li class="ops-caption">Chưa ghi nhận cảnh báo theo phạm vi đang xem.</li>
                    @endforelse
                </ul>
            </x-filament::section>
        </div>
        <div id="ops-branches">
            <x-filament::section heading="Tình trạng chi nhánh" icon="heroicon-o-building-storefront" description="Xếp theo số việc ưu tiên cao, rồi theo tổng cảnh báo.">
                <div class="campe-scroll"><table class="campe-table">
                    <thead><tr><th>Chi nhánh</th><th>Thực thu ròng</th><th>Đơn trong kỳ</th><th>Khách tại chỗ</th><th>Lấp đầy hôm nay</th><th>Cảnh báo</th></tr></thead>
                    <tbody>
                        @forelse ($branches as $row)
                            <tr><td><x-filament::link :href="Dashboard::getUrl(['branch' => $row['branch']->id])">{{ $row['branch']->name }}</x-filament::link><div class="ops-caption">{{ $row['branch']->status->getLabel() }}</div></td><td>{{ $row['cash']->format() }}</td><td>{{ $row['orders'] }}</td><td>{{ $row['guests'] }}</td><td>{{ $row['units'] ? round(100 * $row['occupied'] / $row['units']).'%' : 'Chưa có chỗ bán' }}</td><td><x-filament::badge :color="$row['critical'] ? 'danger' : ($row['alerts'] ? 'warning' : 'gray')">{{ $row['alerts'] ?: 'Không có cảnh báo' }}</x-filament::badge></td></tr>
                        @empty
                            <tr><td colspan="6">Chưa có chi nhánh trong phạm vi này.</td></tr>
                        @endforelse
                    </tbody>
                </table></div>
            </x-filament::section>
        </div>
    </div>

    @if (in_array($area, ['all', 'Lưu trú', 'Đồ uống'], true))
        <x-filament::section heading="Nhịp đặt chỗ và đơn hàng" icon="heroicon-o-chart-bar">
            <p class="ops-caption">{{ $orderStates->sum() }} đơn mới · {{ $bookingStates->sum() }} đặt chỗ mới trong kỳ. <span class="ops-legend" style="--legend: var(--primary-600)">Đơn hàng</span> · <span class="ops-legend" style="--legend: var(--campe-ember)">Đặt chỗ</span></p>
            @php $max = max(1, $trend->max('orders') ?? 0, $trend->max('bookings') ?? 0); @endphp
            <div class="ops-chart" role="img" aria-label="Số đơn và đặt chỗ tạo theo ngày">
                @foreach ($trend as $day)
                    <div title="{{ $day['day'] }} · {{ $day['orders'] }} đơn · {{ $day['bookings'] }} đặt chỗ">
                        <span class="ops-orders" style="height:{{ 100 * $day['orders'] / $max }}%"></span>
                        <span class="ops-bookings" style="height:{{ 100 * $day['bookings'] / $max }}%"></span>
                    </div>
                @endforeach
            </div>
            <details><summary class="ops-caption">Xem số liệu từng ngày</summary><div class="campe-scroll"><table class="campe-table">
                <thead><tr><th>Ngày</th><th>Đơn mới</th><th>Đặt chỗ mới</th></tr></thead>
                <tbody>@foreach ($trend as $day)<tr><td>{{ $day['day'] }}</td><td>{{ $day['orders'] }}</td><td>{{ $day['bookings'] }}</td></tr>@endforeach</tbody>
            </table></div></details>
        </x-filament::section>
    @endif

    <div class="ops-grid">
        @if (in_array($area, ['all', 'Lưu trú'], true))
            <x-filament::section heading="Lưu trú và chỗ ở" icon="heroicon-o-home-modern">
                <p class="ops-caption">{{ $arriving }} chờ nhận hôm nay · {{ $departing }} đang ở đến hạn trả hôm nay · {{ $branches->sum('maintenance') }} chỗ bảo trì</p>
                <p>{{ $roomNights }} đêm phòng trong kỳ · {{ $bookingStates->get(ReservationStatus::Cancelled->value, 0) }} đặt chỗ tạo trong kỳ đã hủy</p>
                @if ($assigned->isNotEmpty())
                    <details><summary>Phòng và lều có khách đã nhận</summary>
                        <ul class="ops-list">@foreach ($assigned as $unit)<li><span>{{ $unit->name }} · {{ $options[$unit->branch_id] }}</span><x-filament::link :href="ReservationResource::getUrl('view', ['record' => $unit->code])">{{ $unit->code }}</x-filament::link></li>@endforeach</ul>
                    </details>
                @endif
                <div class="campe-scroll"><table class="campe-table">
                    <thead><tr><th>Hạng chỗ ở</th><th>Đặt chỗ</th><th>Đêm phòng</th><th>Giá trị đêm phòng</th></tr></thead>
                    <tbody>@forelse ($roomRanking as $row)<tr><td>{{ $row->name }}<div class="ops-caption">{{ $options[$row->branch_id] }}</div></td><td>{{ $row->bookings }}</td><td>{{ $row->nights }}</td><td>{{ InventoryNumber::vnd($row->value) }}</td></tr>@empty<tr><td colspan="4">Chưa có đêm phòng phù hợp trong kỳ.</td></tr>@endforelse</tbody>
                </table></div>
                <x-filament::link :href="$links['reservation']">Mở đặt chỗ</x-filament::link>
            </x-filament::section>
        @endif
        @if (in_array($area, ['all', 'Đồ uống'], true))
            <x-filament::section heading="Đồ uống bán chạy" icon="heroicon-o-beaker">
                <p class="ops-caption">{{ $completedCount }} đơn hoàn tất trong kỳ · {{ $orderStates->get(OrderStatus::Cancelled->value, 0) }} đơn tạo trong kỳ đã hủy</p>
                <dl class="ops-drink-tags">
                    <div>
                        <dt>Đơn đang mở</dt>
                        <dd>
                            @foreach (OrderStatus::openCases() as $status)
                                <x-filament::badge :color="$status->getColor()">{{ $status->getLabel() }} · {{ $openStates->get($status->value, 0) }}</x-filament::badge>
                            @endforeach
                        </dd>
                    </div>
                    @if ($sources->isNotEmpty())
                        <div>
                            <dt>Kênh bán</dt>
                            <dd>
                                @foreach ($sources as $source => $count)
                                    <x-filament::badge color="gray">{{ $source }} · {{ $count }}</x-filament::badge>
                                @endforeach
                            </dd>
                        </div>
                    @endif
                </dl>
                <div class="campe-scroll"><table class="campe-table">
                    <thead><tr><th>Món</th><th>Số lượng</th><th>Giá trị dòng món</th></tr></thead>
                    <tbody>@forelse ($products as $row)<tr><td>{{ $row->product_name }}<div class="ops-caption">{{ $options[$row->branch_id] }}</div></td><td>{{ $row->units }}</td><td>{{ InventoryNumber::vnd($row->value) }}</td></tr>@empty<tr><td colspan="3">Chưa có món từ đơn hoàn tất trong kỳ.</td></tr>@endforelse</tbody>
                </table></div>
                <p class="ops-caption">Chưa có dữ liệu giá vốn phân bổ đáng tin cậy theo món.</p>
                <x-filament::link :href="$links['orders']">Mở đơn hàng</x-filament::link>
            </x-filament::section>
        @endif
        @if (in_array($area, ['all', 'Kho'], true))
            <x-filament::section heading="Tồn nguyên liệu" icon="heroicon-o-archive-box">
                <p>Giá trị tồn hiện tại · {{ $stockValue->format() }} · {{ $branches->sum('depleted') }} dòng hết tồn khả dụng</p>
                <div class="campe-scroll"><table class="campe-table">
                    <thead><tr><th>Nguyên liệu</th><th>Tồn sổ</th><th>Đang giữ</th><th>Khả dụng</th></tr></thead>
                    <tbody>@forelse ($stock as $row)<tr><td>{{ $row->name }}<div class="ops-caption">{{ $options[$row->branch_id] }} · {{ $row->unit }}</div></td><td>{{ InventoryNumber::whole($row->on_hand) }}</td><td>{{ InventoryNumber::whole($row->reserved) }}</td><td>{{ InventoryNumber::whole(BigDecimal::of((string) $row->on_hand)->minus((string) $row->reserved)) }}</td></tr>@empty<tr><td colspan="4">Chưa ghi nhận tồn nguyên liệu.</td></tr>@endforelse</tbody>
                </table></div>
                <p class="ops-caption">Chưa có ngưỡng tồn tối thiểu và dữ liệu lô/hạn dùng.</p>
                <x-filament::link :href="$links['stock'].($branchId ? '?branch='.$branchId : '')">Mở kho và công thức</x-filament::link>
            </x-filament::section>
        @endif
        @if (in_array($area, ['all', 'Tài sản'], true))
            <x-filament::section heading="Sự cố tài sản và kiểm kê" icon="heroicon-o-clipboard-document-check">
                <ul class="ops-list">
                    @forelse ($assetRows as $asset)
                        <li><div><strong>{{ $asset->item_name }}</strong><p class="ops-caption">{{ $options[$asset->branch_id] }} · {{ IncidentKind::from($asset->kind)->getLabel() }} · {{ IncidentStatus::from($asset->status)->getLabel() }}</p></div><x-filament::link :href="ReservationResource::getUrl('view', ['record' => $asset->code])">Mở {{ $asset->code }}</x-filament::link></li>
                    @empty
                        <li class="ops-caption">Chưa ghi nhận sự cố mở.</li>
                    @endforelse
                </ul>
            </x-filament::section>
        @endif
        @if (in_array($area, ['all', 'Thanh toán'], true))
            <div id="ops-finance">
                <x-filament::section heading="Tài chính trong kỳ" icon="heroicon-o-banknotes">
                    <ul class="ops-list">
                        <li><span>Thanh toán đã thu</span><strong>{{ $captured->format() }}</strong></li>
                        <li><span>Hoàn tiền đã xử lý</span><strong>{{ $refunds->format() }}</strong></li>
                        <li><span>Thực thu ròng</span><strong>{{ $net->format() }}</strong></li>
                        <li><span>Giá trị đêm phòng</span><span>{{ $roomBookedValue->format() }}</span></li>
                        <li><span>Giá trị đơn hoàn tất</span><span>{{ $completedValue->format() }}</span></li>
                        <li><span>Chuyển khoản đang chờ · hiện tại</span><strong>{{ $pendingPayments }}</strong></li>
                        @if (\App\Filament\Pages\SepayTransactions::canAccess())
                            <li><x-filament::link :href="\App\Filament\Pages\SepayTransactions::getUrl()">Ngoại lệ SePay đã gắn giao dịch</x-filament::link><strong>{{ $sepayExceptions }}</strong></li>
                        @endif
                    </ul>
                    <details><summary>Thực thu ròng từng ngày</summary>
                        <div class="campe-scroll"><table class="campe-table"><thead><tr><th>Ngày</th><th>Thực thu ròng</th></tr></thead>
                            <tbody>@foreach ($cashTrend as $day)<tr><td>{{ $day['day'] }}</td><td>{{ $day['net']->format() }}</td></tr>@endforeach</tbody>
                        </table></div>
                    </details>
                    <p class="ops-caption">Giá trị đơn và đêm phòng là số liệu bán hàng. Thực thu ròng tính từ giao dịch đã thu và hoàn tiền.</p>
                    <x-filament::link :href="$links['payments']">Mở thanh toán</x-filament::link>
                </x-filament::section>
            </div>
        @endif
        @if ($audit->isNotEmpty())
            <x-filament::section heading="Hoạt động gần đây" icon="heroicon-o-clock">
                @php $actionLabels = ['reservation.checked_in' => 'Nhận phòng', 'reservation.checked_out' => 'Trả phòng', 'reservation.units_assigned' => 'Gán phòng', 'pos.cash_collected' => 'Thu tiền tại quầy', 'food_inventory.recipe_published' => 'Lưu công thức', 'order.cancelled' => 'Hủy đơn']; @endphp
                <ul class="ops-list">@foreach ($audit as $entry)<li><span>{{ $actionLabels[$entry->action] ?? 'Cập nhật nghiệp vụ' }}</span><span class="ops-caption">{{ $options[$entry->branch_id] }} · {{ \Carbon\CarbonImmutable::parse($entry->created_at, 'UTC')->setTimezone(config('campe.display_timezone'))->format('H:i d/m') }}</span></li>@endforeach</ul>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
