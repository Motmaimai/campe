@use(App\Support\InventoryNumber)

<div class="inv-recipes">
    <aside class="inv-products" aria-label="Danh sách món">
        <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass">
            <x-filament::input type="search" wire:model.live.debounce.300ms="search" placeholder="Tìm món…" aria-label="Tìm món" />
        </x-filament::input.wrapper>
        <label class="flex items-center gap-2 text-sm">
            <x-filament::input.checkbox wire:model.live="missingOnly" /> Chỉ món còn thiếu công thức
        </label>
        @forelse ($products as $item)
            <button type="button" class="inv-product" wire:key="recipe-product-{{ $item['id'] }}" wire:click="open({{ $item['id'] }})"
                aria-current="{{ $productId === $item['id'] ? 'true' : 'false' }}">
                <span>{{ $item['name'] }}</span>
                <x-filament::badge size="sm" :color="$item['covered'] === $item['total'] ? 'success' : ($item['covered'] > 0 ? 'warning' : 'gray')">
                    {{ $item['covered'] }}/{{ $item['total'] }} size
                </x-filament::badge>
            </button>
        @empty
            <p class="inv-empty">{{ $missingOnly ? 'Mọi món đang bán đã có công thức.' : 'Chi nhánh chưa có món trong thực đơn.' }}</p>
        @endforelse
    </aside>

    <section class="inv-editor" aria-live="polite">
        @if (! $product)
            @if ($notice)<p class="inv-notice">{{ $notice }}</p>@endif
            <div class="inv-empty">
                <strong>Chọn một món bên trái</strong>
                Nhập định lượng cho mọi size của món trên cùng một bảng. Số trên mỗi ô là lượng dùng cho <b>một ly / một phần</b>, theo đơn vị gốc của nguyên liệu.
            </div>
        @else
            <header>
                <div>
                    <h3>{{ $product->name }}</h3>
                    <p class="campe-muted">Mỗi ô là lượng dùng cho một ly của size đó. Để trống nếu size không dùng nguyên liệu này.</p>
                </div>
                <x-filament::button color="gray" size="sm" icon="heroicon-m-x-mark" wire:click="close">Đóng</x-filament::button>
            </header>
            @if ($notice)<p class="inv-notice">{{ $notice }}</p>@endif

            @php
                $defaults = collect($rows)->whereNull('option_id');
                $toppings = collect($rows)->whereNotNull('option_id');
                $usedIngredients = $defaults->pluck('ingredient_id')->filter()->unique();
            @endphp
            <div class="campe-scroll">
                <table class="inv-table inv-matrix">
                    <thead>
                        <tr>
                            <th scope="col">Nguyên liệu</th>
                            <th scope="col" title="Phần bị mất khi pha (bã, dính ly…). Kho sẽ trừ thêm phần này.">Hao hụt khi pha</th>
                            @foreach ($sizes as $size)
                                <th scope="col" class="size">{{ $size->name }}<small>{{ InventoryNumber::vnd($size->price) }}</small></th>
                            @endforeach
                            <th scope="col"><span class="sr-only">Xóa dòng</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="section"><td colspan="{{ count($sizes) + 3 }}">Công thức gốc — dùng cho mọi ly</td></tr>
                        @foreach ($rows as $index => $row)
                            @continue($row['option_id'] !== null)
                            @include('filament.inventory.recipe-row', ['topping' => false])
                        @endforeach
                        <tr>
                            <td colspan="{{ count($sizes) + 3 }}">
                                <x-filament::link tag="button" icon="heroicon-m-plus" wire:click="addRow">Thêm nguyên liệu</x-filament::link>
                            </td>
                        </tr>
                        @if ($options !== [])
                            <tr class="section"><td colspan="{{ count($sizes) + 3 }}">Topping / tùy chọn — chỉ tính khi khách chọn</td></tr>
                            @foreach ($rows as $index => $row)
                                @continue($row['option_id'] === null)
                                @include('filament.inventory.recipe-row', ['topping' => true])
                            @endforeach
                            <tr>
                                <td colspan="{{ count($sizes) + 3 }}">
                                    <x-filament::link tag="button" icon="heroicon-m-plus" wire:click="addRow(true)">Thêm dòng topping</x-filament::link>
                                </td>
                            </tr>
                        @endif
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="2">Giá vốn nguyên liệu / ly<div class="campe-muted">Theo giá nhập bình quân, chưa gồm topping</div></td>
                            @foreach ($sizes as $id => $size)
                                @php $cost = $costs[$id] ?? ['empty' => true, 'cost' => null, 'percent' => null]; @endphp
                                <td class="cell">
                                    @if ($cost['empty'])
                                        —
                                    @elseif ($cost['cost'] === null)
                                        <span class="campe-muted">Chưa đủ giá</span>
                                    @else
                                        {{ InventoryNumber::vnd($cost['cost']) }}
                                        @if ($cost['percent'] !== null)
                                            <div class="{{ (int) $cost['percent'] <= 30 ? 'inv-pct-ok' : ((int) $cost['percent'] <= 40 ? 'inv-pct-watch' : 'inv-pct-alert') }}">{{ $cost['percent'] }}% giá bán</div>
                                        @endif
                                    @endif
                                </td>
                            @endforeach
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            @if (count($sizes) > 1)
                <div class="inv-copy">
                    <span>Chép lượng từ size</span>
                    <select class="inv-select" wire:model="copyFrom" aria-label="Size nguồn">@foreach ($sizes as $id => $size)<option value="{{ $id }}">{{ $size->name }}</option>@endforeach</select>
                    <span>sang</span>
                    <select class="inv-select" wire:model="copyTo" aria-label="Size đích">@foreach ($sizes as $id => $size)<option value="{{ $id }}">{{ $size->name }}</option>@endforeach</select>
                    <span>×</span>
                    <input class="inv-input" wire:model="copyFactor" inputmode="decimal" aria-label="Hệ số">
                    <x-filament::button size="sm" color="gray" wire:click="copySize">Chép</x-filament::button>
                    @error('copyFactor')<span class="inv-error">{{ $message }}</span>@enderror
                </div>
            @endif

            <label class="mt-3 grid gap-1 text-sm font-medium">
                Ghi chú pha chế (hiện cho nhân viên khi pha)
                <textarea class="inv-input" rows="2" maxlength="2000" wire:model.blur="notes" placeholder="Ví dụ: Khuấy đều trước khi thêm đá."></textarea>
            </label>
            @error('rows')<p class="inv-error" role="alert">{{ $message }}</p>@enderror

            <div class="mt-3 flex flex-wrap items-center gap-2">
                <x-filament::button icon="heroicon-m-check" wire:click="save" wire:loading.attr="disabled" wire:target="save">Lưu và áp dụng cho đơn mới</x-filament::button>
                <span class="campe-muted">Mỗi size thay đổi được lưu thành phiên bản mới. Đơn đã đặt giữ nguyên công thức cũ.</span>
            </div>

            @if ($versions->isNotEmpty())
                <details class="mt-4">
                    <summary class="cursor-pointer text-sm font-semibold">Lịch sử phiên bản</summary>
                    <div class="inv-versions">
                        @foreach ($sizes as $id => $size)
                            <div class="inv-version" wire:key="versions-{{ $id }}">
                                <strong>{{ $size->name }}</strong>
                                <ul>
                                    @foreach ($versions->get($id, collect())->take(5) as $version)
                                        <li>
                                            <span>Bản {{ $version->version }} · {{ \Illuminate\Support\Carbon::parse($version->published_at)->format('d/m/Y') }}{{ $version->author ? ' · '.$version->author : '' }}</span>
                                            @if ($version->enabled)
                                                <x-filament::badge size="sm" color="success">Đang dùng</x-filament::badge>
                                            @else
                                                <x-filament::link tag="button" size="sm" wire:click="applyVersion({{ $id }}, {{ $version->id }})" wire:confirm="Dùng lại bản {{ $version->version }} cho size {{ $size->name }}?">Dùng lại</x-filament::link>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                    </div>
                </details>
            @endif
        @endif
    </section>
</div>
