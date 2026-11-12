<?php

declare(strict_types=1);

namespace App\Enums\Notification;

use Filament\Support\Contracts\HasLabel;

/**
 * Business events that customers (email) and staff (Telegram) can be told
 * about. The value is the stable key used by email templates, Telegram
 * subscriptions and de-duplication.
 */
enum ActivityEvent: string implements HasLabel
{
    case AccountWelcome = 'account.welcome';
    case AccountPasswordReset = 'account.password_reset';
    case AccountUpdated = 'account.updated';

    case ReservationCreated = 'reservation.created';
    case ReservationConfirmed = 'reservation.confirmed';
    case ReservationCancelled = 'reservation.cancelled';
    case ReservationExpired = 'reservation.expired';
    case CheckInReminder = 'reservation.checkin_reminder';
    case CheckInRequested = 'reservation.checkin_requested';
    case CheckedIn = 'reservation.checked_in';
    case CheckOutReminder = 'reservation.checkout_reminder';
    case CheckOutRequested = 'reservation.checkout_requested';
    case CheckedOut = 'reservation.checked_out';
    case StayThankYou = 'reservation.thank_you';

    case OrderCreated = 'order.created';
    case OrderConfirmed = 'order.confirmed';
    case OrderPreparing = 'order.preparing';
    case OrderReady = 'order.ready';
    case OrderCompleted = 'order.completed';
    case OrderCancelled = 'order.cancelled';

    case PaymentSucceeded = 'payment.succeeded';
    case PaymentPartial = 'payment.partial';
    case PaymentFailed = 'payment.failed';
    case PaymentRefunded = 'payment.refunded';
    case InvoiceIssued = 'invoice.issued';

    public function getLabel(): string
    {
        return match ($this) {
            self::AccountWelcome => 'Chào mừng đăng ký',
            self::AccountPasswordReset => 'Đặt lại mật khẩu',
            self::AccountUpdated => 'Thay đổi thông tin tài khoản',
            self::ReservationCreated => 'Tiếp nhận đặt chỗ',
            self::ReservationConfirmed => 'Xác nhận đặt chỗ',
            self::ReservationCancelled => 'Hủy đặt chỗ',
            self::ReservationExpired => 'Hết hạn giữ chỗ',
            self::CheckInReminder => 'Nhắc nhận phòng',
            self::CheckInRequested => 'Yêu cầu nhận phòng',
            self::CheckedIn => 'Xác nhận nhận phòng',
            self::CheckOutReminder => 'Nhắc trả phòng',
            self::CheckOutRequested => 'Yêu cầu trả phòng',
            self::CheckedOut => 'Xác nhận trả phòng',
            self::StayThankYou => 'Cảm ơn sau lưu trú',
            self::OrderCreated => 'Đơn hàng mới',
            self::OrderConfirmed => 'Xác nhận đơn hàng',
            self::OrderPreparing => 'Đơn đang chuẩn bị',
            self::OrderReady => 'Đơn sẵn sàng phục vụ',
            self::OrderCompleted => 'Đơn hoàn thành',
            self::OrderCancelled => 'Đơn bị hủy',
            self::PaymentSucceeded => 'Thanh toán thành công',
            self::PaymentPartial => 'Thanh toán một phần',
            self::PaymentFailed => 'Giao dịch thất bại',
            self::PaymentRefunded => 'Hoàn tiền',
            self::InvoiceIssued => 'Gửi hóa đơn',
        };
    }

    /** Events staff can subscribe to on Telegram. @return list<self> */
    public static function staffEvents(): array
    {
        return [
            self::ReservationCreated, self::ReservationConfirmed, self::ReservationCancelled,
            self::CheckInRequested, self::CheckedIn, self::CheckOutRequested, self::CheckedOut,
            self::OrderCreated, self::OrderConfirmed, self::OrderPreparing, self::OrderReady,
            self::OrderCompleted, self::OrderCancelled,
            self::PaymentSucceeded, self::PaymentPartial,
        ];
    }
}
