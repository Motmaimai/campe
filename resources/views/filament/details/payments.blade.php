@if ($payments !== null)
    <x-filament::section heading="Giao dịch thanh toán" icon="heroicon-o-banknotes">
        <ul class="detail-list">
            @forelse ($payments->take(10) as $payment)
                <li>
                    <strong>{{ $payment->amountMoney()->format() }}</strong> · {{ $payment->reference }}
                    <x-filament::badge :color="$payment->status->getColor()">{{ $payment->status->getLabel() }}</x-filament::badge>
                    <div class="detail-muted">{{ $payment->method->getLabel() }} · {{ $payment->purpose->getLabel() }}</div>
                    <div class="detail-muted">
                        {{ $payment->succeeded_at ? 'Đã thu' : 'Tạo giao dịch' }}
                        {{ ($payment->succeeded_at ?? $payment->created_at)->setTimezone($timezone)->format('H:i · d/m/Y') }}
                        @if ($payment->recordedBy) · {{ $payment->recordedBy->name }} @endif
                    </div>
                    @if ($payment->proof_path && auth()->user()->role->canAccessStaff())
                        <a href="{{ route('staff.payments.proof', $payment->reference) }}" target="_blank" rel="noopener">Xem ảnh giao dịch</a>
                    @endif
                    @if ($payment->customer_proof_path && auth()->user()->role->canAccessStaff())
                        <a href="{{ route('staff.payments.proof', ['reference' => $payment->reference, 'source' => 'customer']) }}" target="_blank" rel="noopener">Biên lai khách gửi</a>
                    @endif
                </li>
            @empty
                <li class="detail-muted">Chưa có giao dịch.</li>
            @endforelse
        </ul>
        @if ($payments->count() > 10)
            <p class="detail-muted">Đang hiển thị 10 giao dịch gần nhất.</p>
        @endif
    </x-filament::section>
@endif
