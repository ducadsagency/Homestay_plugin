# Đảo kiến trúc: database là nguồn sự thật

Ngày: 2026-08-27 · Trạng thái: chờ duyệt

## 1. Vấn đề

Shortcode `[homestay_booking_grid]` hiện luôn hiện bảng trống. Nguyên nhân không
phải lỗi cú pháp: `Hotel_Booking_Grid_Provider` mở bốn filter (`branches`,
`rooms`, `cells`, `promotions`) với giá trị mặc định là mảng rỗng, và **không có
gì trong plugin hook vào chúng** ngoài `Hotel_Booking_Grid_Preview_Source` —
lớp này chỉ chạy khi shortcode ghi rõ `preview="1"`. Bảng lịch hiện không đọc
KiotViet, cũng không đọc database.

Hai khiếm khuyết kèm theo:

- `preview="1"` hỏng khi đổi chi nhánh. Nguồn xem thử gắn vào lúc render rồi gỡ
  ngay (`class-hotel-booking-grid-shortcode.php:89` và `:111`), trong khi
  `GET /grid` không biết gì về preview nên trả schema rỗng. `BranchTabs` tự ẩn
  khi danh sách chi nhánh rỗng, làm bảng không thể hồi phục nếu không tải lại trang.
- `[homestay_booking_demo]` cần PublicApiKey của KiotViet, hiện chưa có trong
  `wp-config.php`.

Kiến trúc hiện tại lấy KiotViet làm nguồn sự thật; database và transient chỉ là
cache có TTL. Yêu cầu mới đảo ngược điều đó.

## 2. Mục tiêu

- Database là nguồn sự thật cho danh mục (cơ sở, phòng, ca, giá) và cho tình
  trạng còn/hết của từng ô.
- Khách submit thì ghi database trước, đẩy sang KiotViet sau.
- Toàn bộ dữ liệu hiển thị trên lưới đọc từ database.
- Không bao giờ bán trùng một ô.

### Ngoài phạm vi

- Shortcode `[homestay_booking_demo]` giữ nguyên, vẫn dùng KiotViet.
- Toàn bộ mã đặt đơn, webhook, đồng bộ KiotViet hiện có giữ nguyên.
- Không làm chức năng sửa hoặc huỷ booking (tài liệu KiotViet không công bố
  endpoint tương ứng).
- Không đụng tới `Hotel_Booking_Grid_Provider`, `Grid_Schema`, hay CSS của lưới.

## 3. Kiến trúc

```
WP Admin  --ghi-->  hotel_site_* (danh muc)
                          |
                          v
        4 filter da co --> Grid_Provider --> Grid_Schema --> luoi
                          ^
                          | o da chiem
                    hotel_site_booking_slots
                          ^
                          | INSERT (khoa cho)
Khach submit --> Site_Booking_Service --> POST /order (KiotViet)
```

Điểm mấu chốt: **không sửa một dòng nào** trong `Grid_Provider` hay
`Grid_Schema`. Kiến trúc filter đã dựng đúng chỗ cần, chỉ thiếu người đổ dữ liệu
vào. Lớp mới `Hotel_Booking_Site_Catalog` làm việc đó.

## 4. Lược đồ cơ sở dữ liệu

Sáu bảng mới, tiền tố `hotel_site_`, thêm vào `Hotel_Booking_Schema::TABLES`;
nâng `HOTEL_BOOKING_DB_VERSION` lên `1.2.0` để `dbDelta` chạy.

Tiền tố `hotel_site_` phân biệt rõ với nhóm `hotel_*` hiện có: nhóm cũ là bản
mirror của KiotViet, nhóm mới là dữ liệu **của website**.

### hotel_site_branches

| Cột | Kiểu | Ghi chú |
| --- | --- | --- |
| `id` | bigint AUTO | |
| `name` | varchar(190) | |
| `slug` | varchar(190) | UNIQUE |
| `kiotvietBranchId` | bigint | ánh xạ sang KiotViet |
| `sortOrder` | int | |
| `active` | tinyint(1) | |

### hotel_site_rooms

| Cột | Kiểu | Ghi chú |
| --- | --- | --- |
| `id` | bigint AUTO | |
| `branchId` | bigint | KEY |
| `name` | varchar(190) | |
| `slug` | varchar(190) | |
| `kiotvietRoomClassId` | bigint | rỗng thì phòng bị ẩn khỏi lưới |
| `accentColor` | varchar(32) | màu của cột phòng |
| `sortOrder` | int | |
| `active` | tinyint(1) | |

### hotel_site_slots

| Cột | Kiểu | Ghi chú |
| --- | --- | --- |
| `id` | bigint AUTO | |
| `roomId` | bigint | KEY |
| `label` | varchar(190) | ví dụ `Khung 1`, `Qua đêm` |
| `startMinute` | smallint | phút tính từ 00:00 |
| `endMinute` | smallint | phút tính từ 00:00 |
| `crossesMidnight` | tinyint(1) | `1` khi `endMinute <= startMinute` |
| `isOvernight` | tinyint(1) | hiện icon mặt trăng |
| `price` | decimal(19,4) | dùng hằng `MONEY` sẵn có |
| `sortOrder` | int | **quyết định thế nào là liền kề** |
| `active` | tinyint(1) | |

Dùng phút tính từ nửa đêm để ca qua đêm được biểu diễn tường minh: ca 21h–8h là
`startMinute=1260, endMinute=480, crossesMidnight=1`. Không có chuỗi giờ nào cần
phân tích cú pháp lúc tính toán.

### hotel_site_combo_rules

| Cột | Kiểu | Ghi chú |
| --- | --- | --- |
| `id` | bigint AUTO | |
| `scope` | varchar(16) | `global`, `branch`, hoặc `room` |
| `refId` | bigint | `0` khi `scope='global'` |
| `slotCount` | tinyint | số ca liên tiếp |
| `discountPercent` | decimal(9,4) | dùng hằng `RATIO` sẵn có |

`UNIQUE KEY (scope, refId, slotCount)`

### hotel_site_bookings

| Cột | Kiểu | Ghi chú |
| --- | --- | --- |
| `uuid` | char(36) | PRIMARY |
| `code` | varchar(32) | mã đơn cho khách đọc, UNIQUE |
| `branchId` | bigint | |
| `customerName`, `phone`, `email`, `note` | varchar / text | |
| `adultQuantity`, `childQuantity` | smallint | |
| `checkInTime`, `checkOutTime` | datetime | suy ra từ ca đầu và ca cuối |
| `subtotal`, `discount`, `total` | decimal(19,4) | |
| `status` | varchar(16) | `pending`, `confirmed`, `failed`, `unknown` |
| `linesSnapshot` | longtext JSON | ảnh chụp ca và giá lúc đặt |
| `kiotvietOrderUuid` | char(36) | |
| `syncError` | text | |
| `idempotencyKey` | varchar(64) | UNIQUE |
| `createdAt`, `updatedAt` | datetime | |

`linesSnapshot` giữ nguyên giá và nhãn ca tại thời điểm đặt, để quản trị viên đổi
giá về sau không làm sai lệch đơn cũ.

### hotel_site_booking_slots

| Cột | Kiểu | Ghi chú |
| --- | --- | --- |
| `id` | bigint AUTO | |
| `bookingUuid` | char(36) | KEY |
| `roomId` | bigint | |
| `slotId` | bigint | |
| `slotDate` | date | |
| `price` | decimal(19,4) | |

`UNIQUE KEY (roomId, slotId, slotDate)`

Ràng buộc UNIQUE này là **cơ chế chống đặt trùng duy nhất**. Không dùng khoá ứng
dụng, không dùng transient. Hai request đồng thời cùng nhắm một ô thì MySQL
quyết định, không phải PHP.

## 5. Dữ liệu khởi tạo

Chạy đúng một lần khi kích hoạt, có cờ đánh dấu trong `wp_options`; không ghi đè
nếu quản trị viên đã sửa.

### Sáu cơ sở, chín phòng

| Cơ sở | Phòng |
| --- | --- |
| HOM 1 | MÂY |
| HOM 2 | XANH, HỒNG, CAM |
| HOME 3 | BLACKPINK |
| HOME 4 | BLUE |
| HOME 5 | RUBY |
| BẾN TRE | OLIVE, RED |

### Ca và giá

`startMinute = giờ × 60`. Ca cuối của mỗi phòng là ca qua đêm.

| Phòng | Ca 1 | Ca 2 | Ca 3 | Qua đêm |
| --- | --- | --- | --- | --- |
| XANH | 9–12h · 240.000 | 13–16h · 240.000 | 17–20h · 240.000 | 21–8h · 400.000 |
| HỒNG | 10–14h · 290.000 | 15–17h · 200.000 | 18–20h · 200.000 | 21–9h · 400.000 |
| CAM | 8–12h · 290.000 | 13–17h · 290.000 | 18–21h · 240.000 | 22–7h · 350.000 |
| MÂY | 9–15h · 370.000 | 16–19h · 270.000 | — | 20–8h · 420.000 |
| BLACKPINK | 9–12h · 270.000 | 13–19h · 370.000 | — | 20–8h · 420.000 |
| BLUE | 8–16h · 520.000 | 17–20h · 320.000 | — | 21–7h · 520.000 |
| RUBY | 12–20h · 520.000 | — | — | 22–10h · 520.000 |
| OLIVE | 8–12h · 299.000 | 13–17h · 299.000 | 18–21h · 249.000 | 22–7h · 449.000 |
| RED | 9–17h · 399.000 | 18–21h · 249.000 | — | 22–8h · 499.000 |

Không có ca nào sát giờ với ca kế tiếp — mọi phòng chừa ít nhất một tiếng dọn
phòng, riêng RUBY chừa hai tiếng. Vì vậy **"liền kề" phải hiểu là `sortOrder`
liên tiếp**, không phải `endMinute == startMinute`. Đây là điểm tựa của toàn bộ
phần tính giá.

### Quy tắc combo

Mặc định toàn hệ thống: 2 ca giảm 25%, 3 ca giảm 30%, 4 ca giảm 40%.

Override theo phòng (in đậm là chỗ khác mặc định):

| Phòng | Tổng ca | 2 ca | 3 ca | 4 ca |
| --- | --- | --- | --- | --- |
| XANH | 4 | 25% | 30% | 40% |
| HỒNG | 4 | 25% | 30% | 40% |
| CAM | 4 | 25% | 30% | **42%** |
| MÂY | 3 | 25% | **35%** | — |
| BLACKPINK | 3 | 25% | **35%** | — |
| BLUE | 3 | 25% | **47%** | — |
| RUBY | 2 | **30%** | — | — |
| OLIVE | 4 | 25% | **40%** | **53%** |
| RED | 3 | **20%** | **47%** | — |

XANH và HỒNG trùng hoàn toàn với mặc định nên không cần dòng override nào. Bảy
phòng còn lại chỉ sinh ra chín dòng `scope='room'` (CAM, MÂY, BLACKPINK, BLUE,
RUBY mỗi phòng một dòng; OLIVE và RED mỗi phòng hai dòng), cộng ba dòng
`scope='global'` là mười hai dòng khởi tạo. Không dùng `scope='branch'` ở bước
seed — cấp này để dành cho quản trị viên dùng về sau.

Cách tra phải theo tầng: tìm dòng có `slotCount` lớn nhất mà `≤ n` **trong tầng
phòng trước**; tầng đó không có dòng nào thoả thì mới xuống cơ sở, rồi mới tới
mặc định. Ví dụ CAM chỉ có dòng `slotCount=4`, nên chọn 3 ca sẽ rơi xuống mặc
định và được 30% — đúng như bảng giá gốc.

Toàn bộ 21 con số trong bảng giá gốc đã được kiểm lại bằng số học và khớp chính
xác với công thức `combo = tổng giá các ca × (1 − phần trăm)`.

Hai chỗ sai trong bản ghi chú gốc đã sửa lại ở đây: ghi chú "47%" vốn thuộc về
RED chứ không phải OLIVE (OLIVE trọn gói là 53%); và cột ghi "4 khung" thực chất
nghĩa là "trọn gói" đối với những phòng chỉ có 3 hoặc 2 ca.

## 6. Tính giá combo

`Hotel_Booking_Combo_Pricer` là lớp thuần: không `$wpdb`, không hàm WordPress,
nhận vào mảng và trả ra mảng. Nhờ vậy PHPUnit phủ được nó mà không cần WordPress.

```
Dau vao: [{roomId, slotId, slotDate, sortOrder, price}] + bang quy tac

1. Gom theo (roomId, slotDate)
2. Sap theo sortOrder, cat thanh cac DAI co sortOrder lien tuc
3. Voi moi dai:
     base = tong gia ca
     n    = so ca trong dai
     pct  = tra quy tac theo thu tu phong -> co so -> mac dinh,
            lay dong co slotCount lon nhat ma <= n
     n = 1 thi pct = 0
     total = base - base * pct
4. Cong tat ca cac dai
```

Bước 2 tự động phát hiện chỗ đứt: chọn ca 1, 2 và 4 sẽ thành hai dải (1–2 và 4),
dải đầu được giảm, dải sau không. Không cần luật riêng cho trường hợp này.

## 7. Luồng đặt phòng

Phạm vi một lần đặt: **một phòng, một ngày, các ca phải liền kề.** Đặt hai phòng
thì làm hai lượt.

Ràng buộc này không phải để đơn giản hoá giao diện — nó bảo đảm mỗi booking ánh
xạ đúng một đơn KiotViet với `roomClasses[]` chứa đúng một phần tử `quantity=1`.
Nếu cho phép chọn các ca rời rạc rồi gộp thành một đơn trải dài qua khoảng
trống, KiotViet sẽ khoá cả ca ở giữa trong khi database vẫn hiện ca đó còn
trống; khách đặt vào ca giữa sẽ bị từ chối mà không ai truy được nguyên nhân.

```
1. Phan tich va kiem tra dau vao
2. Doc ca tu database, tinh gia bang Combo_Pricer   <- khong tin so lieu client
3. INSERT hotel_site_bookings, status='pending'
4. INSERT hotel_site_booking_slots
      trung khoa  -> 409, xoa don vua tao, chi ro o nao da mat
5. Doc availability KiotViet de lay `version` tuoi
6. POST /order
7. Thanh cong -> status='confirmed', luu kiotvietOrderUuid,
                 mirror sang hotel_orders nhu luong cu
   That bai    -> theo muc 8
```

Bước 4 chiếm ô **trước** mọi lời gọi mạng, nên không ai chen vào được trong lúc
chờ KiotViet trả lời.

`counterType` gửi lên KiotViet: `3` nếu dải chỉ gồm ca qua đêm, ngược lại `1`.

`version` không thể tự bịa — nó đến từ phản hồi availability của KiotViet
(`class-hotel-booking-quote-service.php:72`), nên bước 5 là bắt buộc và phải
chạy ngay trước bước 6.

## 8. Xử lý lỗi

Ba loại lỗi, ba cách xử lý khác nhau. Xử lý sai sẽ dẫn tới phòng bị khoá ở
KiotViet trong khi web vẫn hiện trống.

### Loại 1 — ô bị người khác giành mất

MySQL báo trùng khoá ở bước 4. Chưa gọi mạng lần nào nên rất sạch: xoá đơn vừa
tạo, trả `409` kèm danh sách ô đã mất. Giao diện tô đỏ đúng những ô đó, cập nhật
lưới, giữ nguyên các ô còn lại.

### Loại 2 — KiotViet từ chối rõ ràng

4xx, sai khoá, `version` cũ, kết nối bị từ chối. Chắc chắn đơn **không** được tạo
bên KiotViet nên an toàn để dọn: `status='failed'`, ghi `syncError`, **xoá** các
dòng slot để trả ô về cho khách khác. Khách nhận thông báo lỗi kèm mã đơn.

### Loại 3 — timeout hoặc 5xx

Không biết đơn có được tạo hay không. Nếu xử lý như loại 2 mà thực ra KiotViet
đã nhận đơn, phòng sẽ bị khoá bên đó còn web vẫn hiện trống.

Nên: `status='unknown'`, **giữ nguyên** slot rows, báo khách rằng đơn đang chờ
xác nhận và lễ tân sẽ gọi lại. Scheduler sẵn có sẽ đối soát bằng `GET /order/list`
lọc theo số điện thoại và `checkInTime`, rồi chuyển thành `confirmed` hoặc
`failed`. Thà giữ chỗ thừa vài phút còn hơn bán trùng.

`POST /order` **không bao giờ retry** — nguyên tắc sẵn có của plugin giữ nguyên,
và chính nó là lý do loại 3 phải tồn tại.

### Các lỗi còn lại

| Tình huống | Xử lý |
| --- | --- |
| Gửi lại cùng `Idempotency-Key` | Trả về chính đơn cũ, không tạo mới |
| Ca không thuộc phòng, hoặc vừa bị tắt | `422`, buộc tải lại lưới |
| Ca không liền kề, khác phòng, hoặc khác ngày | `422` |
| Ngày trong quá khứ | `422` |
| Giá do client gửi lên | Bỏ qua hoàn toàn, tính lại từ database |

## 9. Cắm dữ liệu vào lưới

`Hotel_Booking_Site_Catalog` hook vào bốn filter đã mở sẵn:

| Filter | Trả về |
| --- | --- |
| `hotel_booking_grid_branches` | cơ sở đang bật, theo `sortOrder` |
| `hotel_booking_grid_rooms` | phòng của cơ sở đang mở, kèm `slots[]` và giá |
| `hotel_booking_grid_cells` | ô đã chiếm, một truy vấn `hotel_site_booking_slots` theo khoảng ngày |
| `hotel_booking_grid_promotions` | bảng combo áp cho phòng, hiển thị qua `PromotionBanner` sẵn có |

Ô đã chiếm mang `status='booked'`. Ô không gửi xuống sẽ tự mang trạng thái mặc
định và giá của ca, đúng hợp đồng dữ liệu hiện có của lưới.

Phòng thiếu `kiotvietRoomClassId` **không xuất hiện trên lưới** — thà không bán
còn hơn bán rồi đẩy đơn hỏng.

Sửa kèm: `GET /grid` nhận thêm tham số `preview` để chế độ xem thử không hỏng khi
đổi chi nhánh.

## 10. Ràng buộc chọn ô ở giao diện

Cưỡng chế ở cả hai đầu: JavaScript để khách hiểu ngay, PHP vì không bao giờ tin
client.

- Bấm ô ở **phòng khác hoặc ngày khác** thì xoá lựa chọn cũ và bắt đầu lại từ ô
  đó. Không chặn im lặng, vì khách đổi ý là chuyện thường.
- Bấm ô **cùng phòng cùng ngày nhưng không kề dải đang chọn** thì từ chối, đọc ra
  "Chỉ chọn được các khung liền kề".
- **Bỏ chọn** chỉ cho phép ở hai đầu dải; bỏ ô giữa sẽ làm đứt dải nên bị từ chối.

Thêm hai chuỗi dịch vào `Grid_Shortcode::strings()`: `adjacentOnly` và
`selectionReset`. Vùng `aria-live` sẵn có sẽ đọc chúng.

Thêm panel thông tin liên hệ ngay trong lưới (họ tên, số điện thoại, email, số
người lớn và trẻ em, ghi chú), theo khuôn `data-hb-panel` mà shortcode demo đang
dùng. Hiện `booking-grid.js` chỉ phát `CustomEvent` rồi chuyển hướng `ctaUrl`,
tức là chưa đặt được gì. `CustomEvent` giữ nguyên để theme nào muốn tự làm luồng
riêng vẫn chặn được.

## 11. REST

```
POST /hotel-booking/v1/site-bookings     header: Idempotency-Key
body: { roomId, date, slotIds[], customerName, phone, email,
        adultQuantity, childQuantity, note }
```

Idempotency dựa trên cột `hotel_site_bookings.idempotencyKey UNIQUE`. Không đụng
tới `hotel_booking_intents` vốn thuộc luồng KiotViet cũ.

`GET /grid` giữ nguyên hợp đồng, nay có dữ liệu thật để trả.

Giao diện vẫn chỉ biết REST API của WordPress, không bao giờ thấy URL hay khoá
của KiotViet.

## 12. Màn quản trị

Menu hiện tại là **Homestay → Đặt phòng / Vận hành / Cấu hình**. Thêm một mục
**Cơ sở & Phòng** với hai tab:

- **Danh mục** — cây cơ sở rồi tới phòng. Sửa phòng thì mở luôn bảng ca bên dưới:
  nhãn, giờ bắt đầu, giờ kết thúc, qua đêm, giá, thứ tự. Thứ tự quyết định thế
  nào là liền kề, nên cho kéo thả và ghi rõ điều đó ngay trên màn hình.
- **Quy tắc combo** — bảng mặc định cho 2, 3, 4 ca; bên dưới là danh sách override
  theo cơ sở và theo phòng.

Phòng thiếu `kiotvietRoomClassId` hiện cảnh báo đỏ.

Màn **Đặt phòng** sẵn có mở rộng thêm: nguồn đơn (web hoặc KiotViet), cột trạng
thái, bộ lọc `failed` và `unknown` kèm `syncError` để lễ tân biết đơn nào cần xử lý.

## 13. Tệp

### Thêm mới

```
includes/domain/class-hotel-booking-combo-pricer.php          lop thuan, tinh gia
includes/domain/class-hotel-booking-site-catalog.php          4 filter cua luoi
includes/domain/class-hotel-booking-site-booking-service.php  luong submit
includes/dto/class-hotel-booking-site-booking-request.php     chuan hoa dau vao
includes/repository/class-hotel-booking-site-catalog-repository.php
includes/repository/class-hotel-booking-site-booking-repository.php
includes/rest/class-hotel-booking-site-booking-controller.php
includes/database/class-hotel-booking-site-seeder.php
admin/class-hotel-booking-catalog-page.php
admin/views/catalog-branches.php                              tab Danh muc
admin/views/catalog-room.php                                  bang ca cua mot phong
admin/views/catalog-combo.php                                 tab Quy tac combo
public/js/booking-grid-guest.js                               panel thong tin khach
tests/unit/ComboPricerTest.php
tests/unit/SiteBookingRequestTest.php
tests/unit/SiteCatalogFilterTest.php
```

### Sửa

```
homestay-plugin.php                                    HOTEL_BOOKING_DB_VERSION -> 1.2.0
includes/database/class-hotel-booking-schema.php       + 6 bang
includes/class-hotel-booking-plugin.php                dau day + dang ky route
includes/rest/class-hotel-booking-grid-controller.php  + tham so preview
public/js/booking-grid-store.js                        rang buoc chon o
public/js/booking-grid.js                              panel + goi REST
public/class-hotel-booking-grid-shortcode.php          2 chuoi dich, handle JS moi
admin/class-hotel-booking-admin.php                    submenu moi
admin/views/bookings-list.php                          cot nguon + trang thai + bo loc
docs/booking-grid.md, db.md
```

## 14. Kiểm thử

Cả `tests/contract/` và `tests/integration/` đang rỗng; toàn bộ chín test hiện
nằm trong `tests/unit`. Test mới đặt cùng chỗ.

**Chạy được, không cần WordPress:**

- `ComboPricerTest` — trọng tâm. Hai mươi mốt con số combo trong bảng giá thật
  trở thành hai mươi mốt assertion. Cộng thêm: cắt dải theo `sortOrder`, một ca
  thì không giảm, hai dải rời nhau tính riêng, tra quy tắc theo thứ tự
  phòng rồi cơ sở rồi mặc định.
- `SiteBookingRequestTest` — từ chối dữ liệu bẩn: số điện thoại sai, ngày sai
  định dạng, `slotIds` rỗng hoặc trùng lặp.
- `SiteCatalogFilterTest` — bốn filter trả đúng hình dạng mà
  `Grid_Schema::normalize()` chấp nhận, dùng repository giả.

**Không unit test được:** `includes/repository` và `includes/database` bị loại
khỏi coverage trong `phpunit.xml` vì cần WordPress thật — mà cơ chế chống đặt
trùng lại nằm đúng ở đó. Kèm theo một checklist kiểm bằng tay: mở hai tab, chọn
cùng một ô, submit gần như đồng thời; tab thứ hai phải nhận `409`.

**Kiểm tra tĩnh sẵn có** vẫn phải xanh:

```
python bin/check-structure.py
python bin/check-templates.py
python bin/check-strings.py
node --check public/js/booking-grid-store.js
node --check public/js/booking-grid-components.js
node --check public/js/booking-grid.js
node --check public/js/booking-grid-guest.js
```

## 15. Tài liệu phải cập nhật

- `db.md §21` hiện cấm dựng bảng ngoài tài liệu KiotViet. Thiết kế này cố ý vượt
  qua điều đó, và lý do phải ghi vào tài liệu: sáu bảng `hotel_site_*` là dữ liệu
  của website, không phải mirror của KiotViet, nên không thuộc phạm vi điều cấm.
- `docs/booking-grid.md` — sửa đoạn "chưa nối nguồn dữ liệu thì bảng trống", mô
  tả `Site_Catalog` là nguồn mặc định.

## 16. Giả định và giới hạn

- **Giá cố định theo bảng hiện tại** được hiểu là: nạp sẵn chín phòng và bảng giá
  này vào database, quản trị viên vẫn sửa được về sau — không viết cứng vào mã nguồn.
- Tình trạng còn/hết chỉ tính từ đơn đặt qua web. Đơn đặt trực tiếp tại quầy
  (nhập thẳng vào KiotViet) không làm ô trên lưới chuyển thành đã đặt.
- Máy phát triển hiện **không có PHP CLI** (đã kiểm tra: không có Laragon,
  XAMPP, WAMP). Test viết được nhưng không chạy được `composer test` tại chỗ;
  cần chạy trên môi trường có PHP trước khi tin kết quả.
- KiotViet không công bố endpoint huỷ đơn, nên đơn đã đẩy thành công mà khách
  đổi ý phải xử lý thủ công qua lễ tân.
