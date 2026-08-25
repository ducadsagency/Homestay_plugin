# Phase 1 — Khung quản trị và danh sách đặt phòng

## Mục tiêu

Dựng khung menu wp-admin và màn hình danh sách đặt phòng có thể thao tác được: lọc, tìm,
phân trang, xem nhanh trạng thái.

## Đã làm

### Cấu trúc menu

| Menu | Slug | Nội dung |
| --- | --- | --- |
| Homestay → Đặt phòng | `hotel-booking` | Danh sách đặt phòng (mặc định) |
| Homestay → Vận hành | `hotel-booking-operations` | Đồng bộ thủ công, trạng thái sync, yêu cầu treo |
| Homestay → Cấu hình | `hotel-booking-settings` | Khoá tích hợp, CORS, timezone |

Trước đây tất cả nhồi vào một trang cấu hình duy nhất. Nay tách ba trang, mỗi trang một
lớp riêng, view để trong `admin/views/`.

### File mới

| File | Vai trò |
| --- | --- |
| `admin/class-hotel-booking-admin.php` | Đăng ký menu, setting, nạp CSS (viết lại) |
| `admin/class-hotel-booking-bookings-page.php` | Điều khiển danh sách đặt phòng |
| `admin/class-hotel-booking-operations-page.php` | Điều khiển trang vận hành |
| `admin/views/bookings-list.php` | Giao diện danh sách |
| `admin/views/operations.php` | Giao diện vận hành |
| `admin/views/settings.php` | Giao diện cấu hình (chuyển từ `admin/settings.php`) |
| `assets/admin.css` | CSS quản trị |

### Repository bổ sung

`Hotel_Booking_Order_Repository` thêm ba phương thức, tách sẵn `build_where()` dùng chung:

| Phương thức | Vì sao cần |
| --- | --- |
| `search()` | Phân trang theo offset. REST dùng cursor để không lệch khi có bản ghi chèn vào giữa, nhưng giao diện admin cần số trang nên phải có bản offset riêng |
| `count()` | Tổng số bản ghi khớp bộ lọc, để tính số trang |
| `count_by_status()` | Đếm theo trạng thái cho dãy lọc nhanh kiểu WordPress |

Bộ lọc hỗ trợ: trạng thái (1-4), chi nhánh, khoảng ngày tạo, và tìm theo mã đặt phòng
hoặc uuid.

## Quyết định đáng chú ý

**Đọc từ bản sao, không gọi KiotViet.** Mở trang quản trị không được phép làm chậm hay
tiêu quota API, nên toàn bộ màn hình đọc từ cột mirror. Muốn dữ liệu mới thì bấm đồng bộ
ở trang Vận hành. Đã ghi rõ điều này ngay trên đầu trang danh sách để người dùng không
tưởng nhầm là dữ liệu thời gian thực.

**Tìm kiếm chỉ theo mã và uuid.** Cố ý không cho tìm theo tên hay số điện thoại khách:
bảng mirror không lưu hai field đó (xem `docs/kiotviet-field-mapping.md`), và mở ô tìm
kiếm theo dữ liệu cá nhân sẽ tạo áp lực phải lưu chúng.

**Không có nút sửa/huỷ.** Tài liệu KiotViet không có endpoint update/cancel
(`document.md §1`, `§11`). Thêm nút chỉ để rồi báo lỗi là tệ hơn không có nút.

## Chưa kiểm chứng

Chủ dự án đã quyết định bỏ qua dựng môi trường (Q6), nên **các trang này chưa từng được
mở trên trình duyệt**. Những gì đã kiểm được và chưa kiểm được:

| Hạng mục | Trạng thái |
| --- | --- |
| Cân bằng ngoặc, quy ước tên file cho autoloader, mọi class tham chiếu đều tồn tại | Đã kiểm — 84 file PHP, 0 vấn đề |
| Mọi khoá `$context` mà view dùng đều được controller cấp | Đã kiểm thủ công |
| `php -l` | **Chưa chạy** — máy không có PHP CLI |
| Hiển thị thật, phân trang, bộ lọc trên trình duyệt | **Chưa chạy** |
| Truy vấn SQL chạy đúng trên MySQL thật | **Chưa chạy** |

## Rủi ro còn lại

| Rủi ro | Ghi chú |
| --- | --- |
| `paginate_links()` dựa vào query string hiện tại | Đã dùng `add_query_arg` nên giữ được bộ lọc khi chuyển trang, nhưng cần thử thật để chắc |
| Trang trống khi chưa đồng bộ | Đã xử lý bằng thông báo riêng phân biệt "chưa có dữ liệu" với "không khớp bộ lọc" |
