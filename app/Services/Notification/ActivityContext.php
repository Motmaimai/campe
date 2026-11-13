<?php

declare(strict_types=1);

namespace App\Services\Notification;

use App\Enums\Order\OrderType;
use App\Enums\Payment\PaymentMethod;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Payment\PaymentService;
use App\Services\Stay\FolioService;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;

/**
 * Turns the subject of an activity (user, reservation, order, payment) into
 * the plain facts messages need: who to tell, which branch, and template
 * variables. Values are plain strings; renderers escape them.
 */
final class ActivityContext
{
    public function __construct(private readonly FolioService $folios) {}

    /** @return array{email: ?string, user_id: ?int, branch_id: ?int} */
    public function recipient(Model $subject): array
    {
        return match (true) {
            $subject instanceof User => ['email' => $subject->email, 'user_id' => $subject->id, 'branch_id' => null],
            $subject instanceof Reservation => ['email' => $subject->guest_email ?: $subject->user?->email, 'user_id' => $subject->user_id, 'branch_id' => $subject->branch_id],
            $subject instanceof Order => ['email' => $subject->customer_email ?: $subject->user?->email, 'user_id' => $subject->user_id, 'branch_id' => $subject->branch_id],
            $subject instanceof Payment => $this->recipient($subject->payable),
            default => ['email' => null, 'user_id' => null, 'branch_id' => null],
        };
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, string>
     */
    public function variables(Model $subject, array $extra = []): array
    {
        $vars = ['app_url' => url('/'), 'brand_name' => 'Campe', 'hotline' => (string) config('campe.brand.hotline')];

        if ($subject instanceof User) {
            $vars += ['customer_name' => $subject->name, 'customer_email' => $subject->email, 'customer_phone' => (string) $subject->phone];
        }

        if ($subject instanceof Payment) {
            $vars += [
                'payment_amount' => format_money($subject->amount, $subject->currency),
                'payment_reference' => $subject->reference,
                'payment_method' => $subject->method->getLabel(),
                'refund_amount' => isset($extra['amount']) ? format_money((string) $extra['amount'], $subject->currency) : '',
            ];
            $subject = $subject->payable;
        }

        if ($subject instanceof Reservation) {
            $subject->loadMissing(['branch', 'accommodationType', 'units']);
            $folio = $this->folios->for($subject);
            $vars += [
                'customer_name' => $subject->guest_name,
                'customer_email' => $subject->guest_email,
                'customer_phone' => $subject->guest_phone,
                'reservation_code' => $subject->code,
                'reservation_date' => $subject->created_at?->setTimezone($subject->branch->timezone)->format('d/m/Y'),
                'checkin_date' => $subject->check_in->format('d/m/Y'),
                'checkout_date' => $subject->check_out->format('d/m/Y'),
                'checkin_time' => substr((string) $subject->branch->check_in_time, 0, 5),
                'checkout_time' => substr((string) $subject->branch->check_out_time, 0, 5),
                'nights' => (string) $subject->nights,
                'guests' => (string) $subject->guests,
                'branch_name' => $subject->branch->name,
                'branch_phone' => (string) $subject->branch->phone,
                'room_name' => $subject->accommodationType->name.($subject->units->isNotEmpty() ? ' ('.$subject->units->pluck('name')->join(', ').')' : ''),
                'total_amount' => $folio->total->format(),
                'paid_amount' => $folio->paid->format(),
                'remaining_amount' => $folio->balance->format(),
                'reservation_url' => route('reservations.show', $subject),
                'checkin_url' => route('reservations.checkin', $subject),
                'invoice_url' => route('invoices.show', ['stay', $subject->code]),
                'payment_qr_url' => route('reservations.show', $subject).'#thanh-toan',
                'review_url' => route('reservations.show', $subject).'#danh-gia',
                'payable_label' => 'đặt chỗ '.$subject->code,
                'cancellation_reason' => (string) $subject->cancellation_reason,
            ];
        }

        if ($subject instanceof Order) {
            $subject->loadMissing(['branch', 'items']);
            $paid = $subject->payment_method === PaymentMethod::ChargeToStay ? null : $this->orderPaid($subject);
            $vars += [
                'customer_name' => $subject->customer_name,
                'customer_email' => (string) $subject->customer_email,
                'customer_phone' => $subject->customer_phone,
                'order_code' => $subject->code,
                'branch_name' => $subject->branch->name,
                'branch_phone' => (string) $subject->branch->phone,
                'total_amount' => format_money($subject->total, $subject->currency),
                'paid_amount' => $paid?->format() ?? 'Ghi vào hóa đơn lưu trú',
                'remaining_amount' => $paid ? $subject->totalMoney()->minus($paid)->format() : '0 ₫',
                'order_url' => route('orders.show', $subject),
                'invoice_url' => route('invoices.show', ['order', $subject->code]),
                'payment_qr_url' => route('orders.show', $subject),
                'order_pickup_note' => $subject->type === OrderType::Pickup ? 'mời bạn ghé quầy nhận món' : 'nhân viên đang mang tới cho bạn',
                'payable_label' => 'đơn '.$subject->code,
                'cancellation_reason' => $subject->cancellation_reason ? 'Lý do: '.$subject->cancellation_reason.'.' : '',
                'room_name' => (string) $subject->delivery_location,
            ];
        }

        foreach (['reset_url', 'reset_expires_minutes'] as $key) {
            if (isset($extra[$key])) {
                $vars[$key] = (string) $extra[$key];
            }
        }

        return array_map(fn ($v) => (string) $v, $vars);
    }

    /** Pre-rendered summary blocks (system HTML, values escaped). @return array<string, string> */
    public function blocks(Model $subject): array
    {
        if ($subject instanceof Payment) {
            $subject = $subject->payable;
        }

        if ($subject instanceof Reservation) {
            $folio = $this->folios->for($subject);
            $rows = [
                'Mã đặt chỗ' => $subject->code,
                'Điểm đến' => $subject->branch->name,
                'Chỗ ở' => $subject->accommodationType->name.' × '.$subject->quantity,
                'Nhận phòng' => $subject->check_in->format('d/m/Y').' từ '.substr((string) $subject->branch->check_in_time, 0, 5),
                'Trả phòng' => $subject->check_out->format('d/m/Y').' trước '.substr((string) $subject->branch->check_out_time, 0, 5),
                'Số khách' => (string) $subject->guests,
                'Tổng tiền' => $folio->total->format(),
            ];
            $pay = ['Tổng tiền' => $folio->total->format(), 'Đã thanh toán' => $folio->paid->format(), 'Còn phải thanh toán' => $folio->balance->format()];

            return ['reservation_summary' => $this->table($rows), 'payment_summary' => $this->table($pay), 'order_summary' => ''];
        }

        if ($subject instanceof Order) {
            $rows = [];
            foreach ($subject->items as $item) {
                $rows[$item->quantity.'× '.$item->product_name.' ('.$item->variant_name.')'] = format_money($item->line_total, $subject->currency);
            }
            $rows['Tổng cộng'] = format_money($subject->total, $subject->currency);

            return ['order_summary' => $this->table($rows), 'payment_summary' => $this->table(['Tổng cộng' => format_money($subject->total, $subject->currency)]), 'reservation_summary' => ''];
        }

        return ['reservation_summary' => '', 'order_summary' => '', 'payment_summary' => ''];
    }

    private function orderPaid(Order $order): Money
    {
        return $order->totalMoney()->minus(app(PaymentService::class)->orderBalance($order));
    }

    /** @param array<string, string> $rows */
    private function table(array $rows): string
    {
        $html = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:16px 0;border:1px solid #e1e8e3;border-radius:10px;border-collapse:separate;overflow:hidden">';
        $last = array_key_last($rows);
        foreach ($rows as $label => $value) {
            $border = $label === $last ? '' : 'border-bottom:1px solid #eef2ef;';
            $html .= '<tr><td style="padding:10px 14px;color:#5b6b62;font-size:14px;'.$border.'">'.e($label).'</td>'
                .'<td align="right" style="padding:10px 14px;font-weight:600;font-size:14px;color:#16291f;'.$border.'">'.e($value).'</td></tr>';
        }

        return $html.'</table>';
    }
}
