# Thông báo Telegram

## Thiết lập

1. Tạo bot với **@BotFather** → nhận *Bot Token*.
2. Thêm bot vào nhóm của lễ tân/quầy, gửi một tin nhắn, lấy *Chat ID* (nhóm thường bắt đầu bằng `-100`).
3. Admin → Quản lý Email & thông báo → **Telegram** → *Thêm kênh Telegram*:
   tên nhóm, Bot Token, Chat ID, **chi nhánh** (hoặc tất cả), **sự kiện** nhận thông báo, bật/tắt.
4. **Kiểm tra kết nối** (gọi `getMe`, lưu tên bot) và **Gửi thử**.

## Sự kiện

Đặt chỗ: tạo, xác nhận, hủy, yêu cầu nhận phòng, đã nhận phòng, yêu cầu trả phòng, đã trả phòng.
Đơn hàng: đơn mới, xác nhận, bắt đầu chuẩn bị, sẵn sàng, hoàn thành, hủy.
Thanh toán: đã nhận thanh toán, thanh toán một phần.

## Nội dung

Tiêu đề có emoji (VD `🏕️ CAMPE – CÓ ĐẶT CHỖ MỚI`, `☕ CAMPE – CÓ ĐƠN HÀNG MỚI`), mã, tên khách,
**số điện thoại đã che** (`0912***678`), chi nhánh, khu vực, ngày, số khách, tổng tiền, còn phải thu, trạng thái.
Không gửi email, ghi chú khách hay thông tin thanh toán.

## Kỹ thuật

- `telegram_channels.bot_token` mã hóa (`encrypted`), ẩn khỏi JSON, không đưa ngược ra form; Admin chỉ thấy `1234…wxyz`.
- `TelegramService::queueFor` tạo một `telegram_messages` cho mỗi kênh đăng ký (khóa duy nhất) → job `SendTelegramMessage` (4 lần thử, 30s/2 phút/10 phút).
- Lỗi mạng/API được viết lại không chứa token; token bị thay bằng `[token]` nếu Telegram trả về.
- **Lịch sử Telegram**: trạng thái, số lần gửi, lỗi, **Gửi lại** (Quản trị hệ thống).
- Chỉ Quản trị hệ thống cấu hình kênh.
- Máy chủ cần truy cập `https://api.telegram.org`.
