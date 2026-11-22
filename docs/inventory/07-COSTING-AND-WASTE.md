# Giá vốn, hao hụt và đối soát

| Phương pháp | Điểm mạnh | Chi phí và rủi ro |
|---|---|---|
| Bình quân gia quyền di động | Dễ chạy theo chi nhánh, phù hợp khi nhập thường xuyên | Cần khóa và lưu giá trị tồn chính xác, xử lý làm tròn, stock về 0 và trả NCC |
| FIFO | Truy vết cost layer/lô, minh bạch với hàng giá biến động | Phải quản lý layer, reversal từng lô và chuyển kho phức tạp |
| Standard cost | Dùng dự toán, so sánh và lập giá bán | Có chênh so với nhập thực tế, cần cập nhật định kỳ |

Đề xuất WAC theo branch/kho khi nhập thực tế. FIFO tính giá là tùy chọn tương lai. FEFO ưu tiên xuất lô sắp hết hạn nếu triển khai lô và độc lập với WAC. Standard cost là đường chuẩn cho phân tích.

- WAC mới = (giá trị tồn + giá trị nhập hợp lệ) / (lượng tồn + lượng nhập). Ví dụ 1.000 g trị giá 200.000 ₫ cộng 500 g trị giá 120.000 ₫ cho WAC 213,333333 ₫/g. Giữ cả giá trị tồn để không tích lũy sai số. Giá vốn chuyển kho giữ đúng giá trị từ nguồn. Trả NCC và đảo phải giữ tham chiếu giá trị và được kiểm tra sau khi duyệt.
- Giá chuẩn món = Σ gross từng nguyên liệu × giá chuẩn tương ứng, gồm bao bì, tùy chọn và hao hụt định mức. Giá vốn ghi sổ = Σ gross thực xuất theo snapshot × giá xuất lúc ghi nhận. Giá vốn đo được cần dữ liệu đo độc lập. Khi xuất hết lượng, phân bổ phần giá trị còn dư vào dòng xuất cuối. Tránh float; lưu version giá mua, tiền tệ, đơn vị và thông tin thuế/chiết khấu theo chính sách chốt.
- Lợi nhuận gộp = doanh thu thuần theo chính sách (giảm giá, hoàn tiền và thuế theo quy tắc đã duyệt) − giá vốn. Biên gộp = lợi nhuận gộp / doanh thu thuần khi mẫu số dương. Doanh thu hiện có tiếp tục qua reporting và folio, tránh cộng lại order ghi phòng. Đây là biên gộp hàng bán, chưa bao gồm vận hành. Đơn hủy đã pha có thể tạo chi phí mà không có doanh thu.

## Mô hình đối soát

So sánh theo branch, nguyên liệu, kỳ và nguồn đo. Theo món chỉ khi đo gắn trực tiếp order/batch hoặc có quy tắc phân bổ được phê duyệt. Expected để kiểm soát kho = Σ gross snapshot của số ly đã pha trong kỳ, kể cả pha rồi hủy, và xử lý output batch theo phạm vi. Chỉ số kỳ vọng theo ly bán tách riêng. Actual là phiếu xuất đo độc lập, cân đo batch hoặc lượng suy ra từ kiểm kê đã đối chiếu. Xuất tự động theo BOM có nhãn tiêu hao lý thuyết ghi sổ.

Variance = actual − expected. Variance % = variance / expected × 100 nếu expected > 0. Ví dụ 100 ly × 20 g = 2.000 g, cân thực tế 2.150 g → +150 g, +7,5%. Khi xuất 2.000 g theo BOM trước đó, lượng điều chỉnh cần ghi là phần chênh 150 g, nếu đã ghi riêng hao hụt gồm trong 150 g thì trừ phần đã ghi. Nếu một lô nguyên liệu dùng cho nhiều món và số đo chỉ theo kho, giữ variance ở cấp branch/ingredient.

| Nhóm | Quy tắc phân loại |
|---|---|
| Hao hụt định mức | Gross − net, nằm trong expected |
| Hao hụt sản xuất | Phần đo được có nguồn. Phân biệt đã nằm trong lượng actual và phần cần ghi movement riêng |
| Hư hỏng/hết hạn, vỡ, nội bộ | Movement riêng khi lấy từ tồn chưa xuất. Lý do, người ghi, thời gian, branch và bằng chứng |
| Chênh kiểm kê | Phần dư sau khi đối chiếu các movement, lý do đã biết và mốc đếm |
| Thất thoát chưa giải thích | Cảnh báo điều tra. Không tự kết luận nhân viên có lỗi hoặc phân về món |

Tỷ lệ hao hụt dùng mất mát / đầu vào đo được, với mẫu số dương. Đóng kỳ, cân bằng nguồn đo và chứng từ before publish. Phân biệt số liệu coi là đo trực tiếp, suy ra từ kiểm kê hay được phân bổ.
