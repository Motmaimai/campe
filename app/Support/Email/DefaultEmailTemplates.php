<?php

declare(strict_types=1);

namespace App\Support\Email;

/**
 * Vietnamese default templates, one per event key. Inserted when the email
 * tables are created and by `php artisan campe:email-templates:sync` (missing
 * keys only — admins' edits are never overwritten).
 *
 * Variables: {{customer_name}}, {{reservation_code}}, … (see EmailVariables).
 * Block variables ({{reservation_summary}}, {{order_summary}},
 * {{payment_summary}}) are rendered by the system. A link with
 * class="button" is styled as the main call to action.
 */
final class DefaultEmailTemplates
{
    public const STAY_THANK_YOU_HTML = '<p>Xin chào {{customer_name}},</p><p>Cảm ơn bạn đã chọn <strong>{{branch_name}}</strong> cho chuyến đi vừa qua. Campe gửi bạn hồ sơ lưu trú <strong>{{reservation_code}}</strong> để bạn tiện tra cứu và lưu lại.</p>{{stay_closeout_summary}}<p><a class="button" href="{{reservation_url}}">Mở hồ sơ chuyến đi</a></p><p>Campe rất mong được nghe <a href="{{review_url}}">đánh giá của bạn</a> về kỳ nghỉ. Hẹn gặp lại bạn trong chuyến đi tiếp theo!</p>';

    /** @return list<array{key: string, name: string, group: string, subject: string, html: string}> */
    public static function all(): array
    {
        $t = fn (string $key, string $name, string $group, string $subject, string $html) => compact('key', 'name', 'group', 'subject', 'html');

        return [
            $t('account.welcome', 'Chào mừng đăng ký', 'account', 'Chào mừng bạn đến với Campe, {{customer_name}}!',
                '<p>Xin chào {{customer_name}},</p><p>Tài khoản Campe của bạn đã được tạo thành công. Từ giờ bạn có thể đặt chỗ cắm trại, gọi đồ uống và làm thủ tục nhận/trả phòng ngay trên điện thoại.</p><p><a class="button" href="{{app_url}}">Khám phá điểm đến</a></p><p>Hẹn gặp bạn bên lửa trại!</p>'),
            $t('account.password_reset', 'Đặt lại mật khẩu', 'account', 'Đặt lại mật khẩu tài khoản Campe',
                '<p>Xin chào {{customer_name}},</p><p>Chúng tôi nhận được yêu cầu đặt lại mật khẩu cho tài khoản {{customer_email}}. Liên kết có hiệu lực trong {{reset_expires_minutes}} phút.</p><p><a class="button" href="{{reset_url}}">Đặt lại mật khẩu</a></p><p>Nếu bạn không yêu cầu, hãy bỏ qua email này — mật khẩu của bạn không thay đổi.</p>'),

            $t('reservation.created', 'Tiếp nhận đặt chỗ', 'reservation', 'Campe đã nhận yêu cầu đặt chỗ {{reservation_code}}',
                '<p>Xin chào {{customer_name}},</p><p>Chúng tôi đã nhận yêu cầu đặt chỗ của bạn tại <strong>{{branch_name}}</strong> và đang giữ chỗ trong lúc chờ thanh toán.</p>{{reservation_summary}}<p>Vui lòng hoàn tất thanh toán <strong>{{remaining_amount}}</strong> để được xác nhận.</p><p><a class="button" href="{{payment_qr_url}}">Thanh toán ngay</a></p>'),
            $t('reservation.confirmed', 'Xác nhận đặt chỗ', 'reservation', 'Đặt chỗ {{reservation_code}} đã được xác nhận',
                '<p>Xin chào {{customer_name}},</p><p>Đặt chỗ của bạn tại <strong>{{branch_name}}</strong> đã được xác nhận. Hẹn gặp bạn!</p>{{reservation_summary}}<p><a class="button" href="{{reservation_url}}">Xem chuyến đi</a></p><p>Bạn có thể làm thủ tục nhận phòng trực tuyến từ 1 ngày trước ngày đến.</p>'),
            $t('reservation.cancelled', 'Hủy đặt chỗ', 'reservation', 'Đặt chỗ {{reservation_code}} đã được hủy',
                '<p>Xin chào {{customer_name}},</p><p>Đặt chỗ <strong>{{reservation_code}}</strong> tại {{branch_name}} đã được hủy.</p>{{reservation_summary}}<p>Nếu bạn đã thanh toán, bộ phận chăm sóc khách hàng sẽ liên hệ về khoản hoàn tiền theo chính sách hủy.</p>'),
            $t('reservation.expired', 'Hết hạn giữ chỗ', 'reservation', 'Hết thời gian giữ chỗ {{reservation_code}}',
                '<p>Xin chào {{customer_name}},</p><p>Chúng tôi chưa nhận được thanh toán đúng hạn nên chỗ <strong>{{reservation_code}}</strong> đã được nhả cho khách khác.</p><p><a class="button" href="{{app_url}}">Đặt lại</a></p>'),
            $t('reservation.checkin_reminder', 'Nhắc nhận phòng', 'reservation', 'Ngày mai bạn nhận phòng tại {{branch_name}}',
                '<p>Xin chào {{customer_name}},</p><p>Chỉ còn một ngày nữa là đến chuyến đi của bạn. Làm thủ tục nhận phòng trực tuyến để tiết kiệm thời gian tại quầy.</p>{{reservation_summary}}<p><a class="button" href="{{checkin_url}}">Làm thủ tục nhận phòng</a></p>'),
            $t('reservation.checked_in', 'Xác nhận nhận phòng', 'reservation', 'Chào mừng bạn đến {{branch_name}}',
                '<p>Xin chào {{customer_name}},</p><p>Bạn đã nhận phòng <strong>{{room_name}}</strong>. Chúc bạn có kỳ nghỉ thật vui! Bạn có thể gọi đồ uống và ghi vào hóa đơn lưu trú ngay trên điện thoại.</p><p><a class="button" href="{{reservation_url}}">Mở chuyến đi của tôi</a></p>'),
            $t('reservation.checkout_reminder', 'Nhắc trả phòng', 'reservation', 'Hôm nay là ngày trả phòng tại {{branch_name}}',
                '<p>Xin chào {{customer_name}},</p><p>Giờ trả phòng hôm nay là {{checkout_time}}. Bạn có thể xem tổng hợp chi phí, thanh toán phần còn lại và gửi yêu cầu trả phòng trực tuyến.</p>{{payment_summary}}<p><a class="button" href="{{reservation_url}}">Trả phòng trực tuyến</a></p>'),
            $t('reservation.checked_out', 'Xác nhận trả phòng', 'reservation', 'Hoàn tất trả phòng {{reservation_code}} — hóa đơn của bạn',
                '<p>Xin chào {{customer_name}},</p><p>Bạn đã hoàn tất trả phòng tại {{branch_name}}. Hóa đơn lưu trú được đính kèm email này.</p>{{payment_summary}}<p><a class="button" href="{{invoice_url}}">Xem hóa đơn</a></p><p>Cảm ơn bạn đã đồng hành cùng Campe!</p>'),
            $t('reservation.thank_you', 'Cảm ơn sau lưu trú', 'care', 'Cảm ơn bạn đã ghé {{branch_name}}',
                self::STAY_THANK_YOU_HTML),

            $t('order.created', 'Nhận đơn hàng', 'order', 'Campe đã nhận đơn {{order_code}}',
                '<p>Xin chào {{customer_name}},</p><p>Quầy {{branch_name}} đã nhận đơn của bạn.</p>{{order_summary}}<p><a class="button" href="{{order_url}}">Theo dõi đơn</a></p>'),
            $t('order.preparing', 'Đơn đang chuẩn bị', 'order', 'Đơn {{order_code}} đang được chuẩn bị',
                '<p>Xin chào {{customer_name}},</p><p>Barista đang chuẩn bị đơn <strong>{{order_code}}</strong> cho bạn.</p><p><a class="button" href="{{order_url}}">Theo dõi đơn</a></p>'),
            $t('order.ready', 'Đơn sẵn sàng', 'order', 'Đơn {{order_code}} đã sẵn sàng',
                '<p>Xin chào {{customer_name}},</p><p>Đơn <strong>{{order_code}}</strong> đã sẵn sàng phục vụ — {{order_pickup_note}}.</p><p><a class="button" href="{{order_url}}">Xem đơn</a></p>'),
            $t('order.completed', 'Đơn hoàn thành', 'order', 'Đơn {{order_code}} đã hoàn thành',
                '<p>Xin chào {{customer_name}},</p><p>Cảm ơn bạn! Đơn <strong>{{order_code}}</strong> đã hoàn thành.</p>{{order_summary}}<p><a class="button" href="{{invoice_url}}">Xem hóa đơn</a></p>'),
            $t('order.cancelled', 'Đơn bị hủy', 'order', 'Đơn {{order_code}} đã bị hủy',
                '<p>Xin chào {{customer_name}},</p><p>Đơn <strong>{{order_code}}</strong> đã bị hủy. {{cancellation_reason}}</p><p>Nếu bạn đã thanh toán, khoản tiền sẽ được hoàn theo chính sách của Campe.</p>'),

            $t('payment.succeeded', 'Thanh toán thành công', 'payment', 'Campe đã nhận {{payment_amount}} — {{payment_reference}}',
                '<p>Xin chào {{customer_name}},</p><p>Chúng tôi đã nhận được khoản thanh toán <strong>{{payment_amount}}</strong> ({{payment_method}}) cho {{payable_label}}.</p>{{payment_summary}}<p><a class="button" href="{{invoice_url}}">Xem hóa đơn</a></p>'),
            $t('payment.partial', 'Thanh toán một phần', 'payment', 'Đã nhận {{payment_amount}} — còn {{remaining_amount}}',
                '<p>Xin chào {{customer_name}},</p><p>Chúng tôi đã nhận <strong>{{payment_amount}}</strong> cho {{payable_label}}. Số tiền còn lại: <strong>{{remaining_amount}}</strong>.</p>{{payment_summary}}<p><a class="button" href="{{payment_qr_url}}">Thanh toán phần còn lại</a></p>'),
            $t('payment.failed', 'Giao dịch thất bại', 'payment', 'Giao dịch {{payment_reference}} chưa thành công',
                '<p>Xin chào {{customer_name}},</p><p>Giao dịch <strong>{{payment_reference}}</strong> ({{payment_amount}}) cho {{payable_label}} chưa thành công. Bạn có thể thử lại bằng phương thức khác.</p><p><a class="button" href="{{payment_qr_url}}">Thanh toán lại</a></p>'),
            $t('payment.refunded', 'Hoàn tiền', 'payment', 'Campe đã hoàn {{refund_amount}} cho bạn',
                '<p>Xin chào {{customer_name}},</p><p>Chúng tôi đã hoàn <strong>{{refund_amount}}</strong> cho {{payable_label}} (giao dịch {{payment_reference}}). Thời gian tiền về tài khoản tùy ngân hàng của bạn.</p>'),
        ];
    }
}
