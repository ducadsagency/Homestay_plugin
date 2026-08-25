# Phase 2 — Chi tiết đặt phòng và mở rộng trang vận hành

## Mục tiêu

Từ danh sách bấm vào xem được toàn bộ một đặt phòng, và cho người vận hành công cụ đối
soát khi dữ liệu lệch.

## Đã làm

### Màn hình chi tiết đặt phòng

`?page=hotel-booking&booking=<uuid>` hiển thị:

| Khối | Nội dung |
| --- | --- |
| Thẻ tóm tắt | Trạng thái, tổng tiền, đã thanh toán, số khách |
| Thông tin chung | Mã, uuid, chi nhánh, kênh bán, các mốc thời gian, ghi chú |
| Chi tiết phòng và phụ phí | Từng dòng: loại, phòng, hình thức lưu trú, nhận/trả phòng, số lượng, đơn giá, thành tiền, trạng thái |
| Món mua thêm | Kèm cảnh báo `pending_contract` |
| Tệp đính kèm | Chỉ hiện khi có |
| Đối soát | Tạm tính, giảm giá, thu khác, tổng cộng |
| Thao tác | Đọc lại từ KiotViet |

Dòng chi tiết con (phụ phí gắn vào một dòng phòng qua `parentUuid`) được thụt vào và có
dấu `↳`, để nhìn ra quan hệ cha–con thay vì thấy một danh sách phẳng khó hiểu.

### Thao tác đọc lại một đặt phòng

Nút "Đọc lại từ KiotViet" gọi `Hotel_Booking_Order_Sync::sync_order()` **ngay** thay vì
đẩy vào hàng đợi. Lý do: người bấm nút đang cần biết kết quả; đẩy vào hàng đợi thì họ phải
tự đoán khi nào xong. Đây là thao tác thủ công có kiểm soát nên không gây áp lực quota.

Bảo vệ: kiểm tra `manage_options`, `check_admin_referer`, và bắt buộc uuid đúng định dạng
GUID trước khi làm bất cứ điều gì.

### Trang vận hành thêm danh sách kênh bán

Đọc từ bảng mirror `hotel_sale_channels`, hiển thị đúng field tài liệu gồm cả `Description`
viết hoa chữ D.

## Quyết định đáng chú ý

**Trường hợp không tìm thấy đặt phòng được xử lý riêng.** Nếu uuid hợp lệ nhưng bản sao
chưa có (webhook chưa về), màn hình không báo lỗi cụt mà giải thích lý do và cho nút thử
đọc từ KiotViet. Đây là tình huống thường gặp ngay sau khi khách vừa đặt xong.

**Cảnh báo addon đặt ngay trên bảng, không giấu trong chú thích.** `document.md §11` cấm
trình bày addon như đã nằm trong đặt phòng KiotViet. Một dòng chữ nhỏ dễ bị bỏ qua nên
dùng hẳn khối `notice-warning` phía trên bảng.

**Vẫn không có nút sửa hay huỷ.** Phần mô tả dưới nút đọc lại nói rõ muốn sửa hoặc huỷ thì
thao tác trực tiếp trên KiotViet, để người dùng không đi tìm nút không tồn tại.

## Chưa kiểm chứng

| Hạng mục | Trạng thái |
| --- | --- |
| Kiểm tra tĩnh 86 file PHP | Đã chạy — 0 vấn đề |
| Mọi khoá `$context` view dùng đều được controller cấp | Đã đối chiếu thủ công |
| `php -l`, mở trang trên trình duyệt, bấm nút đọc lại | **Chưa chạy** — môi trường đã được quyết định bỏ qua |
| Hành vi khi KiotViet trả lỗi lúc bấm đọc lại | **Chưa chạy** — đường dẫn code đã có, chuyển hướng kèm `hb_resynced=0` |

## Rủi ro còn lại

| Rủi ro | Ghi chú |
| --- | --- |
| Bấm đọc lại khi chưa cấu hình PublicApiKey | Sẽ báo thất bại; trang Vận hành đã có cảnh báo đỏ khi thiếu khoá |
| Đặt phòng có rất nhiều dòng chi tiết | Bảng không phân trang. Thực tế một đặt phòng hiếm khi quá vài chục dòng nên chấp nhận được |
