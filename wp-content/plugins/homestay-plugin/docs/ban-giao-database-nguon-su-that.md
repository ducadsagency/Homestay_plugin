# Bàn giao — nhánh "database là nguồn sự thật"

Nhánh này đảo kiến trúc: danh mục do quản trị viên nhập trong WP Admin, đơn đặt ghi vào
database trước rồi mới đẩy sang KiotViet, và mọi thứ hiển thị đọc từ database.

**Điều quan trọng nhất phải biết trước khi đọc tiếp:** toàn bộ nhánh được viết trên một
máy **không có PHP CLI, không có WordPress đang chạy, không có MySQL, không có trình
duyệt**. Chưa một dòng PHP nào trong nhánh này từng được thực thi — kể cả các file test
mới viết. Mọi thứ đã được xác minh bằng đọc mã, lần luồng điều khiển bằng tay, đọc mã
nguồn WordPress core thật, và các script kiểm tra tĩnh trong `bin/`.

Danh sách dưới đây là những việc **chỉ làm được khi có môi trường thật**. Nó không phải
danh sách lỗi đã biết — phần lớn là xác nhận điều mã đã được viết để làm.

---

## 1. Chạy test — làm đầu tiên

```
composer test
```

Không một test nào trong nhánh này từng chạy. Đáng chú ý nhất là
`tests/unit/CatalogPageRenumberTest.php` (mới, 6 ca) vì nó chưa bao giờ được thấy màu.

Các script tĩnh thì đã chạy và xanh — chạy lại để đối chứng, **từ thư mục plugin**:

```
python bin/check-structure.py     # kỳ vọng: Van de = 0
python bin/check-templates.py     # kỳ vọng: lech = 0
python bin/check-strings.py       # kỳ vọng: không thiếu
node --check public/js/booking-grid.js        # và ba tệp booking-grid* còn lại
```

Chạy `check-structure.py` từ gốc repo sẽ quét nhầm cả `wp-includes/` và báo lỗi giả.

## 2. Kích hoạt plugin và xác nhận schema

- Phiên bản DB phải lên `1.2.0`.
- `SHOW TABLES LIKE '%hotel_site_%'` phải trả về **sáu** bảng: `hotel_site_branches`,
  `hotel_site_rooms`, `hotel_site_slots`, `hotel_site_combo_rules`,
  `hotel_site_bookings`, `hotel_site_booking_slots`.
- `SHOW INDEX FROM wp_hotel_site_booking_slots` — khoá `room_slot_date` phải có
  `Non_unique = 0`. **Đây là chốt chặn đặt trùng duy nhất.** Nếu nó không UNIQUE thì
  toàn bộ cơ chế chống đặt trùng của nhánh này vô hiệu.
- `SHOW CREATE TABLE` sáu bảng trên phải cho `ENGINE=InnoDB`. Chúng cần transaction;
  MyISAM sẽ **nuốt lặng** các câu `START TRANSACTION`/`ROLLBACK` mà không báo lỗi.
- Số dòng sau khi seed: 6 cơ sở / 9 phòng / 30 khung giờ / 12 quy tắc combo.

## 3. Kiểm bằng tay cơ chế chống đặt trùng — bắt buộc

Cơ chế này nằm trong `includes/repository/`, vốn bị loại khỏi coverage PHPUnit vì cần
WordPress thật. Không có cách nào kiểm nó bằng test đơn vị.

1. Mở hai tab trình duyệt trên cùng một trang có lưới.
2. Ở cả hai tab, chọn **cùng một ô** của cùng một phòng, cùng một ngày.
3. Điền thông tin khách ở cả hai tab, **số điện thoại khác nhau** (để hai đơn có
   Idempotency-Key khác nhau — cùng số sẽ rơi vào đường idempotency, không phải đường
   tranh chấp cần kiểm).
4. Bấm xác nhận ở tab 1, đợi thành công.
5. Bấm xác nhận ở tab 2.

Kỳ vọng: tab 2 nhận **HTTP 409**, đọc được "Một số khung giờ vừa được người khác đặt
mất", bảng tự tải lại và ô đó chuyển sang màu đã đặt.

```sql
SELECT COUNT(*) FROM wp_hotel_site_booking_slots
 WHERE roomId = ? AND slotId = ? AND slotDate = ?;   -- phải bằng đúng 1

SELECT code, status FROM wp_hotel_site_bookings ORDER BY createdAt DESC LIMIT 5;
-- chỉ một đơn cho ô đó; đơn của tab 2 không tồn tại
```

## 4. Việc cần làm khi có kết nối KiotViet thật

**Sai lệch đã biết giữa thiết kế và mã.** Thiết kế §7 bước 5 nói phải gọi availability
trước khi tạo đơn; mã hiện gửi `version => 0` và bỏ bước đó. Đây là hoãn có chủ đích,
không phải bỏ sót: viết một lời gọi availability mà không có API thật để thử là đổi một
rủi ro đã biết lấy một rủi ro chưa biết.

Chế độ hỏng hiện tại **an toàn**: KiotViet từ chối → đơn chuyển `failed` → ô được trả
lại → khách được báo gọi lễ tân. Không bao giờ nhận đơn mà không giữ được chỗ.

Khi có API thật, quyết định lại bước này bằng bằng chứng.

## 5. Nợ kỹ thuật đã biết, cố ý để ngoài phạm vi

| Việc | Vì sao để lại |
| --- | --- |
| Test hồi quy năm đường cho `Site_Booking_Service` | Cần bỏ `final` khỏi ba class production, hoặc dựng interface, hoặc viết stub `wpdb` đầy đủ. Cả ba là refactor đáng kể lên đúng đoạn mã an toàn nhất của nhánh, trong môi trường không chạy được một dòng test nào để biết có làm hỏng gì không. Nên quyết định giữa interface và stub **sau khi** chạy được test. |
| 11 bảng gương KiotViet có thể đang là MyISAM | `dbDelta` **không bao giờ** đổi engine của bảng đã tồn tại. Nếu muốn transaction cho nhóm bảng đó thì phải `ALTER TABLE ... ENGINE=InnoDB` bằng tay. Sáu bảng `hotel_site_*` không dính vì chúng là bảng mới. |
| Lost update giữa hai tab ở màn danh mục | Hai tab cùng sửa một tập khung giờ: cả hai qua kiểm, ai ghi sau thắng, im lặng. Chặn thật cần cột `version`/`updatedAt` so ở `WHERE` của từng `UPDATE`. |
| `bin/check-strings.py` không phủ lưới | Nó chỉ đối chiếu `booking-demo.js` với shortcode demo. Nhóm `booking-grid*.js` không được kiểm. Đã đối chiếu tay một lần: 49 khoá đều có. Đáng mở rộng — nhưng cảnh báo cho người mở rộng: regex `text\.([A-Za-z]+)` bắt nhầm đuôi của `context.` và bắt nhầm `text.replace()`. |
| **Rate limit của route công khai không nguyên tử** | `Hotel_Booking_Rate_Limiter::check()` đọc `get_transient()` rồi mới `set_transient()`. Không có object cache thì đó chỉ là `get_option()`/`update_option()` — không có tăng nguyên tử. Nhiều request đồng thời cùng đọc được số cũ nên cùng lọt qua, hạn mức 10 req/60s không giữ được dưới burst. **Đây là mã có sẵn trên `master`, nhánh này không sửa nó** — nhưng nhánh này thêm một route ghi công khai (`POST /site-bookings`) mỗi lần gọi là một lần chiếm ô thật và một lần gọi KiotViet, nên nó gánh nặng hơn trước nhiều. Sửa bằng bộ đếm nguyên tử thật (`INSERT ... ON DUPLICATE KEY UPDATE count = count + 1`, hoặc `wp_cache_incr()` nếu có object cache). |
| **Idempotency-Key không ràng buộc với nội dung yêu cầu** | `Site_Booking_Service::book()` thấy khoá trùng là trả thẳng đơn cũ, không so nội dung. Luồng anh em trong chính repo này làm đúng: `Booking_Controller` + `Intent_Repository::request_hash()` trả `409 IDEMPOTENCY_CONFLICT` khi khoá trùng mà nội dung khác, và có test ghim hành vi (`tests/unit/IdempotencyHashTest.php`). **Cố ý chưa sửa trong nhánh này:** fix đúng cần thêm cột `requestHash` và một hàm băm ổn định; nếu băm không ổn định thì một lần thử lại hợp lệ sẽ bị từ chối nhầm — tức đổi một rủi ro lý thuyết lấy một lỗi chặn khách đặt phòng thật, trong môi trường không chạy được một dòng test nào để biết. Làm khi chạy được test, theo đúng mẫu `request_hash()` đã có. |
| `syncError` hiện nguyên văn cho quản trị viên | Cột này có hai đường ghi. Đường `on_api_error()` chỉ nhận chuỗi cố định. Đường `on_unknown()` nhận message tuỳ ý từ nhánh `catch (Throwable)` trong `push()` — hiện **không** có đường thực thi nào ném ngoại lệ non-`Api_Exception`, và người xem là `manage_options`. Giữ nguyên vì với trạng thái `unknown` chủ nhà **phải** đối soát tay và thông điệp thô là dữ kiện có giá trị thật. Muốn làm cứng thì đổi nhánh `catch (Throwable)` sang chuỗi cố định — `on_unknown()` đã log đầy đủ nên không mất dữ kiện. |

## 6. Những chỗ dễ hiểu nhầm — đọc trước khi sửa

**Giờ trong `hotel_site_bookings` không phải UTC.** `checkInTime`/`checkOutTime` lưu
**giờ tường thuật của web** (`wp_timezone()`); chỉ `createdAt`/`updatedAt` mới là UTC.
Đưa `checkInTime` thẳng vào `wp_date()` hay `mysql2date()` sẽ cộng thêm một lần lệch múi
giờ nữa. Dùng `Bookings_Page::site_time()`. Payload gửi KiotViet đổi múi giờ theo đường
riêng qua `DateTime::for_kiotviet()` — đừng lẫn hai đường.

**`$wpdb->query()` trả `int(0)` chứ không phải `false`** khi câu lệnh chạy thành công mà
không khớp dòng nào. Phải kiểm `=== false`; viết `!$result` hay `empty($result)` sẽ
rollback oan mỗi lần quản trị viên bấm Lưu mà không đổi gì.

**"Khung giờ liền kề" là liền kề theo `sortOrder`, không phải theo giờ đồng hồ.** Định
nghĩa nằm ở `Site_Booking_Service::book()` và `Combo_Pricer::runs()`.

**Một phòng biến mất khỏi lưới khi thiếu MỘT trong hai điều kiện**: chưa điền mã hạng
phòng KiotViet, hoặc không còn khung giờ nào đang bật. Không có thông báo nào — đây là
chỗ gây bối rối nhất khi mới nhập liệu.

**Repository danh mục có hai bản, cố ý.** Bản cho trang khách lọc `active = 1`; bản cho
màn quản trị **không** lọc, vì nếu lọc thì tắt một khung giờ xong sẽ không còn đường bật
lại bằng giao diện.
