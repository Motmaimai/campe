# Campe Hải Hòa · PA-05

Seed riêng chi nhánh đầu tiên trên môi trường local hoặc staging, từ cơ sở dữ liệu
trống đã chạy migration. Seeder tự nạp danh mục tỉnh và đồ uống nếu cần.

```sh
php artisan migrate
php artisan storage:link
php artisan db:seed --class=HaiHoaBranchSeeder
```

Mở `/branches/campe-hai-hoa` và `/branches/campe-hai-hoa/experience`. Với dữ liệu
mới chỉ có Hải Hòa, chế độ tự động sẽ chọn bố cục Một cơ sở cho Home và Điểm đến.
Seeder này không được gọi từ DatabaseSeeder. Tránh `migrate --seed` nếu chỉ muốn
có Hải Hòa vì lệnh đó nạp các chi nhánh demo chung.

## Dữ liệu được nạp

- **Địa chỉ** Bãi biển Hải Hòa, Nghi Sơn, Thanh Hóa. Nút Chỉ đường mở
  [ghim Google Maps do chủ chi nhánh cung cấp](https://maps.app.goo.gl/65YRtRdxKR9YN9Rb9).
  Tọa độ để trống cho đến khi có vĩ độ và kinh độ chính xác của khu đất.
- **Mặt bằng PA-05** 18 × 45 m, nhà chữ A 6 × 12 m, bốn bungalow B1–B4
  mỗi căn 6 × 3 m, bar 6 × 3 m, WC đôi và khu ngồi 9 × 6 m. Mô hình GLB
  có chín điểm thông tin. Mái safari xuất hiện trong ảnh tham khảo riêng.
- **Thư viện ảnh** dùng các phối cảnh do chủ chi nhánh cung cấp. Bản Draw.io gốc
  và GLB nằm trong `database/seeders/assets/hai-hoa`. Dựng lại GLB bằng
  `node database/seeders/assets/hai-hoa/build-scene.mjs` sau khi cài dependency.
- **Vận hành thử** có dữ liệu mẫu cho một hạng phòng với bốn căn và ba món đồ uống.
  Chi nhánh hiển thị công khai ở trạng thái tạm đóng. Đặt phòng và gọi món đang tắt.

Chạy lại seeder sẽ bổ sung file bị thiếu và giữ dữ liệu chi nhánh đã chỉnh sửa.
Để mở bán, cập nhật giờ mở cửa, liên hệ, sức chứa, giá, thực đơn và chính sách
thực tế trong Admin trước khi đặt trạng thái Hoạt động và bật từng dịch vụ.
Seeder chứa dữ liệu mẫu nên bị chặn trên production.
