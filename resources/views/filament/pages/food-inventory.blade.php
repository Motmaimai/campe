@use(App\Support\InventoryNumber)
@use(App\Enums\Inventory\MovementKind)
@use(App\Enums\Inventory\StockControlMode)
@use(App\Services\Inventory\InventoryOverview)
@use(App\Services\Inventory\UsageReconciliation)
@use(Carbon\CarbonImmutable)

<x-filament-panels::page>
    <x-filament::section heading="Phạm vi kho" icon="heroicon-o-building-storefront" compact>
        <div class="inv-toolbar" style="margin-bottom:0">
            <x-filament.branch-picker :options="$branches" model="branchId" :value="$branchId" :locked="count($branches) === 1 && (bool) $selectedBranch"
                :hint="$selectedBranch ? $kpis['tracked'].' nguyên liệu theo dõi' : null" />
            @if ($selectedBranch)
                <x-filament::badge :color="$mode->getColor()" :tooltip="$mode->getDescription()">{{ $mode->badge() }}</x-filament::badge>
                <span class="inv-spacer"></span>
                {{ $this->getAction('mode') }}
            @endif
        </div>
        <p wire:loading.delay role="status" class="campe-muted">Đang tải dữ liệu kho…</p>
        @if ($selectedBranch)
            <div class="inv-kpis" aria-label="Tổng quan kho">
                <button type="button" class="inv-kpi {{ $kpis['out'] ? 'is-danger' : '' }}" wire:click="filterStock('out')">
                    <span>Hết hàng{{ $kpis['negative'] ? ' / âm kho' : '' }}</span><strong>{{ $kpis['out'] }}</strong>
                </button>
                <button type="button" class="inv-kpi {{ $kpis['low'] ? 'is-warning' : '' }}" wire:click="filterStock('low')">
                    <span>Sắp hết</span><strong>{{ $kpis['low'] }}</strong>
                </button>
                <button type="button" class="inv-kpi" wire:click="filterStock('unchecked')">
                    <span>Chưa kiểm kê hôm nay</span><strong>{{ $kpis['unchecked'] }}</strong>
                </button>
                <button type="button" class="inv-kpi {{ $kpis['missing'] ? 'is-warning' : '' }}" wire:click="openWorkArea('recipe')">
                    <span>Size đang bán chưa có công thức</span><strong>{{ $kpis['missing'] }}</strong>
                </button>
                <div class="inv-kpi"><span>Giá trị tồn kho</span><strong>{{ InventoryNumber::vnd($kpis['value']) }}</strong></div>
            </div>
            @if ($mode === StockControlMode::Enforce && $kpis['missing'] > 0)
                <p class="inv-error" role="alert">Đang kiểm soát bán: {{ $kpis['missing'] }} size chưa có công thức đang bị tạm hết món. Hãy lập công thức hoặc chuyển chế độ "vẫn cho bán khi thiếu".</p>
            @endif
        @endif
    </x-filament::section>

    @if ($selectedBranch)
        <x-filament::tabs label="Công việc kho">
            @foreach (['stock' => ['Tồn kho', 'heroicon-o-archive-box'], 'recipe' => ['Công thức món', 'heroicon-o-beaker'], 'usage' => ['Thất thoát & đối soát', 'heroicon-o-scale'], 'history' => ['Lịch sử kho', 'heroicon-o-clock']] as $area => [$label, $icon])
                <x-filament::tabs.item :active="$workArea === $area" :icon="$icon" wire:click="openWorkArea('{{ $area }}')">{{ $label }}</x-filament::tabs.item>
            @endforeach
        </x-filament::tabs>
    @else
        <div>{{ $this->getAction('ingredient') }}</div>
    @endif

    @if ($selectedBranch && $workArea === 'stock')
        <x-filament::section>
            <details class="inv-help">
                <summary>Cách đọc bảng tồn kho</summary>
                <ul>
                    <li><b>Tồn trên sổ</b>: lượng đang có theo sổ sách. Tự giảm khi đơn chuyển sang "Đang pha" (theo công thức món).</li>
                    <li><b>Giữ cho đơn</b>: lượng đã hẹn cho các đơn đã đặt nhưng chưa pha.</li>
                    <li><b>Còn bán được</b> = Tồn trên sổ − Giữ cho đơn.</li>
                    <li>Hàng mới về: <b>Nhập hàng</b>. Hỏng, đổ vỡ: <b>Báo hao hụt</b>. Cuối ngày: <b>Phiếu kiểm kê</b> để biết thất thoát.</li>
                </ul>
            </details>
            <div class="inv-toolbar">
                {{ $this->getAction('receive') }} {{ $this->getAction('waste') }} {{ $this->getAction('countSheet') }} {{ $this->getAction('ingredient') }}
            </div>
            <div class="inv-toolbar">
                <div class="inv-chips" role="group" aria-label="Lọc nguyên liệu">
                    @foreach (['all' => 'Tất cả', 'out' => 'Hết / âm', 'low' => 'Sắp hết', 'unchecked' => 'Chưa kiểm hôm nay'] as $filter => $label)
                        <button type="button" class="inv-chip" aria-pressed="{{ $stockFilter === $filter ? 'true' : 'false' }}" wire:click="filterStock('{{ $filter }}')">{{ $label }}</button>
                    @endforeach
                </div>
                <span class="inv-spacer"></span>
                <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass">
                    <x-filament::input type="search" wire:model.live.debounce.300ms="stockSearch" placeholder="Tìm nguyên liệu" aria-label="Tìm nguyên liệu" />
                </x-filament::input.wrapper>
            </div>
            @if ($kpis['tracked'] === 0)
                <div class="inv-empty"><strong>Chưa có nguyên liệu nào</strong>Tạo nguyên liệu, rồi dùng "Nhập hàng" để ghi tồn đầu kỳ.</div>
            @elseif ($stock->isEmpty())
                <div class="inv-empty"><strong>Không có nguyên liệu phù hợp bộ lọc</strong></div>
            @else
                <div class="campe-scroll">
                    <table class="inv-table">
                        <thead><tr>
                            <th>Nguyên liệu</th><th class="num">Tồn trên sổ</th><th class="num">Giữ cho đơn</th><th class="num">Còn bán được</th>
                            <th class="num">Mức tối thiểu</th><th class="num">Giá trị</th><th>Kiểm kê hôm nay</th><th><span class="sr-only">Thao tác</span></th>
                        </tr></thead>
                        <tbody>
                            @foreach ($stock as $row)
                                <tr wire:key="stock-{{ $row->ingredient_id }}" class="is-{{ $row->status }}">
                                    <td>
                                        <strong>{{ $row->name }}</strong>
                                        <div class="campe-muted">{{ $row->code }} · {{ $row->unit }}</div>
                                    </td>
                                    <td class="num">{{ InventoryNumber::quantity($row->on_hand) }}</td>
                                    <td class="num">{{ InventoryNumber::quantity($row->reserved) }}</td>
                                    <td class="num">
                                        @switch($row->status)
                                            @case(InventoryOverview::STATUS_NEGATIVE)<x-filament::badge color="danger">Âm {{ InventoryNumber::quantity($row->available) }}</x-filament::badge>@break
                                            @case(InventoryOverview::STATUS_OUT)<x-filament::badge color="danger">Hết hàng</x-filament::badge>@break
                                            @case(InventoryOverview::STATUS_LOW)<x-filament::badge color="warning">Sắp hết · {{ InventoryNumber::quantity($row->available) }}</x-filament::badge>@break
                                            @default {{ InventoryNumber::quantity($row->available) }}
                                        @endswitch
                                    </td>
                                    <td class="num">
                                        <x-filament::link tag="button" size="sm" wire:click="mountAction('minLevel', { ingredient: {{ (int) $row->ingredient_id }} })">
                                            {{ $row->min_level === null ? 'Đặt mức' : InventoryNumber::quantity($row->min_level) }}
                                        </x-filament::link>
                                    </td>
                                    <td class="num">{{ InventoryNumber::vnd($row->value) }}</td>
                                    <td><x-filament::badge :color="$row->checked ? 'success' : 'gray'">{{ $row->checked ? 'Đã kiểm' : 'Chờ kiểm' }}</x-filament::badge></td>
                                    <td>
                                        <div class="inv-row-actions">
                                            <x-filament::button size="xs" color="gray" wire:click="mountAction('receive', { ingredient: {{ (int) $row->ingredient_id }} })">Nhập</x-filament::button>
                                            <x-filament::button size="xs" color="gray" wire:click="mountAction('waste', { ingredient: {{ (int) $row->ingredient_id }} })">Hao hụt</x-filament::button>
                                            <x-filament::button size="xs" color="gray" wire:click="mountAction('count', { ingredient: {{ (int) $row->ingredient_id }} })">{{ $row->checked ? 'Đếm lại' : 'Kiểm kê' }}</x-filament::button>
                                            @if (auth()->user()->isSuperAdmin())
                                                <x-filament::icon-button size="sm" color="gray" icon="heroicon-m-pencil-square" label="Sửa nguyên liệu" wire:click="mountAction('editIngredient', { ingredient: {{ (int) $row->ingredient_id }} })" />
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
    @elseif ($selectedBranch && $workArea === 'recipe')
        <x-filament::section>
            <details class="inv-help">
                <summary>Công thức dùng để làm gì?</summary>
                <ul>
                    <li>Mỗi ly bán ra, hệ thống trừ kho đúng lượng nguyên liệu trong công thức của size đó (khi đơn chuyển "Đang pha").</li>
                    <li><b>Hao hụt khi pha</b>: phần mất đi khi pha (bã, dính ly). Ví dụ dùng 18 g, hao hụt 10% → kho trừ 20 g.</li>
                    <li><b>Topping</b>: "Cộng thêm" trừ thêm nguyên liệu; "Thay thế cho…" dùng nguyên liệu này thay nguyên liệu gốc (ví dụ sữa yến mạch thay sữa tươi).</li>
                </ul>
            </details>
            <livewire:inventory.recipe-editor :branch-id="(int) $selectedBranch->id" :product-id="$productId" :key="'recipes-'.$selectedBranch->id" />
        </x-filament::section>
    @elseif ($selectedBranch && $workArea === 'usage')
        <x-filament::section>
            <details class="inv-help" open>
                <summary>Thất thoát được tính thế nào?</summary>
                <ul>
                    <li><b>Theo công thức</b>: lượng các đơn đã pha lẽ ra phải dùng.</li>
                    <li><b>Hao hụt đã báo</b>: hỏng, đổ vỡ, đồ pha bị hủy mà nhân viên đã ghi.</li>
                    <li><b>Thất thoát</b>: phần <b>thiếu khi kiểm kê</b> — không giải thích được bằng bán hàng hay hao hụt. Số âm nghĩa là kiểm kê thấy thừa.</li>
                    <li>Cần <b>kiểm kê</b> trong kỳ thì mới đối soát được. Mức {{ UsageReconciliation::OK_PERCENT }}% trở xuống là bình thường, trên {{ UsageReconciliation::WATCH_PERCENT }}% là bất thường.</li>
                </ul>
            </details>
            <div class="inv-toolbar">
                <div class="inv-chips" role="group" aria-label="Chọn kỳ">
                    <button type="button" class="inv-chip" wire:click="usagePeriod('yesterday')">Hôm qua</button>
                    <button type="button" class="inv-chip" wire:click="usagePeriod('7days')">7 ngày</button>
                    <button type="button" class="inv-chip" wire:click="usagePeriod('month')">Tháng này</button>
                </div>
                <label class="flex items-center gap-2 text-sm">Từ
                    <x-filament::input.wrapper><x-filament::input type="date" wire:model.live="usageFrom" /></x-filament::input.wrapper>
                </label>
                <label class="flex items-center gap-2 text-sm">đến
                    <x-filament::input.wrapper><x-filament::input type="date" wire:model.live="usageTo" /></x-filament::input.wrapper>
                </label>
                <span class="inv-spacer"></span>
                {{ $this->getAction('countSheet') }}
            </div>
            @if ($usageError)
                <p class="inv-error" role="alert">{{ $usageError }}</p>
            @elseif ($usage->isEmpty())
                <div class="inv-empty"><strong>Kỳ này chưa có biến động kho</strong>Chọn kỳ khác hoặc kiểm tra chế độ trừ kho.</div>
            @else
                @php
                    $lossTotal = $usage->reduce(fn ($sum, $row) => $sum->plus($row['loss']), \Brick\Math\BigDecimal::zero());
                @endphp
                <div class="inv-chips" style="margin-bottom:.75rem">
                    <x-filament::badge color="danger">{{ $usage->where('status', UsageReconciliation::ALERT)->count() }} bất thường</x-filament::badge>
                    <x-filament::badge color="warning">{{ $usage->where('status', UsageReconciliation::WATCH)->count() }} cần xem</x-filament::badge>
                    <x-filament::badge color="gray">{{ $usage->where('status', UsageReconciliation::UNCOUNTED)->count() }} chưa kiểm kê</x-filament::badge>
                    <x-filament::badge :color="$lossTotal->isPositive() ? 'danger' : 'success'">Tổng thất thoát {{ InventoryNumber::vnd((string) $lossTotal) }}</x-filament::badge>
                </div>
                <div class="campe-scroll">
                    <table class="inv-table">
                        <thead><tr>
                            <th>Nguyên liệu</th><th class="num">Nhập trong kỳ</th><th class="num">Theo công thức</th><th class="num">Hao hụt đã báo</th>
                            <th class="num">Thực tế dùng</th><th class="num">Thất thoát</th><th class="num">Giá trị</th><th>Đánh giá</th>
                        </tr></thead>
                        <tbody>
                            @foreach ($usage as $row)
                                <tr wire:key="usage-{{ $row['ingredient_id'] }}" class="is-{{ $row['status'] }}">
                                    <td>
                                        <x-filament::link tag="button" wire:click="toggleUsageDetail({{ $row['ingredient_id'] }})">{{ $row['name'] }}</x-filament::link>
                                        <div class="campe-muted">{{ $row['unit'] }}{{ $row['counted_at'] ? ' · kiểm kê lúc '.$row['counted_at']->format('H:i d/m') : '' }}</div>
                                    </td>
                                    <td class="num">{{ InventoryNumber::quantity($row['received']) }}</td>
                                    <td class="num">{{ InventoryNumber::quantity($row['recipe']) }}</td>
                                    <td class="num">{{ InventoryNumber::quantity($row['waste']) }}</td>
                                    <td class="num">{{ $row['actual'] === null ? '—' : InventoryNumber::quantity($row['actual']) }}</td>
                                    <td class="num">
                                        @if ($row['shortage'] === null)
                                            —
                                        @else
                                            {{ InventoryNumber::quantity($row['shortage']) }}@if ($row['percent'] !== null) <span class="campe-muted">({{ str_replace('.', ',', $row['percent']) }}%)</span>@endif
                                        @endif
                                    </td>
                                    <td class="num">{{ $row['shortage'] === null ? '—' : InventoryNumber::vnd($row['loss']) }}</td>
                                    <td>
                                        @switch($row['status'])
                                            @case(UsageReconciliation::ALERT)<x-filament::badge color="danger">Bất thường</x-filament::badge>@break
                                            @case(UsageReconciliation::WATCH)<x-filament::badge color="warning">Cần xem</x-filament::badge>@break
                                            @case(UsageReconciliation::OK)<x-filament::badge color="success">Bình thường</x-filament::badge>@break
                                            @default
                                                <x-filament::button size="xs" color="gray" wire:click="mountAction('count', { ingredient: {{ $row['ingredient_id'] }} })">Chưa kiểm kê · Kiểm ngay</x-filament::button>
                                        @endswitch
                                    </td>
                                </tr>
                                @if ($usageDetail === $row['ingredient_id'])
                                    <tr wire:key="usage-detail-{{ $row['ingredient_id'] }}">
                                        <td colspan="8">
                                            @forelse ($usageDetailRows as $move)
                                                @php $kind = MovementKind::from($move->kind); @endphp
                                                <div class="campe-list-row">
                                                    <span><x-filament::badge size="sm" :color="$kind->getColor()">{{ $kind->getLabel() }}</x-filament::badge>
                                                        {{ $move->order_code ? 'Đơn '.$move->order_code.' · ' : '' }}{{ $kind === MovementKind::Stocktake ? InventoryNumber::stocktakeNote($move->reason ?? '') : $move->reason }}</span>
                                                    <span class="campe-muted">{{ InventoryNumber::quantity($move->quantity) }} {{ $row['unit'] }} · {{ CarbonImmutable::parse($move->created_at, 'UTC')->setTimezone($selectedBranch->timezone)->format('H:i d/m') }}</span>
                                                </div>
                                            @empty
                                                <p class="campe-muted">Không có nhập, hao hụt hay kiểm kê trong kỳ.</p>
                                            @endforelse
                                        </td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
    @elseif ($selectedBranch && $workArea === 'history')
        <x-filament::section>
            <div class="inv-toolbar">
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="historyKind" aria-label="Loại biến động">
                        <option value="">Mọi loại</option>
                        @foreach (MovementKind::cases() as $kind)<option value="{{ $kind->value }}">{{ $kind->getLabel() }}</option>@endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="historyIngredient" aria-label="Nguyên liệu">
                        <option value="">Mọi nguyên liệu</option>
                        @foreach ($ingredientNames as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
                <x-filament::input.wrapper><x-filament::input type="date" wire:model.live="historyFrom" aria-label="Từ ngày" /></x-filament::input.wrapper>
                <x-filament::input.wrapper><x-filament::input type="date" wire:model.live="historyTo" aria-label="Đến ngày" /></x-filament::input.wrapper>
                <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass">
                    <x-filament::input type="search" wire:model.live.debounce.400ms="historySearch" placeholder="Mã đơn hoặc ghi chú" aria-label="Tìm theo mã đơn hoặc ghi chú" />
                </x-filament::input.wrapper>
            </div>
            @if ($history->isEmpty())
                <div class="inv-empty"><strong>Chưa có biến động phù hợp</strong></div>
            @else
                @php
                    $marginClass = fn (?string $margin, string $profit) => str_starts_with($profit, '-') ? 'inv-pct-alert'
                        : ($margin === null ? '' : ((float) $margin < 50 ? 'inv-pct-watch' : 'inv-pct-ok'));
                @endphp
                <div class="inv-summary" aria-label="Tổng các đơn theo bộ lọc">
                    <div><span>Đơn có xuất kho</span><strong>{{ $historyTotals['orders'] }}</strong></div>
                    <div><span>Doanh thu (trước thuế)</span><strong>{{ InventoryNumber::vnd($historyTotals['revenue']) }}</strong></div>
                    <div><span>Giá vốn nguyên liệu</span><strong>{{ InventoryNumber::vnd($historyTotals['cost']) }}</strong></div>
                    <div><span>Lãi gộp</span><strong class="{{ $marginClass($historyTotals['margin'], $historyTotals['profit']) }}">{{ InventoryNumber::vnd($historyTotals['profit']) }}@if ($historyTotals['margin'] !== null) <small>· {{ str_replace('.', ',', $historyTotals['margin']) }}%</small>@endif</strong></div>
                </div>
                <p class="campe-muted" style="margin-bottom:.5rem">Giá vốn chỉ gồm nguyên liệu có theo dõi kho, tính theo giá nhập bình quân lúc xuất. Đơn đã hủy không tính doanh thu; nếu đồ đã pha bị đổ bỏ thì vẫn tính giá vốn.</p>
                <div class="campe-scroll">
                    <table class="inv-table inv-ledger">
                        <thead><tr>
                            <th>Thời gian</th><th>Đơn / chứng từ</th><th>Món và nguyên liệu đã xuất</th>
                            <th class="num">Doanh thu</th><th class="num">Giá vốn NL</th><th class="num">Lãi gộp</th><th>Người thực hiện</th>
                        </tr></thead>
                        <tbody>
                            @foreach ($history as $entry)
                                @if ($entry['order'] !== null || isset($entry['ingredients']))
                                    @php $order = $entry['order']; @endphp
                                    <tr wire:key="entry-order-{{ $order?->id ?? $entry['movements']->first()->order_id }}">
                                        <td class="num">{{ CarbonImmutable::parse($entry['created_at'], 'UTC')->setTimezone($selectedBranch->timezone)->format('H:i d/m/Y') }}</td>
                                        <td>
                                            <strong>Đơn {{ $order?->code ?? '#'.$entry['movements']->first()->order_id }}</strong>
                                            <div class="inv-chips" style="margin-top:.25rem">
                                                @if ($order)<x-filament::badge size="sm" :color="$order->status->getColor()">{{ $order->status->getLabel() }}</x-filament::badge>@endif
                                                @foreach ($entry['kinds'] as $kind)
                                                    @continue($kind === MovementKind::Sale)
                                                    <x-filament::badge size="sm" :color="$kind->getColor()">{{ $kind->getLabel() }}</x-filament::badge>
                                                @endforeach
                                            </div>
                                        </td>
                                        <td>
                                            @if ($order)
                                                <ul class="inv-items">
                                                    @foreach ($order->items as $item)
                                                        <li><b>{{ $item->quantity }} ×</b> {{ $item->product_name }} · {{ $item->variant_name }}@if ($item->modifiers->isNotEmpty())<span class="campe-muted"> ({{ $item->modifiers->pluck('option_name')->join(', ') }})</span>@endif</li>
                                                    @endforeach
                                                </ul>
                                            @endif
                                            <div class="inv-ingredients">
                                                @foreach ($entry['ingredients'] as $ingredient)
                                                    <span>{{ $ingredient['name'] }} <b>{{ InventoryNumber::quantity($ingredient['quantity']) }} {{ $ingredient['unit'] }}</b></span>
                                                @endforeach
                                            </div>
                                            <details class="inv-ledger-detail">
                                                <summary>Chi tiết xuất kho</summary>
                                                <table class="inv-table">
                                                    @foreach ($entry['movements'] as $move)
                                                        @php $kind = MovementKind::from($move->kind); @endphp
                                                        <tr>
                                                            <td><x-filament::badge size="sm" :color="$kind->getColor()">{{ $kind->getLabel() }}</x-filament::badge></td>
                                                            <td>{{ $move->name }}</td>
                                                            <td class="num">{{ str_starts_with((string) $move->quantity, '-') ? '' : '+' }}{{ InventoryNumber::quantity($move->quantity) }} {{ $move->unit }}</td>
                                                            <td class="num campe-muted">còn {{ InventoryNumber::quantity($move->balance_after) }}</td>
                                                            <td class="num">{{ InventoryNumber::vnd($move->value) }}</td>
                                                        </tr>
                                                    @endforeach
                                                </table>
                                            </details>
                                        </td>
                                        <td class="num">{{ InventoryNumber::vnd($entry['revenue']) }}</td>
                                        <td class="num">{{ InventoryNumber::vnd($entry['cost']) }}</td>
                                        <td class="num">
                                            <strong class="{{ $marginClass($entry['margin'], $entry['profit']) }}">{{ InventoryNumber::vnd($entry['profit']) }}</strong>
                                            @if ($entry['margin'] !== null)<div class="campe-muted">{{ str_replace('.', ',', $entry['margin']) }}%</div>@endif
                                        </td>
                                        <td>{{ $entry['actor'] ?? 'Hệ thống' }}</td>
                                    </tr>
                                @else
                                    @php $move = $entry['movements']->first(); $kind = MovementKind::from($move->kind); @endphp
                                    <tr wire:key="entry-move-{{ $move->id }}">
                                        <td class="num">{{ CarbonImmutable::parse($move->created_at, 'UTC')->setTimezone($selectedBranch->timezone)->format('H:i d/m/Y') }}</td>
                                        <td>
                                            <x-filament::badge :color="$kind->getColor()">{{ $kind->getLabel() }}</x-filament::badge>
                                            <div class="campe-muted" style="margin-top:.25rem">{{ $kind === MovementKind::Stocktake ? InventoryNumber::stocktakeNote($move->reason ?? '') : $move->reason }}</div>
                                        </td>
                                        <td>
                                            <div class="inv-ingredients">
                                                <span>{{ $move->name }} <b>{{ str_starts_with((string) $move->quantity, '-') ? '' : '+' }}{{ InventoryNumber::quantity($move->quantity) }} {{ $move->unit }}</b></span>
                                                <span class="campe-muted">còn {{ InventoryNumber::quantity($move->balance_after) }} {{ $move->unit }}</span>
                                            </div>
                                        </td>
                                        <td class="num campe-muted">—</td>
                                        <td class="num">{{ InventoryNumber::vnd($move->value) }}</td>
                                        <td class="num campe-muted">—</td>
                                        <td>{{ $move->actor ?? 'Hệ thống' }}</td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <nav class="inv-pager" aria-label="Phân trang">
                    <span class="campe-muted">Trang {{ $history->currentPage() }} / {{ $history->lastPage() }} · {{ $history->total() }} mục</span>
                    <span class="inv-chips">
                        <x-filament::button size="sm" color="gray" :disabled="$history->onFirstPage()" wire:click="historyGo({{ $history->currentPage() - 1 }})">Trước</x-filament::button>
                        <x-filament::button size="sm" color="gray" :disabled="! $history->hasMorePages()" wire:click="historyGo({{ $history->currentPage() + 1 }})">Sau</x-filament::button>
                    </span>
                </nav>
            @endif
        </x-filament::section>
    @endif
</x-filament-panels::page>
