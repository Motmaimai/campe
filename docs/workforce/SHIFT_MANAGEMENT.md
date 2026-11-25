# Quản lý ca

Tạo mẫu theo chi nhánh hoặc mẫu toàn hệ thống với Super Admin. Mẫu chứa giờ địa phương, phút nghỉ, loại tính giờ nghỉ, khoảng nhận ca sớm và ngưỡng đi muộn. Giờ kết thúc nhỏ hơn giờ bắt đầu là ca qua đêm. Phân ca tạo bản nháp. Quản lý công bố từng ca để nhân viên thấy lịch. Khóa bản ghi nhân viên khi phân ca để kiểm tra chồng lấn, kể cả khác chi nhánh. Giới hạn tổng giờ, quy tắc nghỉ giữa ca, lịch lặp và phân ca hàng loạt chưa có.

Trong Admin, chọn ngày bắt đầu và ngày kết thúc để tạo một ca nháp mỗi ngày cho nhân viên theo mẫu, tính cả hai ngày. Ca qua đêm sử dụng ngày bắt đầu để xác định ngày phân ca. Nếu một ngày bị trùng lịch, hệ thống hủy toàn bộ lần phân ca và báo ngày bị trùng.

Sửa mẫu đang được sử dụng sẽ tạo mẫu thay thế cho các lượt phân ca mới. Xóa mẫu đang được sử dụng sẽ lưu trữ mẫu và bỏ khỏi danh sách chọn. Các ca đã phân vẫn tham chiếu mẫu cũ. Chỉ Super Admin có thể sửa hoặc xóa mẫu toàn hệ thống.

Kéo thả hoặc chọn Đổi ngày giữ nguyên nhân viên và khung giờ địa phương, kể cả giờ kết thúc vào hôm sau. Máy chủ kiểm tra lịch trùng giữa các chi nhánh và chặn đổi ca có lịch sử chấm công, yêu cầu chấm công hoặc đề nghị đổi ca đang chờ. Ca đã công bố chỉ đổi được khi cả giờ bắt đầu cũ lẫn mới đều ở tương lai.

Nhân viên có thể chia sẻ mã của một ca tương lai đã công bố. Để đổi ca, người gửi nhập mã ca do đồng nghiệp cung cấp. Hai ca phải cùng chi nhánh, chưa chấm công và chưa có yêu cầu khác. Đồng nghiệp đồng ý trước khi quản lý duyệt. Hệ thống kiểm tra phân công và ca trùng lần nữa trước khi đổi cả hai ca trong cùng giao dịch.
