=== Homestay Plugin ===
Contributors: homestay
Tags: booking, hotel, kiotviet, rest-api
Requires at least: 6.0
Tested up to: 6.6
Requires PHP: 8.1
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Backend đặt phòng đồng bộ KiotViet Hotel. Chỉ cung cấp REST API, không tạo giao diện.

== Description ==

Plugin cung cấp REST API dưới namespace `hotel-booking/v1` để một frontend độc lập dựng
danh sách chi nhánh, hạng phòng, giá, availability, menu, báo giá và tạo booking.

Phase hiện tại là backend-only: plugin KHÔNG đăng ký shortcode, KHÔNG enqueue CSS/JS ra
frontend và KHÔNG tạo trang WordPress nào.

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

== Changelog ==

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
