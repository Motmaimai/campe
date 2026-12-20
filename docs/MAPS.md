# Bản đồ (MapLibre)

Mọi bản đồ trên site public (danh sách điểm đến ở chế độ "Bản đồ", mục vị trí
trên trang chi tiết cơ sở) đi qua một chỗ: component Alpine `campeMap`
(`resources/js/map/component.js`) → `mountMap()` (`resources/js/map/branch-map.js`).
Cấu hình lấy từ `config/campe.php` → `map` (in ra `window.CampeMapConfig` trong
layout `app`).

## Nguồn bản đồ

| Biến môi trường | Mặc định | Ghi chú |
| --- | --- | --- |
| `CAMPE_MAP_STYLE_URL` | `https://tiles.openfreemap.org/styles/liberty` | Style vector, schema OpenMapTiles. OpenFreeMap miễn phí, không cần key, không giới hạn lượt tải. |
| `CAMPE_MAP_TILE_URL` | tile raster OpenStreetMap | Chỉ dùng khi `CAMPE_MAP_STYLE_URL` để trống. Chỉ cho môi trường dev (chính sách sử dụng của OSM). |

Muốn đổi nhà cung cấp (MapTiler, Stadia, tự host PMTiles…) thì chọn style
**vector theo schema OpenMapTiles** để bước chuyển nhãn bên dưới còn hiệu lực.

## Nhãn tiếng Việt và chủ quyền Hoàng Sa, Trường Sa

Quyết định (12/2026): bản đồ luôn hiển thị tiếng Việt, hai quần đảo luôn mang
tên Việt Nam. `vietnameseStyle()` trong `resources/js/map/vietnamese.js` biến
đổi style khi tải (`setStyle(url, { transformStyle })`):

1. **Tên địa danh**: mọi layer symbol có dùng `name` được đổi `text-field` thành
   `coalesce(name:vi, name:latin, name)`. Dữ liệu OSM có `name:vi` cho hầu hết
   quốc gia và thành phố lớn (Campuchia, Tam Á, Biển Đông…); nơi không có thì dùng
   tên chữ Latin, tránh hiện chữ Hán/Khmer/Lào.
2. **Ẩn nhãn sai**: ẩn mọi nhãn có tên của đơn vị hành chính Trung Quốc đặt
   trên hai quần đảo (`西沙区`, `三沙市`, `Quận Tây Sa`, `Paracel Islands`,
   …, danh sách `REPLACED_NAMES`), và ẩn mọi nhãn của layer `place` cùng mọi
   đường ranh giới nằm trong hai vùng biển bao quanh quần đảo
   (`ARCHIPELAGO_AREAS`, dùng biểu thức `within`). Style liberty vốn đã ẩn
   ranh giới trên biển (`maritime=1`) và ranh giới tranh chấp.
3. **Nhãn riêng**: thêm nguồn GeoJSON `campe-archipelagos` và layer
   `campe-archipelago-labels` ghi "Quần đảo Hoàng Sa (Việt Nam)" và
   "Quần đảo Trường Sa (Việt Nam)", luôn hiển thị từ zoom 3.

Lưu ý khi sửa danh sách tên:

- Không thêm "Trường Sa" trơn: đó cũng là `name:vi` của 长沙市 (Changsha), thành
  phố có thật của Trung Quốc.
- Không thêm `南沙区` / "Nansha District": Quảng Châu có quận cùng tên. Điểm
  `南沙区` ở Trường Sa đã nằm trong `ARCHIPELAGO_AREAS` nên bị ẩn theo vùng.
- Các tên đảo, đá nhỏ trong hai vùng (vd. `永兴镇`, `浪花礁`) bị ẩn theo vùng chứ
  không dịch, vì nhiều điểm không có `name:vi`.

Style raster không thể đổi nhãn (chữ in sẵn trong ảnh tile), nên nếu để trống
`CAMPE_MAP_STYLE_URL` thì bản đồ quay lại tile OSM với nhãn gốc. Production nên
giữ style vector.
