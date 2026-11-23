<x-layouts.app :title="__('Theo dõi đơn :code', ['code' => $order->code])" :noindex="true" header-variant="forest">
    <x-checkout.header :title="__('Đơn :code', ['code' => $order->code])">
        <x-slot:lead>{{ $order->branch->name }} · {{ $order->delivery_location }}</x-slot:lead>
    </x-checkout.header>

    <div class="container-campe my-6 grid gap-5 lg:grid-cols-2">
        <section class="card p-5 sm:p-7" aria-labelledby="guest-order-status">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="guest-order-status" class="text-xl font-bold">{{ __('Tình trạng đơn') }}</h2>
                <x-status-pill :status="$order->status" />
            </div>
            @if ($order->status === \App\Enums\Order\OrderStatus::AwaitingPayment)
                <p class="mt-2 text-sm text-forest-900/70">{{ __('Đơn đã được tạo. Quầy sẽ nhận đơn sau khi xác nhận thanh toán.') }}</p>
            @endif
            <ul class="my-4 divide-y divide-forest-900/10">
                @foreach ($order->items as $item)
                    <li class="flex justify-between gap-3 py-3"><div><strong>{{ $item->quantity }} × {{ $item->product_name }}</strong>
                        <p class="text-sm text-forest-900/65">{{ $item->variant_name }} @if ($item->modifiers->isNotEmpty()) · {{ $item->modifiers->pluck('option_name')->join(', ') }} @endif</p>
                    </div><span class="shrink-0">{{ format_money($item->line_total) }}</span></li>
                @endforeach
            </ul>
            <p class="flex justify-between gap-2 text-lg font-bold"><span>{{ __('Tổng cộng') }}</span>{{ $order->totalMoney()->format() }}</p>
            <p class="mt-3 text-sm text-forest-900/70">{{ __('Giữ liên kết này để theo dõi đơn trong 24 giờ.') }}</p>
            <a class="btn btn-secondary btn-sm mt-4" href="{{ request()->fullUrl() }}">{{ __('Cập nhật trạng thái') }}</a>
        </section>

        <section class="card p-5 sm:p-7" aria-labelledby="guest-payment">
            <h2 id="guest-payment" class="text-xl font-bold">{{ __('Thanh toán') }}</h2>
            <p class="mt-2">{{ $order->payment_method->getLabel() }} @if ($payment) · {{ $payment->status->getLabel() }} @endif</p>
            @if ($qrSvg)
                <div class="my-4 mx-auto max-w-56 [&>svg]:h-auto [&>svg]:w-full" role="img" aria-label="{{ __('Mã VietQR thanh toán') }}">{!! $qrSvg !!}</div>
            @endif
            @if ($instruction)
                <dl class="mt-4 grid gap-2">
                    @foreach ($instruction->details as $label => $value)
                        <div class="flex flex-wrap justify-between gap-2"><dt>{{ __($label) }}</dt><dd class="font-semibold">{{ $value }}</dd></div>
                    @endforeach
                </dl>
                <p class="mt-3 text-sm">{{ __('Sau khi chuyển khoản, bấm Cập nhật trạng thái để xem kết quả đối soát.') }}</p>
            @elseif ($order->payment_method->requiresPrepayment() && $payment?->status === \App\Enums\Payment\PaymentStatus::Pending)
                @if ($payment->expires_at?->isPast())
                    <p class="mt-3 text-sm">{{ __('Thời hạn chuyển khoản đã hết. Hãy hỏi nhân viên nếu bạn đã chuyển tiền.') }}</p>
                @else
                <p class="mt-3 text-sm">{{ __('Chưa tải được hướng dẫn chuyển khoản. Hãy cập nhật trang hoặc hỏi nhân viên.') }}</p>
                @endif
            @endif
        </section>
    </div>
</x-layouts.app>
