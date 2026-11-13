<?php

declare(strict_types=1);

namespace App\Livewire\Stay;

use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentPurpose;
use App\Enums\Payment\PaymentStatus;
use App\Exceptions\Domain\DomainException;
use App\Models\Payment;
use App\Models\Reservation;
use App\Services\Payment\PaymentGatewayManager;
use App\Services\Payment\PaymentService;
use App\Services\Stay\FolioService;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Pay what is still owed on a stay — all of it or part — by VietQR (or the
 * online gateway). The amount offered comes from the server folio.
 */
final class PayBalance extends Component
{
    #[Locked]
    public string $code;

    public string $mode = 'full';

    public string $amount = '';

    public ?string $paymentReference = null;

    public function mount(Reservation $reservation): void
    {
        abort_unless($reservation->user_id === auth()->id(), 404);
        $this->code = $reservation->code;

        $open = $reservation->payments()->where('purpose', PaymentPurpose::Balance)->where('status', PaymentStatus::Pending)->latest('id')->first();
        $this->paymentReference = $open?->reference;
    }

    public function start(PaymentService $payments, PaymentGatewayManager $gateways): void
    {
        $reservation = $this->reservation();
        $method = $this->method($gateways);

        if ($method === null) {
            $this->addError('amount', __('Hiện chưa có phương thức thanh toán trực tuyến. Vui lòng thanh toán tại quầy.'));

            return;
        }

        $amount = null;
        if ($this->mode === 'partial') {
            $digits = preg_replace('/\D/', '', $this->amount) ?? '';
            if ($digits === '') {
                $this->addError('amount', __('Nhập số tiền muốn thanh toán.'));

                return;
            }
            $amount = Money::of($digits);
        }

        try {
            $payment = $payments->createBalancePayment(auth()->user(), $reservation, $method, $amount);
        } catch (DomainException $e) {
            $this->addError('amount', __($e->getMessage()));

            return;
        }

        if ($payment->method === PaymentMethod::Online) {
            $this->redirectRoute('payments.pay', $payment);

            return;
        }

        $this->paymentReference = $payment->reference;
    }

    public function change(): void
    {
        $this->paymentReference = null;
    }

    private function method(PaymentGatewayManager $gateways): ?PaymentMethod
    {
        foreach ([PaymentMethod::VietQr, PaymentMethod::Online] as $method) {
            if ($gateways->isAvailable($method)) {
                return $method;
            }
        }

        return null;
    }

    private function reservation(): Reservation
    {
        return Reservation::query()->where('user_id', auth()->id())->where('code', $this->code)->firstOrFail();
    }

    public function render(FolioService $folios, PaymentGatewayManager $gateways): View
    {
        $reservation = $this->reservation();
        $payment = $this->paymentReference
            ? Payment::query()->where('reference', $this->paymentReference)->where('user_id', auth()->id())->where('status', PaymentStatus::Pending)->first()
            : null;

        return view('livewire.stay.pay-balance', [
            'folio' => $folios->for($reservation),
            'payment' => $payment,
            'method' => $this->method($gateways),
        ]);
    }
}
