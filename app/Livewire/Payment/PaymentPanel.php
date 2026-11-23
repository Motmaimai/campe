<?php

declare(strict_types=1);

namespace App\Livewire\Payment;

use App\Enums\Payment\PaymentStatus;
use App\Exceptions\Domain\DomainException;
use App\Http\Controllers\PaymentController;
use App\Models\Payment;
use App\Services\Payment\PaymentService;
use App\Support\VietQr;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * What the payer does next for one pending payment: a VietQR code with
 * copyable transfer details, bank details, or a button to a hosted page.
 * When the provider confirms automatically it polls the server (the only
 * source of truth for payment status) and reloads the page once the payment
 * is no longer pending.
 */
final class PaymentPanel extends Component
{
    use WithFileUploads;

    public ?TemporaryUploadedFile $customerProof = null;

    #[Locked]
    public string $reference;

    public function mount(Payment $payment): void
    {
        abort_unless(auth()->check() && $payment->user_id === auth()->id(), 404);
        $this->reference = $payment->reference;
    }

    public function checkStatus(): void
    {
        $payment = $this->payment();

        if ($payment->status !== PaymentStatus::Pending) {
            $this->redirect(PaymentController::payableUrlFor($payment));
        }
    }

    public function reportTransfer(PaymentService $payments): void
    {
        $payment = $this->payment();
        $this->validate([
            'customerProof' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
        ], [], ['customerProof' => 'ảnh biên lai']);

        try {
            $payments->reportCustomerTransfer(auth()->user(), $payment, $this->customerProof);
            $this->reset('customerProof');
        } catch (DomainException $e) {
            $this->addError('customerProof', $e->getMessage());
        }
    }

    private function payment(): Payment
    {
        // Re-scoped to the signed-in payer on every request.
        abort_unless(auth()->check(), 404);

        return Payment::query()->where('user_id', auth()->id())->where('reference', $this->reference)->firstOrFail();
    }

    public function render(PaymentService $payments): View
    {
        $payment = $this->payment();
        $instruction = null;
        $error = null;

        if ($payment->status === PaymentStatus::Pending) {
            try {
                $instruction = $payments->instructionFor($payment);
            } catch (DomainException $e) {
                $error = $e->getMessage();
            }
        }

        return view('livewire.payment.payment-panel', [
            'payment' => $payment,
            'instruction' => $instruction,
            'error' => $error,
            'qrSvg' => $instruction?->qrPayload ? VietQr::svg($instruction->qrPayload) : null,
        ]);
    }
}
