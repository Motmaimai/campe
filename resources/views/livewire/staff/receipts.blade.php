<div x-data="posPrint">
    <x-staff.page-header title="Hóa đơn" subtitle="In lại phiếu thu, hiển thị hóa đơn cho khách, mở hóa đơn PDF." />
    <div class="space-y-6 px-4 pb-12 lg:px-6">
        <input wire:model.live.debounce.300ms="search" type="search" placeholder="Tìm theo mã đơn hoặc mã đặt chỗ" aria-label="Tìm hóa đơn"
               class="h-11 w-full max-w-md rounded-lg border-0 bg-white px-4 text-[15px] ring-1 ring-forest-900/10 focus:ring-2 focus:ring-forest-700/40">

        <section class="overflow-hidden rounded-lg bg-white ring-1 ring-forest-900/6" aria-labelledby="r-orders">
            <h2 id="r-orders" class="border-b border-forest-900/6 px-4 py-3 font-semibold">Đơn đồ uống</h2>
            <ul class="divide-y divide-forest-900/6">
                @forelse ($orders as $o)
                    <li class="flex flex-wrap items-center gap-3 px-4 py-3" wire:key="o-{{ $o->id }}">
                        <div class="min-w-0 flex-1">
                            <p class="font-medium">{{ $o->code }} @if ($o->isPos())<x-staff.badge>POS</x-staff.badge>@endif</p>
                            <p class="text-sm text-forest-900/60">{{ $o->created_at->timezone($branch->timezone)->format('H:i d/m') }} · {{ $o->items_count }} món · {{ $o->payment_method->getLabel() }} · {{ $o->status->getLabel() }}</p>
                        </div>
                        <span class="font-semibold tabular-nums">{{ format_money($o->total) }}</span>
                        <div class="flex gap-1.5">
                            <button type="button" @click="print('{{ $o->code }}', 'receipt')" class="btn btn-secondary btn-sm">In phiếu</button>
                            <button type="button" @click="display('{{ $o->code }}')" class="btn btn-secondary btn-sm">Cho khách xem</button>
                            <a href="{{ route('invoices.show', ['kind' => 'order', 'code' => $o->code]) }}" target="_blank" class="btn btn-secondary btn-sm">PDF</a>
                        </div>
                    </li>
                @empty
                    <li class="px-4 py-10 text-center text-sm text-forest-900/50">Không có đơn phù hợp.</li>
                @endforelse
            </ul>
        </section>

        @if ($reservations->isNotEmpty())
            <section class="overflow-hidden rounded-lg bg-white ring-1 ring-forest-900/6" aria-labelledby="r-stays">
                <h2 id="r-stays" class="border-b border-forest-900/6 px-4 py-3 font-semibold">Lưu trú</h2>
                <ul class="divide-y divide-forest-900/6">
                    @foreach ($reservations as $r)
                        <li class="flex flex-wrap items-center gap-3 px-4 py-3">
                            <div class="min-w-0 flex-1"><p class="font-medium">{{ $r->code }} · {{ $r->guest_name }}</p><p class="text-sm text-forest-900/60">{{ $r->check_in->format('d/m') }} → {{ $r->check_out->format('d/m') }} · {{ $r->status->getLabel() }}</p></div>
                            <a href="{{ route('invoices.show', ['kind' => 'stay', 'code' => $r->code]) }}" target="_blank" class="btn btn-secondary btn-sm">Hóa đơn PDF</a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
</div>
