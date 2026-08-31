=== Homestay Plugin ===
Contributors: homestay
Tags: booking, hotel, kiotviet, rest-api
Requires at least: 6.6
Tested up to: 6.7
Requires PHP: 8.1
Stable tag: 1.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Đặt phòng homestay đồng bộ KiotViet Hotel: REST API, bảng lịch đặt phòng cho khách và màn hình quản trị.

== Description ==

Plugin cung cấp REST API dưới namespace `hotel-booking/v1` để một frontend độc lập dựng
danh sách chi nhánh, hạng phòng, giá, availability, menu, báo giá và tạo booking.

Plugin gồm ba phần:

1. REST API dưới namespace `hotel-booking/v1` cho frontend độc lập.
2. Màn hình quản trị để xem và đối soát đặt phòng đã đồng bộ.
3. Shortcode `[homestay_booking_demo]` dựng giao diện đặt phòng thử cho khách.

Màn hình quản trị chỉ ĐỌC và ĐỒNG BỘ LẠI, không sửa và không huỷ đặt phòng, vì tài liệu
KiotViet chưa công bố endpoint tương ứng. Mọi thay đổi đặt phòng thực hiện trên KiotViet.

Yêu cầu PHP 8.1 trở lên (dùng readonly property và constructor promotion).

== Cấu hình ==

Vào Homestay Plugin trong menu quản trị và nhập:

* PublicApiKey của KiotViet
* Retailer code và webhook secretKey
* Danh sách origin frontend được phép gọi API (bắt buộc, mặc định chặn hết)

Khuyến nghị đặt secret bằng hằng số trong `wp-config.php` thay vì lưu trong cơ sở dữ liệu:

    define('HOTEL_BOOKING_PUBLIC_API_KEY', '...');
    define('HOTEL_BOOKING_WEBHOOK_SECRET', '...');
    define('HOTEL_BOOKING_RETAILER_CODE', '...');

== Dữ liệu ==

Deactivate plugin KHÔNG xoá bảng và KHÔNG xoá dữ liệu. Uninstall mặc định cũng giữ nguyên
dữ liệu; chỉ khi option `hotel_booking_delete_data_on_uninstall` được bật rõ ràng thì bảng
mới bị xoá.

== Giao diện đặt phòng thử ==

Dán shortcode sau vào một trang bất kỳ:

    [homestay_booking_demo]

Tham số tuỳ chọn:

* `branch` — chọn sẵn một chi nhánh, ví dụ `[homestay_booking_demo branch="3498"]`
* `title` — đổi tiêu đề hiển thị

Đây là bản demo dùng để nghiệm thu API. Nó gọi đúng những route công khai mà một frontend
độc lập sẽ dùng, nên chạy được demo nghĩa là contract API đã đúng. CSS và JavaScript chỉ
được nạp trên trang thực sự có shortcode.

Nếu frontend nằm ở tên miền khác WordPress, phải khai báo origin trong trang Cấu hình, nếu
không trình duyệt sẽ chặn toàn bộ request.

== Changelog ==

= 1.3.0 =
* Luồng đặt phòng mới lấy database làm nguồn sự thật: chiếm ô trước, đẩy KiotViet sau.
* Shortcode `[homestay_booking_grid]`: bảng lịch phòng × ngày × ca cho khách đặt trực tiếp.
* Trang Cơ sở & Phòng: quản lý chi nhánh, phòng, ca và quy tắc giảm giá combo.
* Đối soát tự động đơn `unknown`: cron 5 phút + nút "Đối soát ngay" trong quản trị; đơn
  xác nhận được thì chốt, đơn chắc chắn chưa tạo thì trả ô cho khách khác.
* Idempotency-Key kiểm cả nội dung yêu cầu; rate limit đếm nguyên tử bằng một câu SQL.
* Yêu cầu WordPress tối thiểu nâng lên 6.6.

= 1.2.0 =
* Thêm màn hình quản trị: danh sách đặt phòng có bộ lọc, chi tiết đặt phòng, trang vận hành.
* Thêm shortcode giao diện đặt phòng thử cho khách.
* Chặn liệt kê đặt phòng khi chưa xác thực; siết định dạng uuid ở route chi tiết.
* Cảnh báo khi chưa khai báo origin frontend.

= 1.1.0 =
* Mirror Order, Order Detail, Sale Channel và Attachment theo đúng 1:1 tên field KiotViet.
* Migration có version compare, idempotent, không mất dữ liệu.
* Tách transport injectable cho KiotViet client, thêm retry cho request an toàn.
* Báo giá tính bằng số nguyên đơn vị nhỏ nhất thay vì float.
* Idempotency có thêm trạng thái `unknown` kèm reconciler.
* CORS allow-list và rate limit cho route public.
* Gỡ toàn bộ tàn dư giao diện của phase trước.

= 1.0.0 =
* Bản khởi tạo.
