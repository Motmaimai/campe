<div class="mx-auto max-w-3xl px-4 py-6 sm:px-6 sm:py-10">
    <header class="flex items-center gap-3">
        <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-forest-800 text-white"><x-heroicon-s-fire class="h-5 w-5" /></span>
        <div><p class="font-bold">Campe · {{ $r->branch->name }}</p><p class="text-sm text-forest-900/60">{{ $handover->type->getLabel() }}</p></div>
    </header>

    @if ($done)
        <div class="mt-10 rounded-lg bg-white p-8 text-center ring-1 ring-forest-900/8" role="status">
            <x-heroicon-o-check-circle class="mx-auto h-12 w-12 text-forest-700" />
            <p class="mt-3 text-lg font-semibold">Cảm ơn quý khách. Đã ghi nhận.</p>
            <p class="mt-1 text-sm text-forest-900/60">Bản biên bản có chữ ký sẽ có trong trang “Chuyến đi của tôi” sau khi nhân viên xác nhận.</p>
            @if ($inPerson)<a href="{{ route('staff.handovers.show', $handover) }}" class="btn btn-secondary mt-6">Trả máy cho nhân viên</a>@endif
        </div>
    @elseif (! $live)
        <div class="mt-10 rounded-lg bg-white p-8 text-center ring-1 ring-forest-900/8" role="alert">
            <p class="text-lg font-semibold">Liên kết này không còn hiệu lực.</p>
            <p class="mt-1 text-sm text-forest-900/60">Biên bản đã được ký, đã thay đổi hoặc liên kết đã hết hạn. Vui lòng liên hệ quầy lễ tân.</p>
        </div>
    @else
        <dl class="mt-6 grid grid-cols-2 gap-3 rounded-lg bg-white p-4 text-sm ring-1 ring-forest-900/8 sm:grid-cols-4">
            <div><dt class="text-forest-900/55">Mã đặt chỗ</dt><dd class="font-semibold">{{ $r->code }}</dd></div>
            <div><dt class="text-forest-900/55">Khách</dt><dd class="font-semibold">{{ $r->guest_name }}</dd></div>
            <div><dt class="text-forest-900/55">Chỗ ở</dt><dd class="font-semibold">{{ $handover->items->pluck('unit_name')->filter()->unique()->join(', ') ?: $r->accommodationType->name }}</dd></div>
            <div><dt class="text-forest-900/55">Ngày ở</dt><dd class="font-semibold">{{ $r->check_in->format('d/m') }} → {{ $r->check_out->format('d/m') }}</dd></div>
        </dl>

        <h1 class="mt-8 text-xl font-bold">Vui lòng kiểm tra danh sách tài sản</h1>
        @foreach ($groups as $unit => $items)
            <section class="mt-4 overflow-hidden rounded-lg bg-white ring-1 ring-forest-900/8">
                <h2 class="bg-ivory-50 px-4 py-2 text-sm font-semibold">{{ $unit }}</h2>
                <table class="w-full text-sm">
                    <thead class="text-left text-xs text-forest-900/55"><tr><th class="px-4 py-2 font-medium">Tài sản</th>@if ($checkout)<th class="px-2 py-2 font-medium">Khi nhận</th>@endif<th class="px-2 py-2 font-medium">{{ $checkout ? 'Khi trả' : 'Số lượng' }}</th><th class="px-4 py-2 font-medium">Tình trạng</th></tr></thead>
                    <tbody class="divide-y divide-forest-900/6">
                        @foreach ($items as $item)
                            <tr @class(['bg-red-50' => $checkout && $item->differs()])>
                                <td class="px-4 py-2.5">{{ $item->name }}@if ($item->notes)<br><span class="text-forest-900/55">{{ $item->notes }}</span>@endif</td>
                                @if ($checkout)<td class="px-2 py-2.5 whitespace-nowrap">{{ $item->expected_quantity }} · {{ $item->expected_condition?->getLabel() }}</td>@endif
                                <td class="px-2 py-2.5 whitespace-nowrap">{{ $item->actual_quantity ?? '—' }} {{ $item->unit }}</td>
                                <td class="px-4 py-2.5">{{ $item->condition?->getLabel() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        @endforeach

        @if ($checkout && $handover->incidents->isNotEmpty())
            <p class="mt-4 rounded-md bg-ember-500/10 px-4 py-3 text-sm text-ember-600">Có {{ $handover->incidents->count() }} điểm khác so với lúc nhận phòng (tô đỏ). Ghi nhận này không tự động phát sinh chi phí; mọi khoản phí (nếu có) do quản lý xem xét.</p>
        @endif

        <section class="mt-6 rounded-lg bg-white p-4 text-sm ring-1 ring-forest-900/8">
            <h2 class="font-semibold">Điều khoản</h2>
            <p class="mt-2 whitespace-pre-line text-forest-900/80">{{ $handover->terms }}</p>
        </section>

        @if ($failure)<p class="mt-4 rounded-md bg-red-50 px-4 py-2.5 text-sm text-red-800" role="alert">{{ $failure }}</p>@endif

        <section class="mt-6 rounded-lg bg-white p-4 ring-1 ring-forest-900/8">
            <label class="block text-sm font-medium" for="signer-name">Họ tên người ký</label>
            <input id="signer-name" wire:model="name" maxlength="120" autocomplete="name" class="mt-1 h-11 w-full rounded-md border-0 bg-ivory-50 text-base ring-1 ring-forest-900/10 focus:ring-2 focus:ring-forest-700/40">
            @if ($inPerson)
                <label class="mt-3 flex items-start gap-2 text-sm"><input type="checkbox" wire:model="identityChecked" class="mt-0.5 rounded"> <span>(Nhân viên) Tôi đã đối chiếu giấy tờ tùy thân của khách.</span></label>
            @endif
            <x-staff.signature-pad action="sign" class="mt-4" label="Chữ ký của khách" button="Tôi xác nhận & ký" />
        </section>

        <details class="mt-4 rounded-lg bg-white p-4 ring-1 ring-forest-900/8">
            <summary class="cursor-pointer text-sm font-medium">Tôi không đồng ý với nội dung biên bản</summary>
            <textarea wire:model="comment" rows="3" maxlength="2000" placeholder="Ghi rõ điểm chưa đúng" class="mt-3 w-full rounded-md border-0 bg-ivory-50 text-base ring-1 ring-forest-900/10"></textarea>
            <button type="button" wire:click="disagree" class="btn btn-secondary btn-sm mt-2">Gửi ý kiến</button>
        </details>
    @endif
</div>
