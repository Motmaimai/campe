# Phân tích tồn nguyên liệu và tài sản

| Chỉ số | Nguồn và công thức | Hành động |
|---|---|---|
| Tồn sổ, giữ, khả dụng | food_balances và nguyên liệu tracked. Khả dụng = on_hand − reserved | Mở Kho nguyên liệu theo chi nhánh |
| Cạn tồn | Available ≤ 0 trên dòng tracked đã có balance | Mở chứng từ nhập, kiểm kê hoặc kiểm tra đơn đang giữ |
| Giá trị tồn | SUM food_balances.value của các dòng tracked | Giá trị tồn sổ hiện thời, không phải doanh thu hay giá trị lô riêng |
| Sự cố chưa xử lý | room_inspection_incidents Open/Acknowledged/Disputed | Mở đặt chỗ liên quan, bao gồm tình trạng hỏng/thiếu/lệch |
| Biên bản đang chờ | room_handovers AwaitingSignatures | Mở danh sách lưu trú để xử lý biên bản |
| Phòng đang bảo trì | accommodation_units Maintenance | Mở quản lý hạng chỗ/vật dụng của branch |

Bản kho hiện chưa có mức tối thiểu, quy cách hết hạn/lô hoặc bảng phân bổ giá xuất theo từng món. Dashboard hiện cạn tồn theo khả dụng. Công suất và công thức xem trong Kho nguyên liệu. Không mô hình hóa nguyên liệu chậm luân chuyển khi chưa có ngưỡng được duyệt.

Mẫu bàn giao chứa dữ liệu kiểm tra phiên bản. Chưa có sổ cái tài sản riêng cho từng món đồ vật lý và SLA kiểm định định kỳ. Dashboard hiển thị sự cố thật và biên bản chờ ký, không suy tổng số tài sản tốt/hỏng từ các mẫu hoặc các lần kiểm tra trùng nhau.
