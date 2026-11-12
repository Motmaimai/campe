<?php

declare(strict_types=1);

namespace App\Support;

/** Vietnamese names for audit log actions shown in the admin. */
final class AuditLabels
{
    private const LABELS = [
        'banner.created' => 'Tạo banner', 'banner.deleted' => 'Xóa banner', 'banner.updated' => 'Sửa banner',
        'branch.created' => 'Tạo chi nhánh', 'branch.status_changed' => 'Đổi trạng thái chi nhánh', 'branch.updated' => 'Sửa chi nhánh',
        'email_template.saved' => 'Sửa mẫu email', 'invoice.issued' => 'Xuất hóa đơn',
        'order.paid_but_cancelled' => 'Đơn đã hủy nhưng có tiền về', 'order.cancelled' => 'Hủy đơn', 'order.rejected' => 'Từ chối đơn',
        'payment.amount_mismatch' => 'Sai số tiền chuyển khoản', 'payment.duplicate_capture_requires_review' => 'Khách chuyển khoản trùng',
        'payment.late_capture_requires_review' => 'Tiền về sau khi hết hạn', 'payment.recorded_at_desk' => 'Ghi nhận thu tại quầy',
        'payment.recorded_offline' => 'Ghi nhận đã thu', 'payment.refunded' => 'Hoàn tiền',
        'payment_settings.branch_account_removed' => 'Xóa tài khoản VietQR chi nhánh', 'payment_settings.updated' => 'Sửa cấu hình thanh toán',
        'reservation.cancelled_by_staff' => 'Nhân viên hủy đặt chỗ', 'reservation.checked_in' => 'Nhận phòng', 'reservation.checked_out' => 'Trả phòng',
        'reservation.checked_out_with_balance' => 'Trả phòng khi còn nợ', 'reservation.checkin_requested' => 'Khách yêu cầu nhận phòng',
        'reservation.checkout_requested' => 'Khách yêu cầu trả phòng', 'reservation.no_show' => 'Đánh dấu không đến',
        'reservation.paid_but_not_fulfillable' => 'Có tiền về nhưng không còn chỗ', 'reservation.units_assigned' => 'Gán chỗ',
        'review.moderated' => 'Duyệt đánh giá', 'stay_charge.charge_added' => 'Thêm phụ phí', 'stay_charge.discount_added' => 'Thêm giảm giá',
        'stay_charge.voided' => 'Hủy phụ phí/giảm giá', 'telegram_channel.saved' => 'Sửa kênh Telegram',
        'user.created' => 'Tạo người dùng', 'user.role_assigned' => 'Đổi vai trò người dùng', 'user.deactivated' => 'Vô hiệu hóa người dùng', 'user.activated' => 'Kích hoạt người dùng',
    ];

    public static function label(string $action): string
    {
        return self::LABELS[$action] ?? (string) str($action)->replace(['.', '_'], ' ')->ucfirst();
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return self::LABELS;
    }
}
