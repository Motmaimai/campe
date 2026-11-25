<div x-data="posPrint">
    <x-staff.page-header title="Hóa đơn" :subtitle="$branch->name" />
    <div class="space-y-4 px-4 pb-12 lg:px-6">
        <section class="overflow-hidden rounded-xl border border-forest-900/10 bg-white" aria-label="Tra cứu hóa đơn">
            <div class="flex flex-wrap items-center gap-2 border-b border-forest-900/10 px-4 py-3" role="group" aria-label="Loại hóa đơn">
                @foreach (['orders' => ['Đồ uống', 'heroicon-o-receipt-percent'], 'stays' => ['Lưu trú', 'heroicon-o-home-modern']] as $key => [$label, $icon])
                    @continue($key === 'stays' && ! $canViewStays)
                    <button type="button" wire:click="selectKind('{{ $key }}')" aria-pressed="{{ $activeKind === $key ? 'true' : 'false' }}"
                            @class(['btn btn-sm', 'btn-primary' => $activeKind === $key, 'btn-secondary' => $activeKind !== $key])>
                        <x-dynamic-component :component="$icon" class="size-4" /> {{ $label }}
                    </button>
                @endforeach
            </div>
            <div class="flex flex-wrap items-end gap-3 p-4">
                <label class="grid min-w-0 flex-[2_1_15rem] gap-1.5 text-sm font-medium">
                    Tìm hóa đơn
                    <input class="field-input" wire:model.live.debounce.300ms="search" type="search" maxlength="100"
                           placeholder="{{ $activeKind === 'stays' ? 'Mã đặt chỗ hoặc tên khách' : 'Mã đơn đồ uống' }}">
                </label>
                <label class="grid flex-[1_1_10rem] gap-1.5 text-sm font-medium">
                    {{ $activeKind === 'stays' ? 'Ngày tạo đặt chỗ' : 'Ngày tạo đơn' }}
                    <input class="field-input" wire:model.live="date" type="date">
                </label>
                <label class="grid gap-1.5 text-sm font-medium">
                    Số dòng
                    <select class="field-input" wire:model.live.number="perPage">
                        @foreach ([25, 50, 100] as $size)
                            <option value="{{ $size }}">{{ $size }} / trang</option>
                        @endforeach
                    </select>
                </label>
                @if ($search !== '' || $date !== '')
                    <button type="button" class="btn btn-secondary btn-sm mb-1" wire:click="clearFilters">Xóa bộ lọc</button>
                @endif
            </div>
        </section>

        <section x-data="{ receiptCode: '' }" class="overflow-hidden rounded-xl border border-forest-900/10 bg-white" aria-labelledby="receipt-results">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-forest-900/10 px-4 py-3">
                <h2 id="receipt-results" class="font-semibold">{{ $activeKind === 'stays' ? 'Hóa đơn lưu trú' : 'Hóa đơn đồ uống' }}</h2>
                @if ($receipts)
                    <span class="text-sm tabular-nums text-forest-900/65">{{ number_format($receipts->total(), 0, ',', '.') }} kết quả</span>
                @endif
                <span wire:loading role="status" class="text-sm">Đang cập nhật…</span>
            </div>
            @if (! $receipts)
                <p role="alert" class="p-5 text-sm text-red-700">Chọn ngày hợp lệ để tra cứu hóa đơn.</p>
            @elseif ($receipts->isEmpty())
                <div class="grid justify-items-center gap-2 p-8 text-center">
                    <x-heroicon-o-document-text class="size-8 text-forest-900/45" />
                    <p class="font-medium">Không tìm thấy hóa đơn phù hợp.</p>
                    @if ($search !== '' || $date !== '')
                        <button type="button" class="btn btn-secondary btn-sm" wire:click="clearFilters">Xóa bộ lọc</button>
                    @endif
                </div>
            @else
                <div class="overflow-x-auto" tabindex="0" role="region" aria-label="Bảng hóa đơn">
                    <table class="w-full text-left text-sm md:min-w-[44rem]">
                        <thead class="bg-forest-50 text-forest-900/75">
                            <tr>
                                <th scope="col" class="px-4 py-3">Mã hóa đơn</th>
                                <th scope="col" class="hidden px-4 py-3 md:table-cell">{{ $activeKind === 'stays' ? 'Kỳ lưu trú' : 'Ngày tạo' }}</th>
                                <th scope="col" class="hidden px-4 py-3 md:table-cell">Trạng thái</th>
                                @if ($activeKind === 'orders')<th scope="col" class="hidden px-4 py-3 text-right md:table-cell">Tổng tiền</th>@endif
                                <th scope="col" class="px-4 py-3 text-right">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-forest-900/10">
                            @foreach ($receipts as $receipt)
                                <tr wire:key="{{ $activeKind }}-{{ $receipt->id }}" class="align-top hover:bg-forest-50/60">
                                    <th scope="row" class="px-4 py-3 font-medium">
                                        @if ($activeKind === 'stays')
                                            <a href="{{ route('staff.reservations.show', $receipt->code) }}" class="font-semibold hover:underline">{{ $receipt->code }}</a>
                                            <span class="block text-xs text-forest-900/65">{{ $receipt->guest_name }}</span>
                                            <span class="block text-xs text-forest-900/65 md:hidden">{{ $receipt->check_in->format('d/m') }} → {{ $receipt->check_out->format('d/m') }}</span>
                                        @else
                                            <a href="{{ route('staff.orders', ['order' => $receipt->code]) }}" class="font-semibold hover:underline">{{ $receipt->code }}</a>
                                            <span class="block text-xs text-forest-900/65">{{ $receipt->channel->getLabel() }} · {{ $receipt->items_count }} món</span>
                                            <span class="block text-xs text-forest-900/65 md:hidden">{{ $receipt->created_at->setTimezone($branch->timezone)->format('H:i d/m') }} · {{ $receipt->payment_method->getLabel() }}</span>
                                            <span class="block font-semibold tabular-nums md:hidden">{{ format_money($receipt->total) }}</span>
                                        @endif
                                        <span class="mt-1 block md:hidden"><x-staff.badge>{{ $receipt->status->getLabel() }}</x-staff.badge></span>
                                    </th>
                                    <td class="hidden whitespace-nowrap px-4 py-3 md:table-cell">
                                        @if ($activeKind === 'stays')
                                            {{ $receipt->check_in->format('d/m/Y') }} → {{ $receipt->check_out->format('d/m/Y') }}
                                        @else
                                            {{ $receipt->created_at->setTimezone($branch->timezone)->format('H:i d/m/Y') }}
                                            <span class="block text-xs text-forest-900/65">{{ $receipt->payment_method->getLabel() }}</span>
                                        @endif
                                    </td>
                                    <td class="hidden px-4 py-3 md:table-cell"><x-staff.badge>{{ $receipt->status->getLabel() }}</x-staff.badge></td>
                                    @if ($activeKind === 'orders')
                                        <td class="hidden whitespace-nowrap px-4 py-3 text-right font-semibold tabular-nums md:table-cell">{{ format_money($receipt->total) }}</td>
                                    @endif
                                    <td class="px-4 py-3">
                                        <div class="flex items-start justify-end gap-2">
                                            <a href="{{ route('invoices.show', ['kind' => $activeKind === 'stays' ? 'stay' : 'order', 'code' => $receipt->code]) }}"
                                               target="_blank" rel="noopener" class="btn btn-secondary btn-sm" aria-label="Mở PDF {{ $receipt->code }}">PDF</a>
                                            @if ($activeKind === 'orders')
                                                <button type="button" class="btn btn-secondary btn-sm" aria-haspopup="dialog"
                                                        aria-label="Thêm thao tác cho {{ $receipt->code }}"
                                                        @click="receiptCode = @js($receipt->code); $refs.receiptActions.showModal()">Thêm</button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="space-y-2 border-t border-forest-900/10 p-4">
                    <p class="text-sm text-forest-900/65">Dòng {{ $receipts->firstItem() }}–{{ $receipts->lastItem() }}</p>
                    {{ $receipts->links() }}
                </div>
            @endif
            @if ($activeKind === 'orders')
                <dialog x-ref="receiptActions" aria-labelledby="receipt-actions-heading" @click.self="$el.close()"
                        class="fixed inset-x-0 top-auto bottom-0 m-0 h-fit w-full max-w-none rounded-t-2xl border border-forest-900/10 bg-white p-0 text-forest-950 shadow-xl backdrop:bg-forest-950/50 sm:inset-0 sm:m-auto sm:w-96 sm:rounded-2xl">
                    <div class="p-4 pb-[max(1rem,env(safe-area-inset-bottom))]">
                        <header class="mb-4 flex items-start justify-between gap-3">
                            <div><h2 id="receipt-actions-heading" class="font-semibold">Thao tác hóa đơn</h2><p class="text-sm text-forest-900/65" x-text="receiptCode"></p></div>
                            <button type="button" class="btn btn-secondary btn-sm" @click="$refs.receiptActions.close()" autofocus>Đóng</button>
                        </header>
                        <div class="grid gap-2">
                            <button type="button" class="btn btn-primary min-h-11" @click="$refs.receiptActions.close(); display(receiptCode)">
                                <x-heroicon-o-device-phone-mobile class="size-5" /> Cho khách xem
                            </button>
                            <button type="button" class="btn btn-secondary min-h-11" @click="$refs.receiptActions.close(); print(receiptCode, 'receipt')">
                                <x-heroicon-o-printer class="size-5" /> In phiếu
                            </button>
                        </div>
                    </div>
                </dialog>
            @endif
        </section>
    </div>
</div>
