@use(App\Support\InventoryNumber)
@use(Brick\Math\BigDecimal)
@use(App\Enums\Inventory\MovementKind)

<x-filament-panels::page>
    <style>
        .food-nav,.food-tools { display:flex; flex-wrap:wrap; align-items:center; gap:.5rem; }
        .food-nav { width:fit-content; max-width:100%; padding:.375rem; border:1px solid var(--gray-200); border-radius:.75rem; }
        .food-nav button { padding:.5rem .8rem; border-radius:.5rem; font-size:.875rem; cursor:pointer; }
        .food-nav button[aria-pressed="true"] { background:var(--primary-50); color:var(--primary-800); font-weight:650; }
        .food-nav button:focus-visible { outline:2px solid var(--primary-500); outline-offset:2px; }
        .food-tools { margin-bottom:1rem; }
        .food-kpis { grid-template-columns:repeat(auto-fit,minmax(min(100%,11rem),1fr)); }
        .food-kpis > div { padding:.85rem 1rem; border:1px solid var(--gray-200); border-radius:.75rem; }
        .food-empty { padding:1rem 0; max-width:43rem; }
        .food-empty p { margin-top:.4rem; }
        .dark :is(.food-nav,.food-kpis > div) { border-color:var(--gray-700); }
        .dark .food-nav button[aria-pressed="true"] { background:var(--primary-950); color:var(--primary-200); }
    </style>

    <x-filament::section :heading="$selectedBranch?->name ?? 'Chọn chi nhánh để bắt đầu'" icon="heroicon-o-building-storefront">
        <div class="campe-filters">
            <label>Chi nhánh
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="branchId">
                        <option value="">Chọn chi nhánh</option>
                        @foreach ($branches as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
            @if ($selectedBranch)
                <x-filament::badge :color="$enforced ? 'success' : 'gray'">{{ $enforced ? 'Đang kiểm soát bán' : 'Kiểm soát bán đang tắt' }}</x-filament::badge>
            @endif
            @if ($productId)
                <x-filament::link :href="\App\Filament\Pages\FoodInventoryPage::getUrl()">Xem toàn bộ món</x-filament::link>
            @endif
        </div>
    </x-filament::section>
    <p wire:loading.delay role="status">Đang tải dữ liệu kho…</p>

    @if ($selectedBranch)
        <div class="campe-stat-grid food-kpis" aria-label="Tổng quan kho">
            <div><span>Nguyên liệu trong sổ</span><div class="campe-stat-value">{{ $balances->count() }}</div></div>
            <div><span>Chưa kiểm kê hôm nay</span><div class="campe-stat-value">{{ $balances->where('checked', false)->count() }}</div></div>
            <div><span>Hết tồn khả dụng</span><div class="campe-stat-value">{{ $balances->where('depleted', true)->count() }}</div></div>
            <div><span>Size thiếu công thức</span><div class="campe-stat-value">{{ $missingRecipes }}</div></div>
        </div>
        <nav class="food-nav" aria-label="Công việc kho">
            @foreach (['stock' => 'Kiểm kê và tồn kho', 'recipe' => 'Công thức', 'usage' => 'Đối soát tiêu hao', 'history' => 'Sổ biến động'] as $area => $label)
                <button type="button" wire:click="openWorkArea('{{ $area }}')" aria-pressed="{{ $workArea === $area ? 'true' : 'false' }}">{{ $label }}</button>
            @endforeach
        </nav>
    @else
        <div>{{ $this->getAction('ingredient') }}</div>
    @endif

    @if ($selectedBranch && $workArea === 'stock')
        <x-filament::section heading="Danh sách cần kiểm kê" icon="heroicon-o-clipboard-document-check"
            description="Chọn dòng cần kiểm, đếm thực tế rồi đối chiếu và chốt. Dòng chưa kiểm và hết tồn khả dụng được ưu tiên.">
            <div class="food-tools">{{ $this->getAction('count') }} {{ $this->getAction('post_stock') }} {{ $this->getAction('ingredient') }}</div>
            @if ($balances->isEmpty())
                <div class="food-empty"><strong>Chưa có nguyên liệu trong sổ kho</strong><p>Tạo mã nguyên liệu rồi ghi chứng từ nhập tồn đầu cho chi nhánh để lập danh sách kiểm kê.</p></div>
            @else
                <div class="campe-scroll">
                    <table class="campe-table">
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
            <div class="food-tools">{{ $this->getAction('enforcement') }}</div>
            <div class="campe-scroll">
                <table class="campe-table">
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
                                        <details>
                                            <summary style="cursor:pointer;padding:.35rem 0">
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
                <p><strong>Phiên bản {{ $recipe->version }}</strong> · Công suất {{ $capacity['capacity'] === null ? 'không giới hạn bởi kho' : InventoryNumber::whole($capacity['capacity']) }}</p>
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
            @elseif ($variantId)
                <div class="food-empty"><strong>Size này chưa có công thức</strong><p>Phát hành định mức nguyên liệu và bao bì trước khi bật kiểm soát bán.</p></div>
            @endif
        </x-filament::section>
    @elseif ($selectedBranch && $workArea === 'usage')
        <x-filament::section heading="Đối soát tiêu hao theo ngày" icon="heroicon-o-scale">
            <div class="food-tools">{{ $this->getAction('measure') }}</div>
            <div class="campe-filters">
                <label>Ngày đối soát
                    <x-filament::input.wrapper><x-filament::input type="date" wire:model.live="reportDate" /></x-filament::input.wrapper>
                </label>
            </div>
            <div class="campe-scroll">
                <table class="campe-table">
                    <thead><tr><th>Nguyên liệu</th><th>Định mức đã xuất</th><th>Đo thực tế</th><th>Chênh lệch</th><th>Nguồn đo</th></tr></thead>
                    <tbody>
                        @forelse ($usage as $row)
                            <tr><td>{{ $row['name'] }} ({{ $row['unit'] }})</td><td>{{ InventoryNumber::whole($row['expected']) }}</td><td>{{ $row['actual'] === null ? 'Chưa đo' : InventoryNumber::whole($row['actual']) }}</td><td>{{ $row['variance'] === null ? '—' : InventoryNumber::whole($row['variance']) }} @if ($row['percent'] !== null) ({{ InventoryNumber::whole($row['percent']) }}%) @endif</td><td>{{ $row['source'] ?? '—' }}</td></tr>
                        @empty
                            <tr><td colspan="5">{{ $reportDate ? 'Ngày này chưa có xuất kho hoặc số đo.' : 'Chọn ngày cần đối soát.' }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    @elseif ($selectedBranch && $workArea === 'history')
        <x-filament::section heading="25 biến động theo đơn hoặc chứng từ" icon="heroicon-o-rectangle-stack">
            <div class="campe-scroll">
                <table class="campe-table">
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
                                </td>
                                <td>
                                    @foreach ($entry['items'] as $recipeItem)
                                        <div><strong>{{ $recipeItem['item']->quantity }} × {{ $recipeItem['item']->product_name }} · {{ $recipeItem['item']->variant_name }}</strong></div>
                                        <ul class="campe-muted">
                                            @foreach ($recipeItem['lines']->where('tracked', true) as $line)
                                                <li>{{ $line['name'] }} · {{ InventoryNumber::whole($line['gross_total']) }} {{ $line['unit'] }}</li>
                                            @endforeach
                                        </ul>
                                    @endforeach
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
