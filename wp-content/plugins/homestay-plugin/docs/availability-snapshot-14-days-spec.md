# Đặc tả: Lịch khả dụng 14 ngày theo hạng phòng

**Trạng thái:** Chờ người dùng duyệt đặc tả  
**Ngày:** 2026-09-14

## Mục tiêu

Shortcode đặt phòng hiển thị 14 ngày liên tiếp, bắt đầu từ ngày hiện tại theo timezone KiotViet. Ô lịch biểu diễn **hạng phòng**, không phải phòng vật lý. KiotViet vẫn tự phân phòng khi tạo đơn.

Ô có trạng thái `booked` khi API KiotViet trả hạng phòng không còn số lượng trống cho khoảng thời gian đó; `past` cho slot đã qua; `unavailable` khi KiotViet không cho bán hoặc dữ liệu không xác định được. Khi ngày lịch mới bắt đầu, dải tự chuyển sang ngày mới và snapshot của dải mới được yêu cầu làm mới.

## Ràng buộc nguồn dữ liệu

Tài liệu Public API Hotel của KiotViet chỉ công bố hạng phòng cùng số lượng phòng trống; request tạo đặt phòng chỉ nhận `roomClasses`, không nhận `roomId`. Vì vậy không hiển thị hay cam kết phòng vật lý cụ thể. Nguồn: <https://www.kiotviet.vn/huong-dan-su-dung-kiotviet/hotel-ket-noi-api/ket-noi-api/>.

Một hạng phòng có 13 slot giờ/ngày (09:00–22:00). Gọi trực tiếp 14 ngày sẽ tạo 182 lượt availability và đã được xác minh bị KiotViet throttling. Không được đổi frontend sang `days=14` rồi gọi live từng slot.

## Thiết kế được đề xuất

### Snapshot theo lô 2 ngày

- Một snapshot thuộc `branchId`, `from` (ngày đầu lô), `days=2`, timezone và cache epoch hiện hành.
- Giá trị snapshot là dữ liệu grid đã chuẩn hoá theo contract hiện tại, cùng `fetchedAt` và `expiresAt`.
- Lịch 14 ngày gồm bảy snapshot 2 ngày. API grid 14 ngày chỉ ghép các snapshot; không tự gọi 182 lượt KiotViet trong request của khách.
- Snapshot chưa có hoặc hết hạn trả metadata `pendingChunks`/`updatedAt` để UI báo số lô đang đồng bộ. Chỉ các lô đã có dữ liệu mới được chọn.

### Làm mới nền an toàn

- Thêm một hook scheduler dành riêng cho snapshot availability.
- Mỗi job chỉ làm một lô 2 ngày. Các lô cùng branch cách nhau tối thiểu 70 giây, dựa trên bằng chứng KiotViet chấp nhận 26 slot/2 ngày rồi cần khoảng một phút hồi hạn mức.
- Job đầu được enqueue khi shortcode hoặc REST cần dải 14 ngày mà cache thiếu. Sử dụng Action Scheduler nếu có, fallback WP-Cron theo pattern scheduler hiện tại.
- Mỗi ngày frontend tính lại ngày hiện tại theo timezone KiotViet. Khi `from` khác snapshot hiện hành, endpoint enqueue bảy lô của dải mới.
- Refresh định kỳ không được chồng lấn một branch/range. Job đang chạy là nguồn duy nhất được phép ghi snapshot của lô đó.

### Tính đúng đắn khi dữ liệu thay đổi

- Sau booking được plugin tạo thành công, hoặc webhook/order sync nhận thay đổi, invalidation phải đánh dấu các snapshot branch liên quan là stale và enqueue lô bị ảnh hưởng trước.
- Quote và `POST /bookings` vẫn luôn đọc lại availability trực tiếp từ KiotViet. Snapshot chỉ phục vụ hiển thị; không phải nguồn quyết định tạo đơn.
- UI hiển thị “Cập nhật lúc …” và “Đang đồng bộ X/7 lô” khi chưa hoàn thiện. Không hiển thị ô chưa xác minh là còn trống.

## Contract REST

`GET /availability-grid` giữ `branchId`, `from`, `days`. Với `days=14`, response bổ sung phần metadata công khai:

```json
{
  "branch": { "id": 123, "name": "Chi nhánh trung tâm" },
  "from": "2026-09-14",
  "days": 14,
  "rooms": [],
  "snapshot": {
    "updatedAt": "2026-09-14T10:20:00+07:00",
    "pendingChunks": 3,
    "totalChunks": 7,
    "stale": true
  }
}
```

Response không tiết lộ dữ liệu khách, đơn hay ID phòng vật lý. Với `days` 1–2, endpoint giữ tương thích dữ liệu hiện có và có thể phục vụ live để frontend pager cũ tiếp tục hoạt động trong giai đoạn chuyển đổi.

## Trải nghiệm khách

- Mở shortcode thấy đầy đủ 14 ngày khi snapshot đã sẵn sàng.
- Ngày hiện tại được tô dấu; ngày cũ không thể chọn.
- Hạng phòng hết chỗ hiển thị `Đã đặt/Đã hết`; slot đang chọn chỉ là state cục bộ của trình duyệt.
- Khi khách mở trang lần đầu và snapshot chưa có, UI giải thích đang đồng bộ thay vì báo lỗi kết nối hoặc hiển thị dữ liệu rỗng như còn trống.
- Không hiển thị tên phòng vật lý và không hứa giữ một phòng cụ thể.

## Phạm vi thay đổi dự kiến

```text
includes/domain/availability-snapshot…       snapshot, merge và trạng thái stale
includes/domain/availability-grid…           đọc snapshot 14 ngày, vẫn giữ xác minh slot
includes/sync/scheduler…                     enqueue từng lô 2 ngày
includes/rest/catalog-controller…            metadata snapshot và enqueue khi thiếu
includes/kiotviet/catalog-gateway…           invalidation snapshot sau order/sync
public/js/booking-demo.js                    tải 14 ngày và render trạng thái đồng bộ
tests/unit + tests/contract                  cache, enqueue, stale, merge, daily rollover
docs/availability-snapshot-14-days-spec.md  đặc tả này
```

Không thêm database table/migration, dependency hay field không được KiotViet công bố. Snapshot dùng WordPress transient; việc cache bị eviction chỉ làm dải trở về trạng thái “đang đồng bộ”, không làm tạo đơn sai.

## Kiểm thử và tiêu chí hoàn thành

1. Một request khách `days=14` không trực tiếp gọi 182 availability KiotViet.
2. Bảy lô được xếp tuần tự, mỗi lô hai ngày và cách nhau ít nhất 70 giây.
3. Grid 14 ngày chỉ có slot đã xác minh; lô thiếu có metadata pending rõ ràng.
4. Hết phòng từ KiotViet hiển thị `booked`; slot qua giờ hiển thị `past`.
5. Qua ngày theo timezone cấu hình, request mới bắt đầu từ ngày mới và không dùng snapshot của dải cũ như dữ liệu mới.
6. Booking, webhook và sync làm stale snapshot đúng branch; quote/booking vẫn xác minh live.
7. Unit/contract/lint pass; không chạy POST tạo Order thật khi không có chấp thuận riêng.

## Rủi ro vận hành được chấp nhận

- Lần khởi tạo hoặc transient bị dọn cần khoảng bảy phút để có đủ 14 ngày.
- WP-Cron phụ thuộc traffic; site nên có cron hệ thống hoặc Action Scheduler đang hoạt động để refresh đúng nhịp.
- Snapshot có thể trễ tối đa chu kỳ làm mới với thay đổi chỉ diễn ra bên ngoài KiotViet webhook/sync; submit vẫn được KiotViet xác minh nên không tạo đơn khi hết phòng.
