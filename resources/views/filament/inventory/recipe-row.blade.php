@php $unit = filled($row['ingredient_id']) ? ($ingredients[(int) $row['ingredient_id']]->unit ?? '') : ''; @endphp
<tr wire:key="recipe-row-{{ $row['key'] }}">
    <td>
        @if ($topping)
            <div class="grid gap-1">
                <select class="inv-select" wire:model.live="rows.{{ $index }}.option_id" aria-label="Khi khách chọn">
                    <option value="">Khi khách chọn…</option>
                    @foreach ($options as $optionId => $optionName)<option value="{{ $optionId }}">{{ $optionName }}</option>@endforeach
                </select>
                <select class="inv-select" wire:model.live="rows.{{ $index }}.ingredient_id" aria-label="Nguyên liệu">
                    <option value="">Chọn nguyên liệu…</option>
                    @foreach ($ingredientOptions as $ingredientId => $ingredientName)<option value="{{ $ingredientId }}">{{ $ingredientName }}</option>@endforeach
                </select>
                <select class="inv-select" wire:model.live="rows.{{ $index }}.replaces" aria-label="Cách tính">
                    <option value="">Cộng thêm vào công thức gốc</option>
                    @foreach ($usedIngredients as $usedId)<option value="{{ $usedId }}">Thay thế cho {{ $ingredients[(int) $usedId]->name ?? '' }}</option>@endforeach
                </select>
            </div>
        @else
            <select class="inv-select" wire:model.live="rows.{{ $index }}.ingredient_id" aria-label="Nguyên liệu">
                <option value="">Chọn nguyên liệu…</option>
                @foreach ($ingredientOptions as $ingredientId => $ingredientName)<option value="{{ $ingredientId }}">{{ $ingredientName }}</option>@endforeach
            </select>
            @if (filled($row['ingredient_id']) && ! ($ingredients[(int) $row['ingredient_id']]->tracked ?? true))
                <div class="campe-muted">Không theo dõi tồn — chỉ tính giá vốn</div>
            @endif
        @endif
    </td>
    <td>
        <div class="inv-qty"><input class="inv-input inv-waste" wire:model.blur="rows.{{ $index }}.waste" inputmode="decimal" aria-label="Hao hụt khi pha (%)"><small>%</small></div>
    </td>
    @foreach ($sizes as $id => $size)
        <td class="cell">
            <div class="inv-qty">
                <input class="inv-input" wire:model.blur="rows.{{ $index }}.qty.{{ $id }}" inputmode="decimal" placeholder="—" aria-label="{{ $size->name }}">
                <small>{{ $unit }}</small>
            </div>
        </td>
    @endforeach
    <td>
        <x-filament::icon-button icon="heroicon-m-trash" color="gray" size="sm" label="Xóa dòng" wire:click="removeRow('{{ $row['key'] }}')" />
    </td>
</tr>
