# Phase 4 — Rà soát tổng thể và bàn giao

## Kết quả kiểm tra

| # | Hạng mục | Công cụ | Kết quả |
| --- | --- | --- | --- |
| 1 | Cấu trúc PHP: cân bằng ngoặc, quy ước tên file cho autoloader, mọi class tham chiếu đều tồn tại | `bin/check-structure.py` | **Đạt** — 89 file, 62 class/interface, 0 vấn đề |
| 2 | Cân bằng khối `if/endif`, `foreach/endforeach` trong view | `bin/check-templates.py` | **Đạt** — 7 file view, 0 lệch |
| 3 | Cú pháp JavaScript | `node --check` | **Đạt** |
| 4 | Chuỗi hiển thị khớp hai chiều giữa PHP và JS | `bin/check-strings.py` | **Đạt** — 36 chuỗi, không thiếu, không thừa |
| 5 | Zero-rename field KiotViet | Kiểm tương đương `bin/verify-zero-rename.php` | **Đạt** — rename count = 0 |
| 6 | Tính toàn vẹn `$ref` của OpenAPI | Kiểm JSON | **Đạt** — 30 tham chiếu, 0 thiếu |

## Lỗi phát hiện trong quá trình rà soát

| # | Lỗi | Cách phát hiện | Đã sửa |
| --- | --- | --- | --- |
| 1 | Tiêu đề bước chọn phòng dùng chuỗi `selectRoom` vốn là thông báo lỗi "Hãy chọn ít nhất một phòng" — khách vừa vào bước 2 đã tưởng bị báo lỗi | `check-strings.py` phát hiện chuỗi `chooseRooms` khai báo mà không dùng | Đổi sang chuỗi tiêu đề riêng |
| 2 | View chi tiết thoát sớm bằng `return` với thẻ `</div>` đặt ngay trước — dễ bị bỏ sót khi sửa về sau | Đọc lại thủ công | Đổi sang `if/else` |
| 3 | Ba view báo lệch khối `endif` | `check-templates.py` bản đầu | **Không phải lỗi code** — do regex của script không xử lý ngoặc lồng `if (isset($_GET[...]))`. Đã sửa script |

## Bổ sung công cụ

Ba script Python trong `bin/` được lưu lại vì chúng đã bắt được lỗi thật. `bin/README.md`
ghi rõ chúng là **phương án tạm**, không thay thế `php -l` và PHPUnit, và liệt kê thẳng
những loại lỗi chúng không phát hiện được.

## Tổng kết ba phase giao diện

| Phase | Nội dung | Commit |
| --- | --- | --- |
| 1 | Khung menu ba trang, danh sách đặt phòng có lọc và phân trang | `559f8a6` |
| 2 | Chi tiết đặt phòng, đọc lại một đặt phòng, danh sách kênh bán | `f5c1705` |
| 3 | Shortcode demo, luồng đặt phòng năm bước cho khách | `cc6dbbb` |

Phiên bản plugin lên `1.2.0`. DB version **giữ nguyên** `1.1.0` vì phase giao diện không
đụng tới schema — không có gì để migrate.

## Trạng thái thực tế: cái gì chạy được, cái gì chưa biết

Đây là phần quan trọng nhất của báo cáo này.

### Đã kiểm chứng bằng công cụ

Sáu hạng mục trong bảng đầu. Chúng chứng minh code **đúng cấu trúc và đúng liên kết**.

### Chưa từng chạy

| Hạng mục | Vì sao |
| --- | --- |
| `php -l` toàn plugin | Máy không có PHP CLI |
| 59 test case PHPUnit | Chủ dự án quyết định bỏ qua dựng môi trường (Q6) |
| Mở màn hình quản trị trên trình duyệt | Chưa có WordPress chạy |
| Bấm qua năm bước của demo | Chưa có WordPress chạy |
| Gọi API KiotViet thật | Chưa có khoá và sandbox |
| Truy vấn SQL trên MySQL thật | Chưa có môi trường |

**Nói thẳng:** kiểm tra tĩnh không chứng minh được plugin chạy đúng. Nó chỉ loại bỏ được
nhóm lỗi cấu trúc. Những lỗi kiểu sai tên tham số truy vấn, sai kiểu dữ liệu trả về, hay
lỗi hiển thị chỉ lộ ra khi chạy thật.

## Việc cần làm trước khi dùng thật

1. **Cài PHP 8.1 và Composer**, chạy `composer install && composer verify`. Đây là việc
   có giá trị cao nhất còn lại — 59 test case đang nằm không.
2. **Khai báo origin frontend** trong trang Cấu hình nếu frontend khác tên miền, nếu không
   trình duyệt chặn toàn bộ request kể cả bước tạo đặt phòng.
3. **Nhập PublicApiKey, retailer code và webhook secret**; nên đặt bằng hằng số trong
   `wp-config.php` thay vì lưu trong cơ sở dữ liệu.
4. **Chạy thử một đặt phòng thật** trên tài khoản KiotViet để xác nhận ba điểm còn chưa
   chắc: định dạng thời gian gửi đi, kiểu dữ liệu của `price`, và cấu trúc webhook.
5. **Bổ sung ba mục tài liệu còn thiếu** — API tệp đính kèm, quy tắc `applyCondition` và
   `priceSteps` của bảng giá, và `code` của chi nhánh (xem `docs/missing-kiotviet-docs.md`).

## Giới hạn đã biết của bản demo

| Giới hạn | Ghi chú |
| --- | --- |
| Không lưu trạng thái khi đóng trình duyệt | Chấp nhận được với một bản demo; frontend thật nên cân nhắc |
| Nonce hết hạn trên trang được cache | Chỉ ảnh hưởng người đã đăng nhập WordPress; khách vãng lai không bị |
| Chưa kiểm khả năng tiếp cận | Đã dùng nhãn liên kết `for`/`id`, `role="alert"`, `focus-visible`, nhưng chưa thử bằng trình đọc màn hình |
| Không có bước thanh toán | REST API đã nhận `payment` nhưng demo chưa dựng giao diện cho phần này |
