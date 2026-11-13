<?php

declare(strict_types=1);

namespace App\Services\Notification;

use App\Enums\Notification\ActivityEvent;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Reservation;
use App\Services\Stay\FolioService;
use Illuminate\Database\Eloquent\Model;

/**
 * Staff-facing Telegram text (HTML parse mode). Only what the team needs to
 * act: code, name, masked phone, unit, dates, amounts, status — never email
 * addresses, notes or payment details.
 */
final class TelegramFormatter
{
    public function __construct(private readonly FolioService $folios) {}

    public function format(ActivityEvent $event, Model $subject): string
    {
        $heading = match ($event) {
            ActivityEvent::ReservationCreated => '🏕️ CAMPE – CÓ ĐẶT CHỖ MỚI',
            ActivityEvent::ReservationConfirmed => '✅ CAMPE – ĐẶT CHỖ ĐÃ XÁC NHẬN',
            ActivityEvent::ReservationCancelled => '❌ CAMPE – ĐẶT CHỖ BỊ HỦY',
            ActivityEvent::CheckInRequested => '🛎️ CAMPE – KHÁCH YÊU CẦU NHẬN PHÒNG',
            ActivityEvent::CheckedIn => '🔑 CAMPE – ĐÃ NHẬN PHÒNG',
            ActivityEvent::CheckOutRequested => '🧳 CAMPE – KHÁCH YÊU CẦU TRẢ PHÒNG',
            ActivityEvent::CheckedOut => '👋 CAMPE – ĐÃ TRẢ PHÒNG',
            ActivityEvent::OrderCreated => '☕ CAMPE – CÓ ĐƠN HÀNG MỚI',
            ActivityEvent::OrderConfirmed => '👍 CAMPE – ĐƠN ĐÃ XÁC NHẬN',
            ActivityEvent::OrderPreparing => '🔥 CAMPE – ĐƠN ĐANG CHUẨN BỊ',
            ActivityEvent::OrderReady => '🔔 CAMPE – ĐƠN SẴN SÀNG PHỤC VỤ',
            ActivityEvent::OrderCompleted => '🎉 CAMPE – ĐƠN HOÀN THÀNH',
            ActivityEvent::OrderCancelled => '🚫 CAMPE – ĐƠN BỊ HỦY',
            ActivityEvent::PaymentSucceeded => '💰 CAMPE – ĐÃ NHẬN THANH TOÁN',
            ActivityEvent::PaymentPartial => '💵 CAMPE – THANH TOÁN MỘT PHẦN',
            default => '📣 CAMPE – '.mb_strtoupper($event->getLabel()),
        };

        $lines = match (true) {
            $subject instanceof Reservation => $this->reservation($subject),
            $subject instanceof Order => $this->order($subject),
            $subject instanceof Payment => $this->payment($subject),
            default => [],
        };

        $body = collect($lines)->filter(fn ($v) => $v !== null && $v !== '')
            ->map(fn ($value, $label) => '• '.e($label).': <b>'.e((string) $value).'</b>')
            ->join("\n");

        return '<b>'.e($heading)."</b>\n\n".$body;
    }

    /** "0912 345 678" → "0912***678". */
    public static function maskPhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone) ?? '';

        return strlen($digits) < 7 ? ($digits ?: null) : substr($digits, 0, 4).'***'.substr($digits, -3);
    }

    /** @return array<string, ?string> */
    private function reservation(Reservation $r): array
    {
        $r->loadMissing(['branch', 'accommodationType', 'units']);
        $folio = $this->folios->for($r);

        return [
            'Mã đặt chỗ' => $r->code,
            'Khách hàng' => $r->guest_name,
            'Số điện thoại' => self::maskPhone($r->guest_phone),
            'Chi nhánh' => $r->branch->name,
            'Khu vực' => $r->accommodationType->name.($r->units->isNotEmpty() ? ' – '.$r->units->pluck('name')->join(', ') : ''),
            'Nhận phòng' => $r->check_in->format('d/m/Y').' '.substr((string) $r->branch->check_in_time, 0, 5),
            'Trả phòng' => $r->check_out->format('d/m/Y').' '.substr((string) $r->branch->check_out_time, 0, 5),
            'Số khách' => str_pad((string) $r->guests, 2, '0', STR_PAD_LEFT),
            'Tổng tiền' => $folio->total->format(),
            'Còn phải thu' => $folio->balance->isZero() ? null : $folio->balance->format(),
            'Trạng thái' => $r->stayPhase()->getLabel(),
        ];
    }

    /** @return array<string, ?string> */
    private function order(Order $o): array
    {
        $o->loadMissing(['branch', 'items', 'reservation']);

        return [
            'Mã đơn' => $o->code,
            'Khách hàng' => $o->customer_name,
            'Vị trí' => $o->delivery_location ?: $o->type->getLabel(),
            'Lưu trú' => $o->reservation?->code,
            'Sản phẩm' => $o->items->map(fn ($i) => $i->quantity.'× '.$i->product_name.' ('.$i->variant_name.')')->join(', '),
            'Tổng tiền' => format_money($o->total, $o->currency),
            'Thanh toán' => $o->payment_method->getLabel(),
            'Thời gian' => $o->created_at?->setTimezone($o->branch->timezone)->format('H:i d/m'),
            'Trạng thái' => $o->status->getLabel(),
            'Chi nhánh' => $o->branch->name,
        ];
    }

    /** @return array<string, ?string> */
    private function payment(Payment $p): array
    {
        $payable = $p->payable;

        return [
            'Số tiền' => format_money($p->amount, $p->currency),
            'Phương thức' => $p->method->getLabel(),
            'Mã giao dịch' => $p->reference,
            'Cho' => $payable instanceof Reservation ? 'Đặt chỗ '.$payable->code : ($payable instanceof Order ? 'Đơn '.$payable->code : null),
            'Khách hàng' => $payable instanceof Reservation ? $payable->guest_name : ($payable instanceof Order ? $payable->customer_name : null),
            'Chi nhánh' => $payable?->branch?->name,
        ];
    }
}
