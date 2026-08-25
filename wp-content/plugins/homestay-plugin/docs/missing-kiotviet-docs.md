# CHƯA ĐỦ DỮ LIỆU TỪ TÀI LIỆU

> Deliverable bắt buộc theo `db.md §21` và `§31.8`.
> **Cập nhật 2026-08-25:** tài liệu KiotViet đã có tại `docs/kiotviet/api-docs.txt`
> (trích từ phần chủ dự án dán trong `plan.md`). File này đã được viết lại: phần lớn giả
> định cũ nay đã đối chiếu xong, chỉ còn lại các mục thật sự thiếu bên dưới.

## 1. Entity chưa có tài liệu → KHÔNG dựng bảng

`db.md §21` cấm tự tạo bảng chỉ vì thấy field khoá ngoại. Các bảng sau **cố ý không tồn tại**:

| Bảng bị cấm dựng | Chỉ vì tài liệu có field | Trạng thái |
| --- | --- | --- |
| `hotel_branches` | `branchId` | Không dựng. Branch đọc trực tiếp từ API mục 2 |
| `hotel_rooms` | `roomId`, `roomName` | Không dựng. Tài liệu không có API phòng vật lý |
| `hotel_room_classes` | `roomClasses[].id` | Không dựng bảng mirror. Chỉ có `hotel_room_class_cache` (PLUGIN EXTENSION, payload thô + TTL) |
| `hotel_prices` | `price`, `basePrice` | Không dựng |
| `hotel_time_slots` | `counterType` | Không dựng |
| `hotel_promotions` | — | Không dựng. Khuyến mại là logic plugin → `hotel_plugin_order_discounts` |
| `hotel_customers` | `customerId` | Không dựng. Tài liệu mục 7 có API khách hàng nhưng ngoài phạm vi phase này |
| `hotel_services` | `productType = 3` | Không dựng. Chỉ có `hotel_product_cache` (PLUGIN EXTENSION) |
| `hotel_extra_fees` | `extraFeeId` | Không dựng. Tài liệu không mô tả object phụ phí |

## 2. Vẫn thiếu tài liệu — CẦN BỔ SUNG

| # | Hạng mục | Ảnh hưởng | Xử lý hiện tại |
| --- | --- | --- | --- |
| 1 | **API attachment của đặt phòng** | `db.md §13` yêu cầu bảng `hotel_order_attachments` nhưng tài liệu **không có** endpoint hay object attachment nào. Bảng đã tạo nhưng **sẽ luôn rỗng** | Repository có sẵn `upsert_attachment()`, chỉ ghi khi response chứa `attachments`/`orderAttachments`. Cần bạn xác nhận nguồn dữ liệu |
| 2 | **Contract tạo dòng sản phẩm trong Order** | Xác nhận lại: `POST /public/order` mục 9.1 **chỉ** có `roomClasses` và `payment`, không có field cho hàng hóa/dịch vụ | Đúng như `document.md §2` dự liệu. Addon lưu ở extension table với `addonSyncState = pending_contract` |
| 3 | `roomName`, `id`, `orderId` của Order Detail | `db.md §7` liệt kê nhưng **không ví dụ nào** trong tài liệu trả về ba field này | Cột vẫn tạo, nullable. Ghi NULL khi response không có |
| 4 | `applyCondition` và `priceSteps` của bảng giá | Tài liệu mục 5.2 có mô tả (`Priority`, `DayOfWeeks`, `Dates`, `fromThHour`, `type`) nhưng **không nêu quy tắc áp dụng** | Plugin chỉ đọc `priceBookDetails[].price`, **bỏ qua** `applyCondition`/`priceSteps`. Cần bạn chốt nghiệp vụ |
| 5 | Kiểu của `version` (hạng phòng) và `originVersion` (Order) | Tài liệu để trống kiểu cho `version`; `originVersion` chỉ có ví dụ số `15` | `version` ép về int; `originVersion` lưu `varchar(64)` để không mất dữ liệu nếu KiotViet đổi sang chuỗi |
| 6 | Timezone của `checkInTime`/`checkOutTime` | Tài liệu mục 9.1 dùng `"2024-04-20 00:00:00"` — **không có offset**, tức là giờ địa phương của khách sạn | Plugin gửi đúng `Y-m-d H:i:s` theo timezone cấu hình (mặc định timezone WordPress). Vẫn nên xác nhận bằng một booking thử |
| 7 | `productType` trong response hàng hóa | Tài liệu mục 4 có tham số **request** `productTypes` nhưng **response không chứa** `productType` | Lọc loại hàng hóa phải để KiotViet làm; plugin **không** lọc lại phía mình (lọc phía plugin sẽ loại nhầm toàn bộ) |
| 8 | `code` của chi nhánh | `document.md §5` yêu cầu DTO branch có `code`, nhưng response mục 2 **không có** field này | DTO vẫn có khoá `code`, trả chuỗi rỗng. Cần bạn xác nhận có bỏ khỏi contract hay không |
| 9 | API cập nhật / huỷ đặt phòng | Tài liệu không có | Đúng như `document.md §11`: WordPress không gọi update/cancel; trạng thái chỉ đến từ webhook và read API |

## 3. Giả định cũ đã được tài liệu XÁC NHẬN ĐÚNG

Giữ lại để đối chiếu về sau.

| Hạng mục | Kết quả |
| --- | --- |
| Base URL `https://api-integration-hotel.kiotviet.vn/public/` | Đúng (mục 1) |
| Header `PublicApiKey` + `Accept: application/json` | Đúng (mục 1) |
| `GET /branches`, `/product`, `/pricebook`, `/room-class`, `/order`, `/order/list`, `/sale-channels` | Đúng |
| Tham số `IsActive`, `Name`, `categoryId` của `/product` | Đúng (mục 4) |
| Tham số `startDate`, `endDate` của `/room-class` | Đúng, và là **required** (mục 8.1) |
| Field `totalAvailableRoom`, `version`, `allowsSale` | Đúng (mục 8.1, mục 4) |
| `productImages[].Image` chữ I hoa | Đúng ở hàng hóa (mục 4); hạng phòng lại dùng `image` chữ thường (mục 8.1) — DTO chấp nhận cả hai |
| Lớp bọc response `data` và `result.data` | Đúng: `/order/list` bọc trong `result`, các endpoint khác bọc `data`, riêng `POST /order` trả thẳng object |
| Webhook `eventName` + `requestId` + `data.uuid` | Đúng (mục III.3) — **chốt câu hỏi Q3: dedupe theo `requestId`** |
| HMAC `data + timestamp + retailerCode + secretKey`, `x-timestamp` theo UTC | Đúng (mục III.1) |
| `order/list` `pageSize` tối đa 50 | Đúng (mục 9.3) |
| `sale-channels` `pageSize` mặc định 50, tối đa 100, field `Description` chữ D hoa | Đúng (mục 10.1) |

## 4. Giả định cũ đã SAI và đã được sửa

| # | Giả định sai | Thực tế theo tài liệu | Đã sửa ở |
| --- | --- | --- | --- |
| 1 | Gửi `checkInTime` dạng ISO-8601 kèm `+07:00` | Mục 9.1 dùng `"2024-04-20 00:00:00"`, không có `T`, không offset | `Hotel_Booking_DateTime::for_kiotviet()` |
| 2 | Gửi `price`/`amount` dạng `500000.0000` | Mục 9.1 khai báo kiểu **long**, ví dụ `"20000"` | `Hotel_Booking_Money::to_kiotviet_amount()` |
| 3 | Đơn giá phòng luôn là `basePrice` | Mục 8.1 có `pricePerHour`/`pricePerDay`/`pricePerNight`/`pricePerMonth`; ví dụ basePrice 100.000 nhưng giá đêm 700.000 | `Hotel_Booking_Catalog_Dto::room_price()` |
| 4 | `priceBookDetails` nằm trong `GET /pricebook` | Mục 5.1 **không** trả về; chỉ `GET /pricebook/{id}` (mục 5.2) mới có | `Hotel_Booking_Catalog_Gateway::pricebook()` |
| 5 | Tham số `branchIds[]` | Mục 8.1 khai báo `branchIds` là `int[]`; dạng `branchIds[]=` sẽ không bind | `Hotel_Booking_Catalog_Gateway` |
| 6 | `/product` nhận tham số `branchId` | Mục 4 không có tham số này; hàng hóa thuộc toàn cửa hàng | `Hotel_Booking_Catalog_Gateway::products()` |
| 7 | Response hàng hóa dùng khoá `productId` | Mục 4 trả về `id`; chỉ Order Detail mới gọi là `productId` | `Hotel_Booking_Catalog_Dto::product_id()` |
| 8 | Lọc `productType` phía plugin | Response mục 4 không có field `productType` → lọc phía plugin loại nhầm toàn bộ | `Hotel_Booking_Catalog_Controller::products()` |

## 5. Điểm tài liệu không nhất quán — báo theo `db.md §29`, KHÔNG tự sửa

| # | Vị trí | Nội dung không nhất quán | Xử lý hiện tại |
| --- | --- | --- | --- |
| 1 | `document.md §7` vs `§11` | §7 ghi dedupe `eventId`, §11 ghi `requestId` | Tài liệu KiotViet dùng `requestId` → theo §11. Column vẫn tên `eventId` theo `document.md §4`, là PLUGIN EXTENSION nên không tính zero-rename |
| 2 | `db.md §4` vs `document.md §3`/`§11` | `customerName` optional vs bắt buộc | Tài liệu KiotViet ghi optional; REST Homestay bắt buộc theo `document.md §11`. Không đổi tên field |
| 3 | `db.md §13` vs tài liệu KiotViet | `db.md` yêu cầu bảng attachment, tài liệu KiotViet không có object attachment | Đã tạo bảng theo `db.md`; xem mục 2.1 ở trên |
| 4 | `document.md §4` | Đặt tên cột `cursor` | `CURSOR` là reserved word MySQL 8 → dùng `cursorValue`. Bảng là PLUGIN EXTENSION |
| 5 | Tài liệu KiotViet mục 4 vs 8.1 | Ảnh hàng hóa dùng `Image` chữ hoa, ảnh hạng phòng dùng `image` chữ thường | Không tự sửa; DTO đọc cả hai |
| 6 | Tài liệu KiotViet mục 9.1 | Ghi chú nói `checkInTime` "không có giây" nhưng ví dụ lại là `2024-04-22 15:47:53` | Không tự sửa; gửi đúng định dạng `Y-m-d H:i:s` như ví dụ |
| 7 | Tài liệu KiotViet mục 2 | Field ghi là `"retailer Id"` (có dấu cách) | Không tự sửa. Plugin không mirror bảng branch nên không ảnh hưởng schema |
| 8 | `db.md §20` vs `document.md §1` | §20 yêu cầu chống double-booking theo `roomId`, nhưng khách không chọn `roomId` | `find_overlaps()` chỉ dùng để giám sát trên mirror sau sync, không chặn lúc tạo booking. Cần bạn xác nhận (Q4) |
