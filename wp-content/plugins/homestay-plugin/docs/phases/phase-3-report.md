# Phase 3 — Giao diện demo đặt phòng cho khách

## Mục tiêu

Một giao diện khách vãng lai đặt được phòng từ đầu tới cuối, chạy hoàn toàn qua REST API
công khai. Nếu demo này chạy được thì contract API đã đúng và một frontend độc lập cũng
dùng được với đúng bấy nhiêu thông tin.

## Cách dùng

Dán shortcode vào bất kỳ trang nào:

```
[homestay_booking_demo]
```

Tham số tuỳ chọn: `branch` (chọn sẵn chi nhánh), `title` (đổi tiêu đề). Shortcode cũng
được hiển thị sẵn trong trang Cấu hình để không phải tra tài liệu.

## File mới

| File | Vai trò |
| --- | --- |
| `public/class-hotel-booking-shortcode.php` | Đăng ký shortcode, nạp tài nguyên, truyền cấu hình sang JS |
| `public/views/booking-demo.php` | Khung HTML và bước đầu tiên |
| `public/css/booking-demo.css` | Giao diện, tự chứa, không phụ thuộc framework |
| `public/js/booking-demo.js` | Toàn bộ luồng đặt phòng (827 dòng, JavaScript thuần) |

## Luồng năm bước

| Bước | Route gọi | Nội dung |
| --- | --- | --- |
| 1. Chọn thời gian | `GET /branches` | Chi nhánh, hình thức lưu trú, nhận/trả phòng |
| 2. Chọn phòng | `GET /availability` | Thẻ hạng phòng kèm ảnh, giá, tình trạng, số phòng còn |
| 3. Món thêm | `GET /products` | Đồ ăn, thức uống, dịch vụ |
| 4. Thông tin | `POST /quote` | Báo giá từ máy chủ rồi nhập thông tin liên hệ |
| 5. Xác nhận | `POST /bookings` | Mã đặt phòng và số tiền |

## Quyết định đáng chú ý

**JavaScript không biết gì về KiotViet.** Cấu hình truyền sang trình duyệt chỉ gồm URL REST
của WordPress, nonce, locale và chuỗi hiển thị. Không URL KiotViet, không khoá, không tên
field nội bộ — đúng `document.md §11` "không cho frontend truyền URL KiotViet".

**Idempotency-Key giữ nguyên giữa các lần thử lại.** Đây là điểm mấu chốt chống đặt trùng.
Khi gặp `IDEMPOTENCY_UNRESOLVED` hoặc `KIOTVIET_UNAVAILABLE`, giao diện bảo khách bấm gửi
lại với **đúng key cũ** thay vì sinh key mới. Key chỉ được đổi ở hai chỗ: khi lựa chọn
không còn hợp lệ (`BOOKING_CONFLICT`) và khi khách bấm đặt phòng mới.

**Gặp xung đột thì tải lại danh sách phòng, không thử lại lựa chọn cũ.** Giá và tình trạng
phòng do máy chủ quyết định (`document.md §11`), nên khi máy chủ báo hết phòng thì giữ
nguyên lựa chọn cũ rồi bấm lại là vô nghĩa.

**Dựng DOM bằng `textContent`, không nối chuỗi HTML.** Dữ liệu đến từ máy chủ nhưng vẫn
không đưa thẳng vào `innerHTML` — đây là thói quen bắt buộc, không phải mức độ tin cậy của
nguồn dữ liệu.

**Cảnh báo món mua thêm xuất hiện ở ba nơi**: bước chọn món, bảng tạm tính, và trang xác
nhận — và chỉ hiện ở trang xác nhận khi khách thực sự chọn món. `document.md §11` cấm nói
addon đã nằm trong đặt phòng KiotViet.

**Tài nguyên chỉ nạp khi shortcode có mặt.** `wp_register_*` khi khởi động, `wp_enqueue_*`
chỉ trong `render()`.

## Đã kiểm chứng

Đây là phase đầu tiên có thứ kiểm chứng được bằng công cụ thật:

| Hạng mục | Kết quả |
| --- | --- |
| Cú pháp JavaScript — `node --check public/js/booking-demo.js` | **Đạt** |
| Mọi chuỗi `text.*` mà JS dùng đều được PHP cung cấp | **Đạt** — 36 chuỗi khớp hai chiều, không thiếu, không thừa |
| Kiểm tra tĩnh PHP: 89 file, ngoặc, autoloader, class tham chiếu | **Đạt** — 0 vấn đề |

Chính phép kiểm tra chuỗi bắt được một lỗi: tiêu đề bước chọn phòng đang dùng chuỗi
`selectRoom` vốn là thông báo lỗi "Hãy chọn ít nhất một phòng", nên khách vừa vào bước 2
đã thấy như bị báo lỗi. Đã đổi sang chuỗi tiêu đề riêng.

## Chưa kiểm chứng

| Hạng mục | Trạng thái |
| --- | --- |
| `php -l` | **Chưa chạy** — máy không có PHP CLI |
| Mở thật trên trình duyệt, bấm qua năm bước | **Chưa chạy** |
| Gọi REST API thật với dữ liệu KiotViet thật | **Chưa chạy** |
| Hiển thị trên di động | **Chưa chạy** — CSS đã có điểm ngắt ở 600px nhưng chưa nhìn thấy |
| Khả năng tiếp cận bằng bàn phím và trình đọc màn hình | **Chưa kiểm** — đã dùng nhãn liên kết `for`/`id`, `role="alert"`, `focus-visible`, nhưng chưa thử thật |

## Rủi ro còn lại

| Rủi ro | Ghi chú |
| --- | --- |
| Trình duyệt cũ không có `fetch` | Demo tự ngừng khởi động thay vì lỗi giữa chừng |
| Nhiều shortcode trên cùng một trang | Đã xử lý: mỗi khối là một thực thể riêng, đánh dấu `data-hb-ready` để không khởi tạo hai lần |
| `datetime-local` khác nhau giữa các trình duyệt | Giá trị được chuyển sang ISO-8601 kèm offset trước khi gửi, nên máy chủ nhận dạng chuẩn |
| Khách đóng trình duyệt giữa chừng | Không lưu trạng thái. Đúng cho một bản demo, nhưng frontend thật nên cân nhắc lưu tạm |
