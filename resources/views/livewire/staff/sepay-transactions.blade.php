<div class="campe-sepay">
    <style>
        .campe-sepay { padding: 1rem; }
        .campe-sepay-toolbar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; }
        .campe-sepay-reload { display: inline-flex; align-items: center; gap: .45rem; padding: .55rem .8rem; border: 1px solid currentColor; border-radius: .65rem; font-size: .875rem; font-weight: 600; }
        .campe-sepay-reload:hover { background: color-mix(in srgb, currentColor 7%, transparent); }
        .campe-sepay-reload:disabled { opacity: .65; }
        .campe-sepay-reload svg { width: 1rem; height: 1rem; }
        .campe-sepay-filters, .campe-sepay-totals { display: flex; gap: .75rem; flex-wrap: wrap; margin: 1rem 0; }
        .campe-sepay-filters label { display: grid; gap: .3rem; flex: 1 1 9rem; font-size: .875rem; }
        .campe-sepay-filters :is(input, select), .campe-sepay-totals div { padding: .65rem; border: 1px solid currentColor; border-color: color-mix(in srgb, currentColor 22%, transparent); border-radius: .65rem; background: transparent; color: inherit; }
        .campe-sepay-totals div { flex: 1 1 9rem; }
        .campe-sepay-totals dt { font-size: .8rem; opacity: .8; }
        .campe-sepay-totals dd { font-weight: 700; font-size: 1.2rem; }
        .campe-sepay-scroll { overflow: auto; }
        .campe-sepay table { width: 100%; min-width: 46rem; border-collapse: collapse; font-size: .875rem; }
        .campe-sepay :is(th, td) { padding: .7rem; text-align: left; vertical-align: top; border-bottom: 1px solid color-mix(in srgb, currentColor 17%, transparent); }
        .campe-sepay small { display: block; opacity: .8; max-width: 22rem; overflow-wrap: anywhere; }
        .campe-sepay-pages { margin-top: 1rem; }
    </style>

    <div class="campe-sepay-toolbar">
        <div>
            @if ($staffBranchId !== null)
                <h1 class="text-2xl font-bold">Giao dịch SePay</h1>
            @endif
            <p class="text-sm">Tổng tiền vào dựa trên webhook SePay trong phạm vi đang xem. Dùng mã thanh toán hoặc nội dung chuyển khoản để tra cứu.</p>
        </div>
        <button type="button" class="campe-sepay-reload" wire:click="refreshTransactions" wire:loading.attr="disabled" wire:target="refreshTransactions">
            <x-heroicon-o-arrow-path aria-hidden="true" />
            <span wire:loading.remove wire:target="refreshTransactions">Tải lại</span>
            <span wire:loading wire:target="refreshTransactions">Đang tải lại…</span>
        </button>
    </div>
    @unless (auth()->user()->isSuperAdmin() && $staffBranchId === null)
        <p class="text-sm">Danh sách chỉ gồm giao dịch đã gắn với thanh toán của chi nhánh trong phạm vi của bạn. Giao dịch chưa xác định chi nhánh do quản trị hệ thống đối chiếu.</p>
    @endunless

    <div class="campe-sepay-filters">
        <label>Mã hoặc nội dung giao dịch
            <input wire:model.live.debounce.350ms="search" type="search" maxlength="100">
        </label>
        <label>Từ ngày <input wire:model.live="from" type="date"></label>
        <label>Đến ngày <input wire:model.live="through" type="date"></label>
        @if ($staffBranchId === null && (count($branches) > 1 || auth()->user()->isSuperAdmin()))
            <label>Chi nhánh
                <select wire:model.live="branchId">
                    <option value="">Tất cả trong phạm vi</option>
                    @foreach ($branches as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>
            </label>
        @endif
        <label>Kết quả đối soát
            <select wire:model.live="result">
                <option value="">Tất cả</option>
                @foreach ($results as $option)
                    <option value="{{ $option->value }}">{{ $option->getLabel() }}</option>
                @endforeach
            </select>
        </label>
    </div>
    <p wire:loading class="text-sm" role="status">Đang cập nhật…</p>

    @if ($filterError)
        <p role="alert">{{ $filterError }}</p>
    @else
        <dl class="campe-sepay-totals">
            <div><dt>Webhook</dt><dd>{{ $summary['count'] }}</dd></div>
            <div><dt>Tiền vào ghi nhận</dt><dd>{{ format_money($summary['incoming']) }}</dd></div>
            <div><dt>Tiền đã khớp</dt><dd>{{ format_money($summary['matched']) }}</dd></div>
            <div><dt>Ngoài kết quả đã khớp</dt><dd>{{ $summary['review'] }}</dd></div>
        </dl>
        <div class="campe-sepay-scroll">
            <table aria-label="Danh sách giao dịch SePay">
                <thead><tr><th scope="col">Nhận webhook</th><th scope="col">Giao dịch ngân hàng</th><th scope="col">Thanh toán Campe</th><th scope="col">Tiền vào</th><th scope="col">Kết quả webhook</th></tr></thead>
                <tbody>
                    @forelse ($events as $event)
                        <tr wire:key="sepay-{{ $event->id }}">
                            <td>{{ $event->created_at->timezone($timezone)->format('H:i d/m/Y') }}</td>
                            <td>
                                <strong>{{ \Illuminate\Support\Str::limit(is_scalar($event->payload['referenceCode'] ?? null) ? (string) $event->payload['referenceCode'] : $event->event_id, 100) }}</strong>
                                <small>{{ \Illuminate\Support\Str::limit(is_string($event->payload['content'] ?? null) ? $event->payload['content'] : '', 160) }}</small>
                            </td>
                            <td>
                                @if ($event->payment)
                                    <strong>{{ $event->payment->reference }}</strong>
                                    <small>{{ $event->payment->branch?->name }} · {{ $event->payment->status->getLabel() }}</small>
                                    <small>Cần thanh toán {{ format_money($event->payment->amount, $event->payment->currency) }}</small>
                                    @if ($staffBranchId !== null && $event->payment->customer_proof_path)
                                        <a href="{{ route('staff.payments.proof', ['reference' => $event->payment->reference, 'source' => 'customer']) }}" class="underline">Biên lai khách gửi</a>
                                    @endif
                                @else
                                    Chưa gắn thanh toán
                                @endif
                            </td>
                            <td>{{ $event->sepay_amount !== null ? format_money($event->sepay_amount) : '—' }}</td>
                            <td><strong>{{ $event->sepay_result->getLabel() }}</strong></td>
                        </tr>
                    @empty
                        <tr><td colspan="5">Chưa có giao dịch trong phạm vi đã chọn.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="campe-sepay-pages">{{ $events->links() }}</div>
    @endif
</div>
