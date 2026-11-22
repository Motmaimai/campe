# Recipe BOM, yield và capacity

## Phát hành và chọn phiên bản

Công thức có draft, published và archived. Một version published được chọn theo hiệu lực và branch. Thứ tự đề xuất là variant tại branch, variant toàn hệ thống, product tại branch, product toàn hệ thống. Fallback product chỉ áp dụng cho size được đánh dấu dùng chung. Khoảng hiệu lực dạng [from, to) với thời điểm UTC, khi publish khóa recipe và kiểm tra overlap. Version đã phát hành bất biến, chỉnh sửa bằng clone rồi publish mới. Quyền publish riêng theo scope, ghi audit và xem trước ảnh hưởng.

Một version size chứa nguyên liệu, bao bì và định mức cho một đơn vị bán. Modifier có delta theo option, có thể thêm hoặc thay thế dòng đã chỉ định. Từ chối công thức thiếu, tổng âm, chọn hai rule thay thế cùng mục hoặc modifier tham chiếu sai Product. Nguyên liệu optional chỉ đưa vào khi option được chọn. Quy đổi quy cách mua về đơn vị gốc g, ml, cái, phần hoặc đơn vị riêng. Chuyển khối lượng–thể tích cần hệ số mật độ được duyệt theo nguyên liệu; thay quy cách tạo version mới. Nguyên liệu không theo dõi tồn vẫn có thể có định mức và giá chuẩn, loại khỏi phép giữ và capacity.

## Công thức

- Net là lượng thực sự cần trong thành phẩm. Yield là tỷ phần đầu vào tạo thành lượng net. Gross = net / yield. Hao hụt định mức = gross − net. Gross 100 ml / 0,95 = 105,263158 ml ở scale 6. Validate 0 < yield ≤ 1.
- Quy đổi mỗi thành phần, cộng theo ingredient và tổng số món của giỏ, áp dụng làm tròn nhất quán theo quantum của nguyên liệu khi ghi/giữ. Ví dụ bao bì theo cái có quantum 1. Snapshot giữ đúng số lượng đã áp dụng.
- Available = tồn được phép bán − giữ còn hiệu lực, trong đó tồn bị khóa/hết hạn chỉ loại một lần. Nếu giữ đã nằm trên lô bị khóa/hết hạn, đánh dấu thiếu thực hiện và xử lý lại phân bổ trước khi tính khả dụng. Capacity(variant, tổ hợp option) = min floor(available / gross) trên nguyên liệu theo dõi có gross > 0. Min trả về nguyên liệu giới hạn, kể cả đồng hạng.
- Ví dụ cà phê 2.000/20 = 100, sữa 5.000/50 = 100, đường 800/10 = 80. Capacity = 80. Dự báo bổ sung trừ nhu cầu đang chờ chưa giữ, ghi rõ đây là dự báo. Hai món dùng chung đường có capacity riêng, khi bán cùng giỏ phải cộng gross chung trước khi so với tồn.
- Mode theo dõi có BOM thiếu hoặc không còn phiên bản hiệu lực trả về lỗi cấu hình. Món hợp lệ chỉ dùng nguyên liệu không theo dõi hiển thị ngoài giới hạn kho. Món bật inventory enforcement thiếu BOM không được coi là còn bán.

Snapshot tại checkout gồm BOM version, modifier, unit, lượng net/gross/yield, chuyển đổi, branch, giá chuẩn dự tính và tên nguyên liệu. Khi pha chế đóng băng thêm giá vốn xuất kho. Báo cáo dùng snapshot của order thay vì tính lại từ recipe mới.
