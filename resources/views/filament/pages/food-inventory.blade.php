@use(App\Support\InventoryNumber)
@use(Brick\Math\BigDecimal)
@use(App\Enums\Inventory\MovementKind)
@use(Carbon\CarbonImmutable)

<x-filament-panels::page>
    <style>
        .food-tools { display:flex; flex-wrap:wrap; align-items:center; gap:.5rem; }
        .food-tools { margin-bottom:1rem; }
        .food-field { display:grid; gap:.375rem; }
        .food-field-label { font-size:.875rem; font-weight:600; }
        .food-controls { display:flex; flex-wrap:wrap; align-items:center; gap:.625rem; }
        .food-controls > .fi-input-wrp { min-width:0; min-height:2.375rem; }
        .food-controls > .fi-btn { min-height:2.375rem; }
        .food-date-control > .fi-input-wrp { width:min(100%,12rem); }
        .food-tabs { margin-inline:0 auto; max-width:100%; }
        .food-kpis { margin-top:.875rem; grid-template-columns:repeat(auto-fit,minmax(min(100%,11rem),1fr)); }
        .food-kpis > div { display:flex; flex-direction:column; gap:.25rem; padding:.75rem .9rem; border-radius:.625rem; background:color-mix(in srgb,currentColor 5%,transparent); }
        .food-kpis .campe-stat-value { margin-top:auto; }
        .food-guide { margin-bottom:1rem; padding:.85rem 1rem; border-radius:.625rem; background:color-mix(in srgb,var(--primary-500) 9%,transparent); font-size:.875rem; }
        .food-guide h3,.food-inspector h3 { font-weight:650; margin-bottom:.3rem; }
        .food-steps { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,13rem),1fr)); gap:.65rem; margin:.5rem 0; list-style:decimal inside; }
        .food-steps li { padding:.55rem .65rem; border-radius:.5rem; background:color-mix(in srgb,currentColor 5%,transparent); }
        .food-work-table { min-width:42rem; }
        .food-work-table th { background:color-mix(in srgb,currentColor 4%,transparent); }
        .food-work-table :is(th,td) { padding:.625rem .7rem; }
        .food-work-table td { vertical-align:top; }
        .food-version { margin:.35rem 0; padding:.35rem .55rem; border-radius:.5rem; background:color-mix(in srgb,currentColor 4%,transparent); }
        .food-version summary { cursor:pointer; padding:.2rem 0; }
        .food-version .food-tools { margin:.5rem 0 0; }
        .food-inspector { margin-top:1rem; padding:.8rem; border-radius:.6rem; background:color-mix(in srgb,currentColor 4%,transparent); }
        .food-empty { padding:1rem 0; max-width:43rem; }
        .food-empty p { margin-top:.4rem; }
    </style>

    <x-filament::section heading="Phạm vi kho" icon="heroicon-o-building-storefront" compact>
        <div class="food-field">
            <div class="food-controls">
                <x-filament.branch-picker :options="$branches" model="branchId" :value="$branchId" :locked="count($branches) === 1 && (bool) $selectedBranch"
                    :hint="$selectedBranch ? $balances->count().' nguyên liệu trong sổ' : null" />
            @if ($selectedBranch)
                <x-filament::badge :color="$enforced ? 'success' : 'gray'">{{ $enforced ? 'Đang kiểm soát bán' : 'Kiểm soát bán đang tắt' }}</x-filament::badge>
            @endif
            @if ($productId)
                <x-filament::link :href="\App\Filament\Pages\FoodInventoryPage::getUrl()">Xem toàn bộ món</x-filament::link>
            @endif
            </div>
        </div>
        <p wire:loading.delay role="status" class="campe-muted">Đang tải dữ liệu kho…</p>
        @if ($selectedBranch)
        <div class="campe-stat-grid food-kpis" aria-label="Tổng quan kho">
            <div><span>Nguyên liệu trong sổ</span><div class="campe-stat-value">{{ $balances->count() }}</div></div>
            <div><span>Chưa kiểm kê hôm nay</span><div class="campe-stat-value">{{ $balances->where('checked', false)->count() }}</div></div>
            <div><span>Hết tồn khả dụng</span><div class="campe-stat-value">{{ $balances->where('depleted', true)->count() }}</div></div>
            <div><span>Size thiếu công thức</span><div class="campe-stat-value">{{ $missingRecipes }}</div></div>
        </div>
        @endif
    </x-filament::section>

    @if ($selectedBranch)
        <x-filament::tabs label="Công việc kho" class="food-tabs">
            @foreach (['stock' => ['Kiểm kê và tồn kho', 'heroicon-o-clipboard-document-check'], 'recipe' => ['Công thức', 'heroicon-o-beaker'], 'usage' => ['Đối soát tiêu hao', 'heroicon-o-scale'], 'history' => ['Sổ biến động', 'heroicon-o-rectangle-stack']] as $area => [$label, $icon])
                <x-filament::tabs.item :active="$workArea === $area" :icon="$icon" wire:click="openWorkArea('{{ $area }}')">{{ $label }}</x-filament::tabs.item>
            @endforeach
        </x-filament::tabs>
    @else
        <div>{{ $this->getAction('ingredient') }}</div>
    @endif

    @if ($selectedBranch && $workArea === 'stock')
        <x-filament::section heading="Kiểm kê và tồn kho" icon="heroicon-o-clipboard-document-check">
            <aside class="food-guide">
                <h3>Kiểm kê cuối ca hoặc cuối ngày</h3>
                <ol class="food-steps"><li>Chọn nguyên liệu cần kiểm</li><li>Đếm lượng còn trong kho theo đơn vị gốc</li><li>Đối chiếu và xác nhận ghi sổ</li></ol>
                <p><strong>Khả dụng = Tồn sổ − Đang giữ.</strong> Hàng mới nhập hoặc hàng hỏng cần ghi chứng từ tương ứng.</p>
            </aside>
            <div class="food-tools">{{ $this->getAction('count') }} {{ $this->getAction('post_stock') }} {{ $this->getAction('ingredient') }}</div>
            @if ($balances->isEmpty())
                <div class="food-empty"><strong>Chưa có nguyên liệu trong sổ kho</strong><p>Tạo mã nguyên liệu rồi ghi chứng từ nhập tồn đầu cho chi nhánh để lập danh sách kiểm kê.</p></div>
            @else
                <div class="campe-scroll">
                    <table class="campe-table food-work-table">
                        <thead><tr><th>Nguyên liệu</th><th>Tồn sổ</th><th>Đang giữ</th><th>Khả dụng</th><th>Giá trị tồn</th><th>Kiểm kê hôm nay</th><th>Thao tác</th></tr></thead>
                        <tbody>
                            @foreach ($balances as $row)
                                <tr wire:key="ingredient-{{ $row->ingredient_id }}">
                                    <td><strong>{{ $row->name }}</strong><div class="campe-muted">{{ $row->code }} · {{ $row->unit }}</div></td>
                                    <td>{{ InventoryNumber::whole($row->on_hand) }}</td><td>{{ InventoryNumber::whole($row->reserved) }}</td>
                                    <td>@if ($row->depleted)<x-filament::badge color="warning">Hết khả dụng</x-filament::badge>@else {{ InventoryNumber::whole($row->available) }} @endif</td>
                                    <td>{{ InventoryNumber::vnd($row->value) }}</td>
                                    <td><x-filament::badge :color="$row->checked ? 'success' : 'gray'">{{ $row->checked ? 'Đã kiểm' : 'Chờ kiểm' }}</x-filament::badge></td>
                                    <td><x-filament::button size="sm" color="gray" wire:click="mountAction('count', { ingredient: {{ (int) $row->ingredient_id }} })">{{ $row->checked ? 'Đếm lại' : 'Bắt đầu đếm' }}</x-filament::button></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
    @elseif ($selectedBranch && $workArea === 'recipe')
        <x-filament::section heading="Công thức theo size" icon="heroicon-o-beaker">
            <aside class="food-guide">
                <h3>Thiết lập định mức trước khi bán</h3>
                <p>Chọn món và size, khai báo lượng nguyên liệu cho một phần, rồi áp dụng phiên bản cần dùng. Kiểm tra công suất và các size còn thiếu công thức trước khi bật kiểm soát bán.</p>
            </aside>
            <div class="food-tools">{{ $this->getAction('enforcement') }}</div>
            <div class="campe-scroll">
                <table class="campe-table food-work-table">
                    <thead><tr><th>Món · Size / SKU</th><th>Phiên bản công thức</th><th>Thao tác</th></tr></thead>
                    <tbody>
                        @forelse ($variants as $id => $name)
                            @php
                                $availableVersions = $versions->get($id, collect());
                                $applied = $availableVersions->firstWhere('enabled', true);
                            @endphp
                            <tr wire:key="recipe-variant-{{ $id }}">
                                <td><strong>{{ $name }}</strong></td>
                                <td>
                                    @unless ($applied)<x-filament::badge color="warning">{{ $availableVersions->isEmpty() ? 'Chưa có công thức' : 'Chưa áp dụng' }}</x-filament::badge>@endunless
                                    @foreach ($availableVersions as $version)
                                        <details class="food-version" @if ($applied?->id === $version->id) open @endif>
                                            <summary>
                                                Phiên bản {{ $version->version }} · {{ $applied?->id === $version->id ? 'Đang áp dụng' : 'Chưa áp dụng' }}
                                            </summary>
                                            @if (filled($version->notes))<p style="white-space:pre-wrap">{{ $version->notes }}</p>@endif
                                            <ul class="campe-muted">
                                                @foreach (json_decode($version->lines, true, flags: JSON_THROW_ON_ERROR) as $line)
                                                    <li>{{ $line['name'] ?? $line['code'] }} · {{ InventoryNumber::whole($line['net']) }} {{ $line['unit'] }}</li>
                                                @endforeach
                                            </ul>
                                            @if ($applied?->id !== $version->id)
                                                <div class="food-tools">
                                                    <x-filament::button size="xs" color="gray" wire:click="mountAction('applyVersion', { variant: {{ $id }}, version: {{ $version->id }} })">Áp dụng</x-filament::button>
                                                    <x-filament::button size="xs" color="gray" wire:click="mountAction('publish', { variant: {{ $id }}, version: {{ $version->id }} })">Sửa</x-filament::button>
                                                    <x-filament::button size="xs" color="danger" wire:click="mountAction('archiveVersion', { variant: {{ $id }}, version: {{ $version->id }} })">Xóa</x-filament::button>
                                                </div>
                                            @endif
                                        </details>
                                    @endforeach
                                </td>
                                <td>
                                    <div class="food-tools">
                                        <x-filament::button size="sm" wire:click="mountAction('publish', { variant: {{ $id }} })">{{ $availableVersions->isEmpty() ? 'Tạo công thức' : 'Thêm phiên bản' }}</x-filament::button>
                                        @if ($applied)<x-filament::button size="sm" color="gray" wire:click="inspectRecipe({{ $id }})">Xem công suất</x-filament::button>@endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3">Chi nhánh chưa có món trong thực đơn hoặc lịch sử bán.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($recipe)
                <div class="food-inspector">
                <h3>Công suất và định mức · Phiên bản {{ $recipe->version }}</h3>
                <p>Công suất {{ $capacity['capacity'] === null ? 'không giới hạn bởi kho' : InventoryNumber::whole($capacity['capacity']) }}</p>
                <p>Giá vốn ước tính theo nguyên liệu theo dõi kho · {{ $capacity['estimated_cost'] === null ? 'Chưa đủ dữ liệu' : InventoryNumber::vnd($capacity['estimated_cost']) }}</p>
                @if ($capacity['limiting'])<p>Nguyên liệu giới hạn {{ implode(', ', $capacity['limiting']) }}</p>@endif
                <div class="campe-scroll">
                    <table class="campe-table">
                        <thead><tr><th>Mã nguyên liệu</th><th>Tùy chọn</th><th>Lượng dùng</th><th>Hiệu suất</th><th>Lượng xuất</th></tr></thead>
                        <tbody>
                            @foreach ($recipeLines as $line)
                                <tr><td>{{ $line['code'] }}</td><td>{{ $line['option_id'] ?? 'Mặc định' }}</td><td>{{ InventoryNumber::whole($line['net']) }} {{ $line['unit'] }}</td><td>{{ InventoryNumber::whole(BigDecimal::of($line['yield'])->multipliedBy(100)) }}%</td><td>{{ InventoryNumber::whole($line['gross']) }} {{ $line['unit'] }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                </div>
            @elseif ($variantId)
                <div class="food-empty"><strong>Size này chưa có công thức</strong><p>Phát hành định mức nguyên liệu và bao bì trước khi bật kiểm soát bán.</p></div>
            @endif
        </x-filament::section>
    @elseif ($selectedBranch && $workArea === 'usage')
        <x-filament::section heading="Đối soát tiêu hao theo ngày" icon="heroicon-o-scale">
            <aside class="food-guide">
                <h3>Đối chiếu lượng kho đã xuất với lượng thực sự dùng</h3>
                <ol class="food-steps">
                    <li>Chọn ngày đã kết thúc để xem lượng xuất theo đơn bán</li>
                    <li>Ghi tổng lượng nguyên liệu đã dùng và nguồn số liệu</li>
                    <li>Rà soát chênh lệch với phiếu đo và công thức</li>
                </ol>
                <p><strong>Chênh lệch = Thực đo − Định mức đã xuất.</strong> Ví dụ xuất 30 g đường, thực dùng 35 g thì chênh +5 g. Chưa đo nghĩa là chưa có số liệu để so sánh. Số đo chỉ dùng để đối soát. Muốn điều chỉnh tồn, dùng kiểm kê hoặc chứng từ kho phù hợp.</p>
            </aside>
            <div class="food-field" style="margin-bottom:1rem">
                <label for="food-report-date" class="food-field-label">Ngày đối soát</label>
                <div class="food-controls food-date-control">
                    <x-filament::input.wrapper><x-filament::input id="food-report-date" type="date" wire:model.live="reportDate" /></x-filament::input.wrapper>
                    @if ($reportDate && $reportDate < $selectedBranch->today()->toDateString())
                        {{ $this->getAction('measure') }}
                    @else
                        <p class="campe-muted">Có thể ghi số đo cho một ngày đã kết thúc.</p>
                    @endif
                </div>
            </div>
            @if ($usage->isNotEmpty())
                <p class="food-tools">
                    <x-filament::badge color="gray">{{ $usage->count() }} nguyên liệu</x-filament::badge>
                    <x-filament::badge color="warning">{{ $usage->whereNull('actual')->count() }} chưa đo</x-filament::badge>
                    <x-filament::badge color="info">{{ $usage->filter(fn ($row) => $row['variance'] !== null && ! BigDecimal::of($row['variance'])->isZero())->count() }} có chênh lệch</x-filament::badge>
                </p>
            @endif
            <div class="campe-scroll">
                <table class="campe-table food-work-table">
                    <thead><tr><th>Nguyên liệu</th><th>Định mức đã xuất</th><th>Đo thực tế</th><th>Chênh lệch</th><th>Nguồn đo</th></tr></thead>
                    <tbody>
                        @forelse ($usage as $row)
                            <tr wire:key="usage-{{ $row['ingredient_id'] }}">
                                <td><strong>{{ $row['name'] }}</strong><div class="campe-muted">{{ $row['unit'] }}</div></td>
                                <td>{{ InventoryNumber::whole($row['expected']) }}</td>
                                <td>
                                    @if ($row['actual'] === null)
                                        <x-filament::badge color="warning">Chưa đo</x-filament::badge>
                                    @else
                                        {{ InventoryNumber::whole($row['actual']) }}
                                    @endif
                                </td>
                                <td>
                                    @if ($row['variance'] === null)
                                        —
                                    @else
                                        @php
                                            $variance = BigDecimal::of($row['variance']);
                                        @endphp
                                        <x-filament::badge :color="$variance->isZero() ? 'success' : 'warning'">
                                            {{ $variance->isPositive() ? '+' : '' }}{{ InventoryNumber::whole($row['variance']) }} @if ($row['percent'] !== null) ({{ InventoryNumber::whole($row['percent']) }}%) @endif
                                        </x-filament::badge>
                                    @endif
                                </td>
                                <td>
                                    @if ($row['actual'] === null && $reportDate < $selectedBranch->today()->toDateString())
                                        <x-filament::button size="xs" color="gray" wire:click="mountAction('measure', { ingredient: {{ $row['ingredient_id'] }} })">Ghi số đo</x-filament::button>
                                    @else
                                        {{ $row['source'] ?? '—' }}
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5">{{ $reportDate ? 'Ngày này chưa có xuất kho hoặc số đo.' : 'Chọn ngày cần đối soát.' }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    @elseif ($selectedBranch && $workArea === 'history')
        <x-filament::section heading="Sổ biến động" icon="heroicon-o-rectangle-stack" description="25 nhóm biến động gần nhất theo đơn hoặc chứng từ kho.">
            <aside class="food-guide">
                <h3>Truy lại lý do tồn kho thay đổi</h3>
                <p>Mở chi tiết của một đơn để xem nguyên liệu theo từng món. Số lượng âm là xuất hoặc giảm tồn. Giá trị biến động là giá trị nguyên liệu trong kho. Tổng tiền đơn là số tiền bán hàng.</p>
            </aside>
            <div class="campe-scroll">
                <table class="campe-table food-work-table">
                    <thead><tr><th>Đơn / Chứng từ</th><th>Món và nguyên liệu</th><th>Giá trị biến động</th></tr></thead>
                    <tbody>
                        @forelse ($history as $entry)
                            @php $order = $entry['order']; $first = $entry['movements']->first(); @endphp
                            <tr>
                                <td>
                                    @if ($order)
                                        <strong>Đơn {{ $order->code }}</strong>
                                        <div>Tổng tiền đơn · {{ InventoryNumber::vnd($order->total) }}</div>
                                    @else
                                        <strong>{{ $first->name }}</strong>
                                        <div class="campe-muted">{{ $first->kind === MovementKind::Stocktake->value ? InventoryNumber::stocktakeNote($first->reason ?? '') : ($first->reason ?? '—') }}</div>
                                    @endif
                                    <div class="campe-muted">{{ CarbonImmutable::parse($entry['movements']->max('created_at'), 'UTC')->setTimezone($selectedBranch->timezone)->format('H:i d/m/Y') }}</div>
                                </td>
                                <td>
                                    @if ($order && $entry['items']->isNotEmpty())
                                        <details class="food-version">
                                        <summary>Chi tiết theo món</summary>
                                    @endif
                                    @foreach ($entry['items'] as $recipeItem)
                                        <div><strong>{{ $recipeItem['item']->quantity }} × {{ $recipeItem['item']->product_name }} · {{ $recipeItem['item']->variant_name }}</strong></div>
                                        <ul class="campe-muted">
                                            @foreach ($recipeItem['lines']->where('tracked', true) as $line)
                                                <li>{{ $line['name'] }} · {{ InventoryNumber::whole($line['gross_total']) }} {{ $line['unit'] }}</li>
                                            @endforeach
                                        </ul>
                                    @endforeach
                                    @if ($order && $entry['items']->isNotEmpty())</details>@endif
                                    @if ($order)<div class="campe-muted">Tổng xuất theo nguyên liệu</div>@endif
                                    <ul>
                                        @foreach ($entry['movements'] as $row)
                                            <li>{{ $order ? $row->name.' · ' : '' }}{{ InventoryNumber::whole($row->quantity) }} {{ $row->unit }}</li>
                                        @endforeach
                                    </ul>
                                </td>
                                <td>{{ InventoryNumber::vnd($entry['value']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3">Chưa có chứng từ.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
