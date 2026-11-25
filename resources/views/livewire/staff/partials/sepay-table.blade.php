<div class="overflow-x-auto campe-scroll">
    <table @class(['campe-table' => $filament, 'min-w-[44rem] w-full text-left text-sm [&_td]:border-t [&_td]:border-forest-900/10 [&_td]:p-3 [&_td]:align-top [&_th]:bg-forest-50 [&_th]:p-3' => ! $filament]) aria-label="Danh sách giao dịch SePay">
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
                    <td>
                        @php($matched = $event->sepay_result === \App\Enums\Payment\SepayEventResult::Matched)
                        @if ($filament)
                            <x-filament::badge :color="$matched ? 'success' : 'warning'">{{ $event->sepay_result->getLabel() }}</x-filament::badge>
                        @else
                            <x-staff.badge :tone="$matched ? 'success' : 'warn'">{{ $event->sepay_result->getLabel() }}</x-staff.badge>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5">Chưa có giao dịch trong phạm vi đã chọn.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
