# Tích hợp POS, QR và Web

| Mốc | Lợi ích | Hạn chế | Đề xuất |
|---|---|---|---|
| A. Tạo đơn | Chặn thiếu trước khi cấp QR thanh toán, giữ được tồn cuối trước khi khách trả | Đơn bỏ dở có thể khóa nguyên liệu | Giữ có thời hạn ngay trong checkout của đơn đã qua định giá. Giỏ hàng chưa giữ |
| B. Xác nhận | Nhu cầu đáng tin hơn, ít giữ cho đơn bỏ dở | Khách có thể đã trả tiền rồi mới phát hiện thiếu | Duy trì hoặc xác nhận lại allocation đã giữ, không xuất ở đây |
| C. Bắt đầu pha chế | Tồn giảm gần lúc nguyên liệu được dùng, phân biệt hủy trước/sau | Cần staff bấm đúng bước và xử lý lỗi lô | Xuất gross theo BOM khi vào Preparing, cùng transaction với đổi trạng thái |
| D. Hoàn thành | Dễ triển khai nếu chỉ đếm đơn bán | Che mất nguyên liệu đã pha cho đơn bị hủy, tồn hiển thị cao sai | Dùng để đo sản lượng giao khách, không dùng cho lần xuất đầu |

## Luồng chuẩn

1. Web/QR dùng OrderService::place. POS giữ orchestration PosOrderService::checkout và OrderService::createCounterOrder. Dùng OrderPricingService để xác nhận variant/option rồi gom gross của cả giỏ.
2. Trong transaction tạo order, ghi snapshot và giữ tồn đủ toàn giỏ. Nếu thiếu trả lỗi nghiệp vụ thân thiện trước khởi tạo payment mới hoặc ghi thu. POS thông báo thiếu trước khi nhận tiền bằng quy trình quầy đã thống nhất.
3. Online AwaitingPayment giữ tới payment_due_by. QR tiền mặt/Pending dùng thời hạn tiếp nhận cần duyệt. Khi chuyển Confirmed, giữ tồn tới pha chế hoặc xử lý ngoại lệ có tác nhân. Nếu timeout khi payment đã ghi nhận, đưa vào hàng chờ xử lý, không tự hủy tài chính.
4. Đi từ Confirmed sang Preparing, xác nhận lot còn bán được, xuất theo snapshot, trừ on_hand lẫn reserved đúng một lần. Nếu giữ mất hiệu lực, thử phân bổ lại dưới khóa; thiếu thì giữ nguyên order state và hiển thị ngoại lệ. Ready và Completed không xuất lại. Nếu có lối shortcut POS, buộc chạy cùng invariant xuất trước khi hoàn thành.
5. Hủy/từ chối/hết hạn trước pha chế giải phóng giữ. Sau pha chế, giữ nguyên xuất đã ghi. Nếu đồ đã pha phải bỏ, ghi lý do và hao hụt liên kết movement gốc để không trừ kho thêm. Chỉ reversal khi có bằng chứng nguyên liệu thực sự hoàn nguyên hoặc lỗi ghi sổ đã duyệt. Refund và trả tồn là hai nghiệp vụ riêng.
6. Payment đến sau hủy/hết hạn đi luồng đối soát thanh toán hiện có. Giữ nguyên trạng thái hủy và không tự khôi phục giữ kho. Trường hợp nghiệp vụ muốn phục vụ lại dùng quyết định mới và kiểm tra tồn mới.

## Điểm tích hợp và khóa

OrderService::apply hiện là nơi các runner đổi trạng thái. Gắn nghiệp vụ kho theo transition/use case trong transaction, bao phủ cả releaseCounterOrder, handlePaymentSucceeded, cancelByCustomer, transition và expireUnpaid. Dùng ActivityOccurred sau commit cho thông báo và báo cáo. Không dùng listener queue làm cơ chế ghi tồn chính.

Rà và đồng nhất lock graph của order, payment, reservation lưu trú và kho trước khi bật. Hiện có cả hướng payment → order và order → payment cần kiểm tra. Mục tiêu là một thứ tự khóa duy nhất cho order/payment ở tất cả entry point, rồi khóa balance/lot theo khóa tăng dần, với các khóa lưu trú có vị trí thống nhất. Không thực hiện I/O mạng dưới khóa. Replay cùng idempotency key trả đơn và giữ cũ hoặc no-op, payload khác báo xung đột. Ràng buộc unique theo nguồn movement và allocation bảo vệ cả khi callback chạy nhiều lần.

## Hiển thị và rollout

API khách chỉ trả sold out/available và lựa chọn có thể đổi. Staff được thấy nguyên nhân theo quyền. Trạng thái manual unavailable luôn ưu tiên. Cache POS danh mục và giá hiện tại giữ riêng khỏi availability; client refresh theo branch/version, checkout luôn đọc trạng thái mới dưới khóa. Đơn trước rollout không có snapshot được gắn chế độ legacy. Feature flag theo branch chạy off → shadow → enforce, theo dõi số lỗi thiếu tồn, hold quá hạn, lock wait và webhook trễ.
