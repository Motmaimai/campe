<?php

declare(strict_types=1);

namespace App\Services\Notification;

use App\Enums\Handover\HandoverStatus;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\RoomHandover;
use App\Services\Stay\FolioService;

final class StayCloseoutEmail
{
    public function __construct(private readonly FolioService $folios) {}

    public function render(Reservation $reservation): string
    {
        $reservation->loadMissing(['branch', 'accommodationType', 'units']);
        $folio = $this->folios->for($reservation);
        $timezone = $reservation->branch->timezone;

        $payments = $reservation->payments->where('branch_id', $reservation->branch_id)->map(function (Payment $payment) use ($timezone): array {
            $refund = $payment->refundedMoney();

            return [
                'title' => $payment->amountMoney()->format().' · '.$payment->status->getLabel(),
                'detail' => $payment->method->getLabel().' · '.$payment->purpose->getLabel().' · '.$payment->reference
                    .' · '.($payment->succeeded_at ?? $payment->created_at)->setTimezone($timezone)->format('H:i d/m/Y')
                    .($refund->isZero() ? '' : ' · Đã hoàn '.$refund->format()),
            ];
        });

        $documents = $reservation->handovers()
            ->where('branch_id', $reservation->branch_id)
            ->whereIn('status', [HandoverStatus::Completed, HandoverStatus::Disputed])
            ->whereNotNull('pdf_path')->orderBy('id')->get()
            ->map(fn (RoomHandover $handover): array => [
                'title' => $handover->type->getLabel(),
                'detail' => collect([
                    'Phiên bản '.$handover->version,
                    $handover->status->getLabel(),
                    $handover->completed_at?->setTimezone($timezone)->format('H:i d/m/Y'),
                ])->filter()->join(' · '),
                'url' => route('handover.pdf', $handover),
            ]);

        return view('emails.stay-closeout', [
            'stay' => [
                'Chỗ ở' => $reservation->accommodationType->name.' × '.$reservation->quantity,
                'Phòng đã sử dụng' => $reservation->units->pluck('name')->join(', ') ?: '—',
                'Nhận phòng' => vn_date($reservation->check_in),
                'Trả phòng' => vn_date($reservation->check_out),
                'Thời lượng' => $reservation->nights.' đêm · '.$reservation->guests.' khách',
            ],
            'totals' => [
                'Tiền phòng' => $folio->roomTotal->format(),
                'Đồ uống ghi phòng' => $folio->ordersTotal->format(),
                'Phụ phí' => $folio->chargesTotal->format(),
                'Giảm giá' => $folio->discountsTotal->format(),
                'Tổng chi phí' => $folio->total->format(),
                'Đã thanh toán sau hoàn tiền' => $folio->paid->format(),
                'Còn phải thanh toán' => $folio->balance->format(),
            ],
            'details' => $folio->chargedOrders->map(fn ($order) => [
                'title' => 'Đơn '.$order->code,
                'detail' => $order->totalMoney()->format(),
            ])->concat($folio->charges->map(fn ($charge) => [
                'title' => $charge->kind->getLabel().' · '.$charge->description,
                'detail' => $charge->amountMoney()->format(),
            ])),
            'payments' => $payments,
            'documents' => $documents,
            'invoiceUrl' => route('invoices.show', ['stay', $reservation->code]),
        ])->render();
    }

    public function preview(): string
    {
        return view('emails.stay-closeout', [
            'stay' => ['Chỗ ở' => 'Lều chuông glamping × 1', 'Phòng đã sử dụng' => 'Lều A3', 'Nhận phòng' => '15/11/2026', 'Trả phòng' => '17/11/2026', 'Thời lượng' => '2 đêm · 2 khách'],
            'totals' => ['Tiền phòng' => '2.600.000 ₫', 'Đồ uống ghi phòng' => '100.000 ₫', 'Phụ phí' => '0 ₫', 'Giảm giá' => '0 ₫', 'Tổng chi phí' => '2.700.000 ₫', 'Đã thanh toán sau hoàn tiền' => '2.700.000 ₫', 'Còn phải thanh toán' => '0 ₫'],
            'details' => [['title' => 'Đơn D76E76G8', 'detail' => '100.000 ₫']],
            'payments' => [
                ['title' => '1.000.000 ₫ · Đã thanh toán', 'detail' => 'Quét mã VietQR · Đặt cọc · CPAYMAU01 · 14:00 15/11/2026'],
                ['title' => '1.700.000 ₫ · Đã thanh toán', 'detail' => 'Tiền mặt · Thu tại quầy · CPAYMAU02 · 11:45 17/11/2026'],
            ],
            'documents' => [
                ['title' => 'Bàn giao nhận phòng', 'detail' => 'Phiên bản 1 · Đã ký hoàn tất · 14:15 15/11/2026', 'url' => '#'],
                ['title' => 'Bàn giao trả phòng', 'detail' => 'Phiên bản 1 · Đã ký hoàn tất · 11:50 17/11/2026', 'url' => '#'],
            ],
            'invoiceUrl' => url('/invoices/stay/R7AQU7KM'),
        ])->render();
    }
}
