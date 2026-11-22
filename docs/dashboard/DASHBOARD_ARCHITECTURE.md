# Kiến trúc dashboard

Dashboard dùng route Filament Admin hiện tại. Livewire giữ bộ lọc chi nhánh, kỳ ngày, khu vực và nút tải lại. View Blade dùng các section/badge/input/button của Filament và CSS cục bộ cho card, bảng cuộn và biểu đồ theo ngày. Không thêm package, migration hay bảng dữ liệu.

OperationsDashboard là read model cho trang. Nó truy vấn một lần theo danh sách branch được cấp rồi nhóm SQL theo branch/trạng thái/ngày. Orders, reservations, stock, movements và inspection có grain riêng. Tiền giữ chính xác bằng Money và BigDecimal sau khi tổng hợp SQL. Trang Reports hiện hữu vẫn dùng DashboardService, nên định nghĩa trong Reports không bị thay đổi.

BranchScope kiểm tra ID gửi lên trước truy vấn. Service kiểm tra vai trò và branch lần nữa. Các query join phải cùng branch sở hữu. Audit chỉ cho quyền AuditView và không đọc metadata audit nhạy cảm. Drill-down đi qua các page Admin hoặc Staff có phân quyền riêng. Các ngữ cảnh kho có branch query được kiểm tra trước khi mở.

Kỳ mặc định 7 ngày. Tùy chỉnh hợp lệ tối đa 366 ngày. Khu vực lọc vùng phân tích và nhóm cảnh báo. KPI đầu trang và bảng tổng hợp luôn cung cấp ngữ cảnh chi nhánh đầy đủ. Empty state dùng dữ liệu thật. Không polling mặc định, dùng tải lại theo nhu cầu để tránh tải nhiều trang.

Truy vấn read model không đổi theo số hàng trả về ở từng bảng. Bảng xếp hạng và danh sách chi tiết có giới hạn, truy vấn trạng thái nhóm ở DB. Dữ liệu vận hành đọc mới khi refresh. Chưa bật cache vì chưa có benchmark tải production và một số cảnh báo dựa trên thời gian thực. KPI nhiều kỳ có thể dùng cache ngắn hạn sau khi đo, với cache key chứa branch, quyền và mốc kỳ.
