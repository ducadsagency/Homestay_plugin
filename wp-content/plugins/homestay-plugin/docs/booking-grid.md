# Bảng lịch đặt phòng

Giao diện đặt phòng dạng lịch: cột trái là ngày, phần còn lại là các phòng, mỗi phòng có
nhiều khung giờ. Mỗi giao điểm ngày × phòng × khung giờ là một ô đặt phòng.

Nguyên tắc xuyên suốt: **giao diện chỉ là template**. Không có tên chi nhánh, tên phòng,
khung giờ, ngày, trạng thái, giá hay khuyến mãi nào viết cứng trong PHP/CSS/JS. Backend
đổi số lượng chi nhánh, phòng, slot, ngày, trạng thái, giá, chương trình khuyến mãi mà
không phải sửa một dòng giao diện.

## Dùng nhanh

```
[homestay_booking_grid]
[homestay_booking_grid branch="1" from="2026-09-01" days="14" title="Đặt phòng"]
```

| Thuộc tính | Mặc định | Ý nghĩa |
| --- | --- | --- |
| `branch` | rỗng | chi nhánh mở sẵn; bỏ trống thì lấy chi nhánh đầu tiên còn hoạt động |
| `from` | hôm nay | ngày đầu tiên của bảng, dạng `YYYY-MM-DD` |
| `days` | `7` | số ngày hiển thị, tối đa 62 |
| `title` | rỗng | tiêu đề phía trên bảng; bỏ trống thì không render thẻ tiêu đề |
| `preview` | tắt | `1` để xem thử bố cục bằng dữ liệu sinh tự động |
| `preview_rooms` / `preview_slots` / `preview_seed` | `4` / `3` / `1` | tham số của dữ liệu xem thử |

Nguồn dữ liệu mặc định là `Hotel_Booking_Site_Catalog`: nó đọc nhóm bảng `hotel_site_*`
và đổ vào bốn filter bên dưới. Cơ sở, phòng, khung giờ và giá được quản lý ở
**Homestay → Cơ sở & Phòng**.

Một phòng chỉ lên bảng khi có **đủ hai điều kiện**: đã điền mã hạng phòng KiotViet, và
còn ít nhất một khung giờ đang bật. Thiếu một trong hai thì phòng biến mất khỏi bảng mà
không báo gì — đây là chỗ hay gây bối rối nhất khi mới nhập liệu, xem
`Hotel_Booking_Site_Catalog::rooms_of()`.

Chưa nhập danh mục thì bảng hiện trạng thái trống — cố ý không bịa dữ liệu, cùng nguyên
tắc với `Hotel_Booking_Promotion_Engine`.

Muốn xem bố cục bằng dữ liệu sinh tự động thì dùng `preview="1"`; đó là dữ liệu thuật
toán, không phải dữ liệu thật, và nó chèn lên nguồn mặc định. Cơ chế: nguồn xem thử chạy
ở filter priority 5, `Site_Catalog` chạy ở 10 và tự nhường khi thấy đã có dữ liệu.

## Kiến trúc

```
Hotel_Booking_Grid_Shortcode       public/    render vỏ + nhúng payload lần đầu + nạp CSS/JS
Hotel_Booking_Grid_Provider        domain/    dựng khung, mở filter cho backend đổ dữ liệu
Hotel_Booking_Grid_Schema          dto/       chuẩn hoá + sanitize view-model
Hotel_Booking_Grid_Controller      rest/      GET /grid cho các lần đổi chi nhánh/khoảng ngày
Hotel_Booking_Grid_Preview_Source  domain/    dữ liệu xem thử, chỉ chạy khi preview="1"
Hotel_Booking_Site_Catalog         domain/    nguồn mặc định, đọc nhóm bảng hotel_site_*
Hotel_Booking_Combo_Pricer         domain/    tính giá theo dải khung giờ liền kề
Hotel_Booking_Site_Booking_Service domain/    ghi database trước, đẩy KiotViet sau
```

Phía trình duyệt:

| Tệp | Trách nhiệm |
| --- | --- |
| `public/js/booking-grid-store.js` | state + tính tiền, không đụng DOM |
| `public/js/booking-grid-components.js` | BranchTabs, BookingLegend, BookingGrid (RoomGroup, TimeSlot, BookingCell), BookingSummary, PromotionBanner |
| `public/js/booking-grid.js` | lắp ráp, gọi REST, phát sự kiện |
| `public/js/booking-grid-guest.js` | panel thông tin khách và gửi đơn |
| `public/css/booking-grid.css` | style theo trạng thái, không style riêng cho từng ô |

Payload lần đầu nhúng thẳng vào HTML nên bảng hiện ngay, không chờ thêm một vòng request.
Đổi chi nhánh mới gọi `GET /grid`.

## Cắm nguồn dữ liệu

Mọi filter nhận `$context = ['branchId', 'from', 'days', 'currency', 'locale']`.

```php
add_filter('hotel_booking_grid_branches', function (array $items, array $context): array {
    return array_map(static fn($branch) => [
        'id' => (string) $branch->id,
        'name' => $branch->name,
    ], my_load_branches());
}, 10, 2);

add_filter('hotel_booking_grid_rooms', function (array $items, array $context): array {
    return array_map(static fn($room) => [
        'id' => (string) $room->id,
        'name' => $room->name,
        'colors' => ['accent' => '#1f5f8b'],
        'slots' => array_map(static fn($slot) => [
            'id' => (string) $slot->id,
            'start' => $slot->start,           // '08:00'
            'end' => $slot->end,               // '12:00'
            'duration' => $slot->durationText, // '4 giờ'
            'durationMinutes' => $slot->minutes,
            'overnight' => $slot->isOvernight, // true -> hiện icon ca đêm
            'price' => $slot->price,
        ], $room->slots),
    ], my_load_rooms($context['branchId']));
}, 10, 2);

add_filter('hotel_booking_grid_cells', function (array $cells, array $context): array {
    foreach (my_load_availability($context) as $row) {
        $key = Hotel_Booking_Grid_Schema::cell_key($row->roomId, $row->slotId, $row->date);
        $cells[$key] = [
            'status' => $row->isBooked ? 'booked' : 'available',
            'price' => $row->price,
            'promotionId' => $row->promotionId ?? '',
        ];
    }
    return $cells;
}, 10, 2);
```

| Filter | Kiểu | Mặc định |
| --- | --- | --- |
| `hotel_booking_grid_branches` | list | `[]` |
| `hotel_booking_grid_statuses` | list | 5 trạng thái chuẩn |
| `hotel_booking_grid_legend` | list khoá trạng thái | thứ tự của `statuses` |
| `hotel_booking_grid_days` | list | sinh từ `from` + `days` |
| `hotel_booking_grid_rooms` | list | `[]` |
| `hotel_booking_grid_cells` | map theo khoá ô | `[]` |
| `hotel_booking_grid_default_status` | chuỗi | `available` |
| `hotel_booking_grid_promotions` | list | `[]` |
| `hotel_booking_grid_summary` | map | nhãn mặc định |
| `hotel_booking_grid_display` | map | xem bảng bên dưới |
| `hotel_booking_grid_schema` | toàn bộ view-model | chốt hạ, chạy sau tất cả |

## Hợp đồng dữ liệu

Mọi field đều đi qua `Hotel_Booking_Grid_Schema::normalize()`: field lạ bị bỏ, chuỗi được
sanitize, ngày phải đúng `YYYY-MM-DD`, màu chỉ nhận hex hoặc `rgb()/rgba()/hsl()/hsla()`.

### Trạng thái ô

```php
[
    'key' => 'maintenance',                  // chữ thường, dùng luôn làm class CSS
    'label' => 'Đang bảo trì',               // hiện trong chú thích
    'description' => 'Phòng tạm ngưng bán',  // tooltip, tuỳ chọn
    'selectable' => false,                   // false = khách không bấm chọn được
    'icon' => 'ban',                         // check | lock | ban | moon | spark | clock | info
    'colors' => ['bg' => '#f1f3f5', 'border' => '#d7dbe0', 'text' => '#8b949e', 'accent' => '#f0b400'],
]
```

Thêm trạng thái mới chỉ cần thêm một phần tử như trên. Giao diện đọc `colors` rồi đặt vào
biến CSS của ô, nên **không phải viết thêm CSS**. Chú thích cũng tự sinh theo danh sách này.

`selected` là state của frontend: khách bấm vào ô còn trống thì ô mượn màu của trạng thái
`selected`, bấm lần nữa thì trả về màu gốc. Backend không bao giờ gửi `selected` xuống.

### Ô đặt phòng

Khoá: `roomId|slotId|date`. Ô không gửi xuống sẽ mang `defaults.status` và giá của khung
giờ, nên chỉ cần gửi những ô khác thường (đã đặt, khuyến mãi, chặn bán).

```php
'10|s1|2026-09-01' => [
    'status' => 'booked',
    'price' => 350000,          // để trống thì lấy giá của khung giờ
    'promotionId' => 'p1',      // gắn ô này với một chương trình -> có viền phát sáng
    'label' => 'Combo',         // chữ nhỏ trong ô, tuỳ chọn
    'note' => 'Đã cọc 50%',     // tooltip, tuỳ chọn
]
```

### Khuyến mãi

```php
[
    'id' => 'p1',
    'title' => 'Giờ vàng cuối tuần',
    'description' => '...',
    'conditions' => ['Áp dụng T7, CN', 'Không cộng dồn'],
    'percent' => 15,             // phần trăm giảm
    'amount' => 0,               // hoặc số tiền giảm cố định
    'bonusMinutes' => 30,        // số phút tặng thêm cho mỗi khung giờ khớp
    'startsAt' => '2026-09-01',
    'endsAt' => '2026-09-30',
    'status' => 'active',        // active | upcoming | expired
    'badge' => 'HOT',
    'highlight' => true,
    'appliesTo' => ['rooms' => [], 'slots' => [], 'dates' => [], 'minSlots' => 2],
]
```

Cách xác định ô nào được hưởng:

1. Có ô gắn đích danh `promotionId` → chỉ những ô đó.
2. Không có → lọc theo `appliesTo.rooms` / `slots` / `dates`.
3. `appliesTo` để trống → áp dụng cho toàn bộ ô đang chọn.

`minSlots` là điều kiện chặn: chưa đủ số khung giờ thì chương trình không được tính.

Chỉ chương trình `status = active` mới tham gia tính tiền; `upcoming` và `expired` vẫn
hiển thị ở khối khuyến mãi để khách biết, nhưng không giảm giá.

### Tổng tiền và trình bày

```php
'summary' => [
    'fees' => [['id' => 'vat', 'label' => 'VAT', 'percent' => 8]],  // hoặc 'amount'
    'ctaLabel' => 'Đặt phòng',
    'ctaUrl' => 'https://.../thanh-toan',   // KHÔNG còn tác dụng, xem ghi chú dưới
    'note' => 'Giá tạm tính...',
    'minSlots' => 1,                        // chưa đủ thì nút đặt phòng bị khoá
],
'display' => [
    'showCellPrice' => true,   // hiện giá trong từng ô
    'showSlotPrice' => true,   // hiện giá ở tiêu đề khung giờ
    'multiSelect' => true,     // false = mỗi lần chỉ chọn được một ô
    'cellWidth' => 104,        // px, 64–320
    'dayColumnWidth' => 104,   // px, 64–320
    'maxHeight' => 560,        // px, chiều cao tối đa trước khi cuộn dọc
],
```

Thứ tự tính: `tạm tính → trừ giảm giá → cộng phụ phí → tổng cộng`. Giảm giá không bao giờ
vượt quá tạm tính.

Con số ở đây là **tạm tính để khách xem trước**, không bao giờ là giá chốt. Máy chủ luôn
tính lại toàn bộ từ dữ liệu trong database khi nhận đơn (`POST /site-bookings`) và chỉ con
số đó mới được ghi vào đơn và gửi sang KiotViet — client gửi lên giá nào cũng bị bỏ qua.

`ctaUrl` **đã hết tác dụng**. Trước đây bấm nút đặt phòng sẽ chuyển sang trang đó; giờ bảng
lịch tự mở panel nhập thông tin khách và tự gửi đơn. Trường này vẫn được nhận và khử trùng
để không vỡ cấu hình cũ, nhưng không còn nơi nào đọc tới.

## Nối vào luồng đặt phòng

Bảng lịch **tự tạo được booking**: bấm nút đặt phòng sẽ mở panel nhập thông tin khách ngay
tại chỗ rồi gửi `POST /site-bookings`. (Trước đây nó không tự đặt được mà chỉ phát sự kiện
rồi chuyển trang theo `ctaUrl`.)

Sự kiện DOM vẫn được phát trước tiên và vẫn `cancelable`, nên theme nào muốn tự làm luồng
riêng thì chặn lại như cũ:

```js
document.addEventListener('hotel-booking-grid:book', function (event) {
    event.detail.branchId;   // chi nhánh đang mở
    event.detail.selection;  // [{ key, roomId, slotId, date, price }]
    event.detail.totals;     // { currency, subtotal, discount, fees, total }
    event.preventDefault();  // chặn panel khách mặc định, tự làm luồng riêng
});
```

Nhờ vậy đổi luồng thanh toán (trang riêng, popup, giỏ hàng của theme) không phải sửa bảng.
Không chặn thì panel mặc định mở ra và bảng tự khép kín luồng đặt phòng.

## Ràng buộc chọn ô

Một lượt đặt là **một phòng, một ngày, các khung giờ liền kề**. Đặt hai phòng thì làm
hai lượt.

"Liền kề" là **thứ tự** khung giờ liên tiếp trong danh sách của phòng (`sortOrder`),
không phải giờ đồng hồ sát nhau — xem `Site_Booking_Service::assert_adjacent()` và
`Combo_Pricer::runs()`. Phân biệt này quan trọng vì danh mục mẫu chừa ít nhất một tiếng
dọn phòng giữa hai ca, nên hai ca liền kề gần như không bao giờ sát giờ nhau. Lưu ý:
khoảng dọn phòng đó là cách dữ liệu mẫu được nhập, **không phải ràng buộc được kiểm** —
màn quản trị không chặn hai ca sát giờ hay chồng giờ.

- Bấm ô ở phòng khác hoặc ngày khác thì lựa chọn cũ bị xoá và bắt đầu lại từ ô đó.
- Bỏ chọn chỉ được ở hai đầu dải; bỏ ô giữa sẽ làm đứt dải nên bị từ chối.

Ràng buộc này bảo đảm mỗi đơn ánh xạ đúng một đơn KiotViet. Cho phép chọn các ca rời rạc
rồi gộp thành một đơn trải dài qua khoảng trống sẽ khiến KiotViet khoá cả ca ở giữa trong
khi bảng vẫn hiện ca đó còn trống.

## Cuộn, sticky, responsive

- Bảng dùng CSS Grid một tầng, hàng bọc `display: contents`.
- Cột ngày dính bên trái; hai hàng tiêu đề (phòng, khung giờ) dính bên trên; ô góc dính
  cả hai chiều.
- Ô giữ kích thước cố định, **không** co lại cho vừa màn hình: nhiều phòng thì cuộn ngang,
  nhiều ngày thì cuộn dọc. Trên điện thoại ô hẹp lại theo breakpoint nhưng vẫn cuộn ngang.
- Bàn phím: `Tab` đi giữa các ô, phím mũi tên di chuyển như bảng tính, `Enter`/`Space`
  chọn. Mỗi ô có `aria-label` gồm phòng · khung giờ · ngày · trạng thái và `aria-pressed`.

## Kiểm tra

```
python bin/check-structure.py
python bin/check-templates.py
node --check public/js/booking-grid-store.js
node --check public/js/booking-grid-components.js
node --check public/js/booking-grid.js
```
