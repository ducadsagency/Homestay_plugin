# Hướng dẫn setup và sử dụng shortcode `[homestay_booking_grid]`

> Dành cho người vận hành site. Phần kỹ thuật (filter, hợp đồng dữ liệu, cắm nguồn riêng)
> nằm ở [`booking-grid.md`](booking-grid.md) — tài liệu này không lặp lại phần đó.
>
> Viết dựa trên code thật trong `wp-content/plugins/homestay-plugin`. Mỗi mục ghi rõ file
> để kiểm chứng lại.

`[homestay_booking_grid]` là **bảng lịch đặt phòng** cho khách: tab chi nhánh, lưới
phòng × ngày × khung giờ, khách bấm chọn ô, xem tạm tính, nhập thông tin và đặt phòng
ngay tại chỗ.

**Đừng nhầm với `[homestay_booking_demo]`** — đó là wizard 5 bước cũ, chỉ để nghiệm thu
REST API, giao diện khác hoàn toàn.

---

## Mục lục

1. [Xem thử ngay, chưa cần cấu hình gì](#1-xem-thử-ngay-chưa-cần-cấu-hình-gì)
2. [Setup dữ liệu thật — 4 bước](#2-setup-dữ-liệu-thật--4-bước)
3. [Thuộc tính shortcode](#3-thuộc-tính-shortcode)
4. [Khách sử dụng bảng như thế nào](#4-khách-sử-dụng-bảng-như-thế-nào)
5. [Tuỳ biến hiển thị](#5-tuỳ-biến-hiển-thị)
6. [Xử lý sự cố](#6-xử-lý-sự-cố)
7. [Những điều cần biết trước khi lên production](#7-những-điều-cần-biết-trước-khi-lên-production)

---

## 1. Xem thử ngay, chưa cần cấu hình gì

Muốn xem bố cục bảng trước khi nhập liệu, tạo một trang nháp và dán:

```
[homestay_booking_grid preview="1"]
```

Chế độ xem thử sinh dữ liệu **bằng thuật toán** (chi nhánh "Chi nhánh 1, 2…", phòng và
ca tự đặt tên) — không phải dữ liệu thật, cũng không phải nội dung chép từ bản thiết kế.
Nó chỉ để kiểm tra bố cục, màu trạng thái và thao tác chọn ô.

Chỉnh độ "đông đúc" của dữ liệu xem thử:

```
[homestay_booking_grid preview="1" preview_rooms="6" preview_slots="4" preview_seed="2"]
```

⚠️ `preview="1"` **chèn lên nguồn dữ liệu thật** (nó chạy ở filter priority 5, nguồn thật
chạy ở 10 và tự nhường — xem `includes/domain/class-hotel-booking-site-catalog.php:35`).
Xoá thuộc tính này khỏi trang chính thức, nếu không khách sẽ đặt phòng trên dữ liệu bịa.

---

## 2. Setup dữ liệu thật — 4 bước

### Bước 1 — Kích hoạt plugin

Kích hoạt như hướng dẫn chung ([`huong-dan-su-dung.md`](huong-dan-su-dung.md) mục 2).
Lần đầu kích hoạt, plugin tự nạp danh mục khởi tạo vào nhóm bảng `hotel_site_*`:
**6 cơ sở, 9 phòng, toàn bộ ca và giá, 12 dòng quy tắc combo**
(`includes/database/class-hotel-booking-site-seeder.php`). Đây là dữ liệu vận hành do chủ
nhà cung cấp, chạy đúng một lần — có sẵn rồi thì không ghi đè.

### Bước 2 — Map mã hạng phòng KiotViet (bắt buộc)

Vào **wp-admin → Homestay → Cơ sở & Phòng** (`admin.php?page=hotel-booking-catalog`).

Một phòng chỉ hiện lên bảng đặt khi có **đủ hai điều kiện**
(`class-hotel-booking-site-catalog.php` — `rooms_of()`):

1. Đã điền **Mã hạng phòng KiotViet** (`kiotvietRoomClassId`). Seeder cố ý để trống
   trường này — chủ nhà phải tự điền. Phòng chưa map hiện cảnh báo đỏ
   *"Chưa map — phòng bị ẩn khỏi bảng đặt"* ngay trong danh sách.
2. Còn **ít nhất một khung giờ đang bật**.

Thiếu một trong hai thì phòng **biến mất khỏi bảng mà không báo lỗi gì phía khách** —
đây là chỗ gây bối rối nhất khi mới nhập liệu.

Bấm **Sửa** ở từng phòng để điền: tên phòng, màu nhận diện (mã hex, tô nền cột phòng trên
bảng), mã hạng phòng KiotViet, và danh sách khung giờ (giờ bắt đầu/kết thúc, giá, cờ ca
qua đêm — ca qua đêm hiện icon mặt trăng trên bảng).

> Thứ tự khung giờ (`sortOrder`) quyết định thế nào là hai ca "liền kề" khi khách chọn
> nhiều ô và khi tính giá combo — không phải giờ đồng hồ. Sau mỗi lần lưu nó phải là dãy
> 1..N liên tục, màn quản trị tự kiểm.

### Bước 3 (tuỳ chọn) — Quy tắc combo

Tab **Quy tắc combo** trong cùng trang: giảm giá theo **số khung giờ liền kề** khách chọn
(ví dụ 2 ca giảm 5%, 3 ca giảm 10%). Quy tắc đặt được ở ba tầng: mặc định toàn hệ thống →
theo cơ sở → theo phòng; tầng hẹp hơn thắng.

Quy tắc combo tự hiện thành khối **khuyến mãi dưới bảng** ("Ưu đãi combo phòng …", kèm
điều kiện từng mức giảm) và tự trừ tiền trong khối tạm tính. Con số khách thấy chỉ là tạm
tính — máy chủ luôn tính lại khi nhận đơn.

### Bước 4 — Tạo trang và dán shortcode

1. **wp-admin → Trang → Thêm trang mới**
2. Dán vào nội dung: `[homestay_booking_grid]`
3. **Đăng** — URL của trang chính là trang đặt phòng

CSS/JS của bảng **chỉ nạp trên trang thực sự chứa shortcode**, không làm nặng trang khác
(`public/class-hotel-booking-grid-shortcode.php:40`). Một trang đặt được nhiều bảng
(ví dụ mỗi bảng một chi nhánh, hoặc một bảng thật + một bảng xem thử) — mỗi bảng độc lập.

---

## 3. Thuộc tính shortcode

```
[homestay_booking_grid]
[homestay_booking_grid branch="2" from="2026-09-01" days="14" title="Đặt phòng homestay"]
```

| Thuộc tính | Mặc định | Ý nghĩa |
|---|---|---|
| `branch` | rỗng | id cơ sở mở sẵn khi tải trang. Bỏ trống = cơ sở đầu tiên còn hoạt động. Khách vẫn đổi được bằng tab |
| `from` | hôm nay | ngày đầu tiên của bảng, dạng `YYYY-MM-DD`. Sai định dạng thì lùi về hôm nay |
| `days` | `7` | số ngày hiển thị, kẹp trong 1–62 |
| `title` | rỗng | tiêu đề trên bảng; bỏ trống thì không render thẻ tiêu đề |
| `preview` | tắt | `1` = dữ liệu xem thử (mục 1). **Không dùng trên trang chính thức** |
| `preview_rooms` / `preview_slots` / `preview_seed` | `4` / `3` / `1` | tham số dữ liệu xem thử |

Lấy id cơ sở ở đâu: **Homestay → Cơ sở & Phòng**, bấm **Sửa** một phòng thuộc cơ sở đó —
id nằm trên URL, hoặc xem bảng `hotel_site_branches`.

---

## 4. Khách sử dụng bảng như thế nào

1. **Chọn chi nhánh** bằng tab trên cùng. Đổi tab là bảng tải lại qua REST `GET /grid`,
   không tải lại trang.
2. **Chọn ô**: bấm ô còn trống. Quy tắc — **một lượt đặt = một phòng, một ngày, các khung
   giờ liền kề**:
   - bấm nhiều ô liền kề trong cùng phòng cùng ngày để gộp một đơn (đủ số ca thì combo tự
     trừ tiền);
   - `Shift + bấm` chọn cả dải ô trong cùng hàng;
   - bấm sang phòng khác hoặc ngày khác thì lựa chọn cũ bị xoá, bắt đầu lại;
   - bỏ chọn chỉ được ở hai đầu dải (bỏ ô giữa làm đứt dải nên bị từ chối);
   - bàn phím: `Tab` vào bảng, phím mũi tên di chuyển như bảng tính, `Enter`/`Space` chọn.
3. **Xem tạm tính**: khối dưới bảng liệt kê từng ô đã chọn, tổng tiền, giảm giá combo,
   phút tặng thêm (nếu có).
4. **Đặt phòng**: bấm nút → panel nhập **họ tên + số điện thoại** (bắt buộc), email,
   số người lớn/trẻ em, ghi chú → gửi `POST /site-bookings`. Khách **không cần đăng nhập**.
5. **Nhận mã đơn**: kết quả hiện ngay trên bảng kèm **Mã đơn**. Đơn ghi vào database
   trước rồi mới đẩy sang KiotViet — nếu đẩy chưa xong, khách thấy trạng thái "chờ xác
   nhận" kèm mã đơn để đọc cho lễ tân.
6. Ô vừa đặt chuyển thành **Đã đặt** và bảng tự tải lại. Nếu người khác nhanh tay hơn,
   khách thấy thông báo *"Một số khung giờ vừa được người khác đặt mất"* và bảng cập nhật.

Chú thích màu 5 trạng thái mặc định (Còn trống / Đã đặt / Đang chọn / Khuyến mãi / Không
thể đặt) tự sinh phía trên bảng — `includes/dto/class-hotel-booking-grid-schema.php:60`.

Đơn đặt xong xem ở **Homestay → Đặt phòng** trong wp-admin.

---

## 5. Tuỳ biến hiển thị

Không có màn hình cấu hình giao diện — mọi tuỳ biến đi qua filter trong code
(functions.php của theme hoặc một plugin nhỏ). Hay dùng nhất:

```php
// Ẩn giá trong ô và trên tiêu đề khung giờ, nới rộng ô.
add_filter('hotel_booking_grid_display', function (array $display): array {
    return array_merge($display, [
        'showCellPrice' => false,
        'showSlotPrice' => false,
        'cellWidth'     => 120,   // px, 64–320
        'maxHeight'     => 700,   // px, cao quá thì cuộn dọc
    ]);
});

// Đổi màu / icon / nhãn trạng thái, thêm trạng thái mới (ví dụ "Đang bảo trì").
add_filter('hotel_booking_grid_statuses', function (array $statuses): array {
    // xem hình dạng phần tử ở booking-grid.md § Trạng thái ô
    return $statuses;
});
```

Danh sách đầy đủ 11 filter, hợp đồng dữ liệu từng khối, và cách chặn sự kiện
`hotel-booking-grid:book` để tự làm luồng thanh toán riêng: [`booking-grid.md`](booking-grid.md).

Icon có sẵn cho trạng thái: `check`, `lock`, `ban`, `moon`, `spark`, `clock`, `info`
(`public/js/booking-grid-components.js:21`). Cần icon khác (túi quà, ngôi sao khác…) thì
phải thêm path SVG vào đúng chỗ đó — dữ liệu không tự thêm icon được.

---

## 6. Xử lý sự cố

### Trang hiện nguyên chữ `[homestay_booking_grid]`

Plugin chưa kích hoạt.

### Sửa code mà giao diện không đổi gì cả

Kiểm tra trang **Plugins** xem có **hai dòng "Homestay Plugin"** không. Chuyện này xảy ra khi plugin bị giải nén
nhầm một lần nữa ra thẳng `wp-content/plugins/` (thành `plugins/homestay-plugin.php` cùng các thư mục rời
`admin/`, `includes/`, `public/`…) bên cạnh thư mục `plugins/homestay-plugin/` đúng.

Bật cả hai **không gây lỗi gì cả** — không fatal, không cảnh báo. Nhưng bản nạp trước sẽ chiếm hằng số
`HOTEL_BOOKING_DIR`, nên toàn bộ view và CSS/JS đi ra từ bản đó. Nếu đó là bản rời, mọi thay đổi bạn viết trong
`homestay-plugin/` sẽ **không có tác dụng và không có dấu hiệu nào báo cho bạn biết**.

Cách nhận ra chắc chắn: xem mã nguồn trang có shortcode, tìm đường dẫn `booking-grid.css`.

- Đúng: `wp-content/plugins/homestay-plugin/public/css/booking-grid.css`
- Sai: `wp-content/plugins/public/css/booking-grid.css` — đang chạy bản rời

Cách sửa: tắt rồi xoá bản rời (5 file `homestay-plugin.php`, `composer.json`, `phpunit.xml`, `readme.txt`,
`uninstall.php` và 6 thư mục `admin/`, `assets/`, `bin/`, `includes/`, `public/`, `tests/` nằm trực tiếp trong
`wp-content/plugins/`). **Đừng xoá `wp-content/plugins/index.php`** — đó là file của WordPress.

### Bảng hiện "Chi nhánh này chưa có phòng nào trong khoảng thời gian đã chọn"

Theo thứ tự:

1. Phòng đã điền **Mã hạng phòng KiotViet** chưa? Vào **Homestay → Cơ sở & Phòng**, tìm
   cảnh báo đỏ "Chưa map". Đây là nguyên nhân số một.
2. Phòng còn khung giờ nào **đang bật** không?
3. Cơ sở đó có phòng nào không (phòng nằm đúng cơ sở đang mở tab)?

### Bảng hiện "Chưa có chi nhánh nào để hiển thị"

Danh mục `hotel_site_*` trống. Kiểm tra option `hotel_booking_site_seeded` trong
database: nếu đang mắc ở giá trị `running` thì lần nạp khởi tạo trước dừng giữa chừng —
xoá option đó rồi tải lại trang bất kỳ để seeder chạy lại.

### Bảng hiện đúng lần đầu nhưng đổi chi nhánh thì báo lỗi

Đổi chi nhánh gọi `GET /wp-json/hotel-booking/v1/grid`. Kiểm tra:

1. Permalink không ở chế độ "Plain" (REST cần pretty permalink hoặc `?rest_route=`).
2. Plugin bảo mật / firewall có chặn `/wp-json/` với khách vãng lai không.

### Ô "Đã đặt" không khớp thực tế

Trạng thái đã đặt đọc từ đơn trong database của site (`occupied()` —
`class-hotel-booking-site-catalog.php:128`), không gọi KiotViet lúc render. Đơn tạo ngoài
website (đặt trực tiếp trên KiotViet) chỉ hiện sau khi đồng bộ về. Ngoài ra xem mục cache
bên dưới.

### Khách báo bảng "cũ" — ô trống nhưng bấm đặt lại báo hết

Payload lần đầu **nhúng thẳng vào HTML** để bảng hiện ngay không chờ request
(`public/views/booking-grid.php:9`). Nếu site bật **cache trang** (LiteSpeed, WP Rocket,
Cloudflare cache HTML…), khách nhận bản HTML cũ với trạng thái ô cũ. Không sao về dữ
liệu — máy chủ luôn từ chối ô đã kín khi đặt thật — nhưng trải nghiệm xấu. Loại trang
đặt phòng khỏi cache trang, hoặc đặt TTL ngắn.

---

## 7. Những điều cần biết trước khi lên production

- **Giá là tạm tính.** Máy chủ tính lại toàn bộ từ database khi nhận đơn; giá client gửi
  lên bị bỏ qua. Đừng hứa với khách con số trên bảng là giá chốt nếu danh mục đang sửa dở.
- **Khách vãng lai đặt được phòng** — route `/site-bookings` công khai có chủ đích. Muốn
  hạn chế thì phải tự thêm lớp chặn (ví dụ Cloudflare rate limit).
- **Phòng chưa map KiotViet không bán được** là hành vi cố ý: thà không bán còn hơn nhận
  đơn rồi không đẩy được sang KiotViet.
- Một lượt đặt gộp **nhiều ca liền kề thành một đơn KiotViet duy nhất**. Khách muốn hai
  phòng hoặc hai ngày thì làm hai lượt.
- **Đơn "Chờ đối soát" tự xử lý phần lớn trường hợp.** Khi mạng sang KiotViet trục trặc
  giữa chừng, đơn treo ở trạng thái này và ô vẫn được giữ (cố ý — tránh bán trùng). Cứ 5
  phút plugin tự dò lại KiotViet: tìm thấy đơn thì chốt, chắc chắn chưa tạo thì trả ô.
  Trường hợp máy không dám kết luận sẽ nằm lại bảng *Đơn đặt từ website* — bấm **Đối soát
  ngay** hoặc đối chiếu tay tại KiotViet. Đừng xoá đơn `unknown` trong database.
- Trên **điện thoại**, ô giữ kích thước và bảng cuộn ngang — không co giãn cho vừa màn
  hình. Đây là thiết kế, không phải lỗi responsive.
