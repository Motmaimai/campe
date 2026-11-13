<?php

declare(strict_types=1);

namespace App\Services\Invoice;

use App\Models\Invoice;
use App\Models\Order;
use App\Models\Reservation;
use App\Services\Payment\PaymentService;
use Barryvdh\DomPDF\Facade\Pdf;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/** Renders an invoice as an A4 PDF (DejaVu Sans covers every Vietnamese diacritic). */
final class InvoicePdf
{
    public function __construct(
        private readonly InvoiceService $invoices,
        private readonly PaymentService $payments,
    ) {}

    public function render(Invoice $invoice): string
    {
        return Pdf::loadView('pdf.invoice', $this->data($invoice))
            ->setPaper('a4')
            ->setOption(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false, 'dpi' => 120])
            ->output();
    }

    public static function filename(Invoice $invoice): string
    {
        return 'HoaDon-'.$invoice->code.'.pdf';
    }

    /** @return array<string, mixed> */
    public function data(Invoice $invoice): array
    {
        $invoice->loadMissing(['invoiceable', 'branch.province', 'issuer']);
        $payable = $invoice->invoiceable;
        $payment = $this->invoices->paymentFor($invoice);
        $qr = null;

        if ($payment !== null) {
            $instruction = $this->payments->instructionFor($payment);
            if ($instruction->qrPayload !== null) {
                $png = (new QRCode(new QROptions([
                    'outputType' => QROutputInterface::GDIMAGE_PNG,
                    'outputBase64' => true,
                    'eccLevel' => EccLevel::M,
                    'scale' => 8,
                    'quietzoneSize' => 2,
                ])))->render($instruction->qrPayload);
                $qr = ['image' => $png, 'details' => $instruction->details, 'payload' => $instruction->qrPayload];
            }
        }

        return [
            'invoice' => $invoice,
            'branch' => $invoice->branch,
            'reference' => match (true) {
                $payable instanceof Reservation => 'Đặt chỗ '.$payable->code,
                $payable instanceof Order => 'Đơn hàng '.$payable->code,
                default => null,
            },
            'stay' => $payable instanceof Reservation ? $payable->loadMissing('accommodationType') : null,
            'qr' => $qr,
            'logo' => 'data:image/svg+xml;base64,'.base64_encode(self::LOGO),
            'tz' => $invoice->branch->timezone ?: config('campe.display_timezone'),
        ];
    }

    private const LOGO = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 40 40" width="40" height="40"><rect width="40" height="40" rx="11" fill="#1f3d2f"/><path d="M20 8 7.5 31h25L20 8Z" fill="#f7f2e8"/><path d="M20 17.5 15 31h10l-5-13.5Z" fill="#c8793f"/></svg>';
}
