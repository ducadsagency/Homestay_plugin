# REST API `hotel-booking/v1`

Hợp đồng công khai cho frontend độc lập. Đặc tả máy đọc được: `docs/openapi.json`.

Base URL: `https://<site>/wp-json/hotel-booking/v1`

## Quy ước chung

Thành công:

```json
{ "data": { ... } }
```

Lỗi:

```json
{
  "error": { "code": "VALIDATION_ERROR", "message": "..." },
  "message": "..."
}
```

| Mã lỗi | HTTP | Khi nào |
| --- | --- | --- |
| `VALIDATION_ERROR` | 400 | Body/query sai định dạng, thiếu `customerName`/`phone` |
| `IDEMPOTENCY_KEY_REQUIRED` | 400 | Thiếu header `Idempotency-Key` khi tạo booking |
| `IDEMPOTENCY_CONFLICT` | 409 | Cùng key nhưng nội dung khác |
| `IDEMPOTENCY_IN_PROGRESS` | 409 | Cùng key đang được xử lý |
| `IDEMPOTENCY_UNRESOLVED` | 409 | Chưa xác định được kết quả với KiotViet, đang dò lại |
| `BOOKING_CONFLICT` | 409 | Hết phòng hoặc sản phẩm không còn bán được |
| `KIOTVIET_REJECTED` | 422 | KiotViet từ chối yêu cầu |
| `RATE_LIMITED` | 429 | Vượt hạn mức |
| `NOT_FOUND` | 404 | Không có booking tương ứng |
| `rest_forbidden` | 401 / 403 | Gọi `GET /bookings` mà chưa xác thực |
| `KIOTVIET_UNAVAILABLE` | 502 | Không gọi được KiotViet |
| `INTERNAL_ERROR` | 500 | Lỗi không mong đợi |

### CORS

Origin của frontend phải được thêm vào allow-list trong trang cấu hình plugin. Mặc định
mọi request khác origin bị chặn. Header được phép: `Content-Type`, `Accept`,
`Idempotency-Key`, `X-Requested-With`.

### Thời gian

Mọi tham số thời gian dùng ISO-8601. Nên gửi kèm offset tường minh
(`2026-09-01T14:00:00+07:00`). Chuỗi tương đối như `now` hay `+1 day` bị từ chối.

### Hạn mức

| Nhóm | Hạn mức |
| --- | --- |
| Catalog (`branches`, `room-classes`, `availability`, `products`) | 120 request / 60 giây / IP |
| `POST /quote` | 30 request / 60 giây / IP |
| `POST /bookings` | 10 request / 300 giây / IP + số điện thoại |
| Đọc booking | 60 request / 60 giây / IP |

---

## GET /branches

Không có tham số.

```json
{ "data": { "items": [
  { "id": 1, "name": "Chi nhánh 1", "code": "CN1", "address": "...", "isActive": true }
] } }
```

## GET /room-classes

| Tham số | Bắt buộc | Ghi chú |
| --- | --- | --- |
| `branchId` | có | số nguyên dương |

```json
{ "data": { "items": [
  { "id": 10, "name": "Deluxe", "description": "...", "images": ["https://..."],
    "basePrice": 500000, "productType": 6 }
] } }
```

## GET /availability

| Tham số | Bắt buộc | Ghi chú |
| --- | --- | --- |
| `branchId` | có | |
| `counterType` | có | 1 giờ, 2 ngày, 3 đêm |
| `checkInTime` | có | ISO-8601 |
| `checkOutTime` | có | ISO-8601, phải sau `checkInTime` |

```json
{ "data": { "items": [
  { "roomClassId": 10, "name": "Deluxe", "images": [], "availableQuantity": 3,
    "price": 500000, "version": 7, "status": "available", "promotion": null }
] } }
```

`status` chỉ nhận 3 giá trị:

| Giá trị | Ý nghĩa |
| --- | --- |
| `available` | còn phòng trống |
| `booked` | còn bán nhưng đã hết phòng trong khoảng thời gian yêu cầu |
| `unavailable` | KiotViet không cho bán, hoặc không trả về số phòng trống nên không khẳng định được |

`selected` **không** có trong response — đó là state của frontend, backend không lưu.

`promotion` là `null` khi chưa cấu hình rule; nếu có thì có dạng
`{ ruleCode, label, amount, percent, appliesTo, expiresAt }`. Đây là object giá, không
phải trạng thái Order.

## GET /products

| Tham số | Bắt buộc | Ghi chú |
| --- | --- | --- |
| `branchId` | có | |
| `productTypes` | không | mặc định `2,3` (hàng hóa, dịch vụ) |
| `categoryId` | không | |
| `search` | không | |

```json
{ "data": { "items": [
  { "productId": 99, "code": "SP01", "name": "Bia", "description": "", "unit": "lon",
    "images": [], "price": 25000, "available": true, "productType": 2 }
] } }
```

---

## POST /quote

Body nhận đúng phần lựa chọn. Mọi field tiền bạc và `version` client gửi lên đều bị bỏ qua.

```json
{
  "branchId": 1,
  "counterType": 2,
  "checkInTime": "2026-09-01T14:00:00+07:00",
  "checkOutTime": "2026-09-02T12:00:00+07:00",
  "roomClasses": [{ "id": 10, "quantity": 2, "note": "tầng cao" }],
  "addonItems": [{ "productId": 99, "quantity": 2 }]
}
```

Response:

```json
{ "data": {
  "roomSubtotal": 1000000,
  "addonSubtotal": 50000,
  "promotionDiscount": 0,
  "total": 1050000,
  "lines": [
    { "type": "roomClass", "id": 10, "name": "Deluxe", "quantity": 2, "unitPrice": 500000, "lineTotal": 1000000 },
    { "type": "addon", "productId": 99, "name": "Bia", "quantity": 2, "unitPrice": 25000, "lineTotal": 50000 }
  ],
  "expiresAt": "2026-08-25T10:05:00+00:00"
} }
```

`expiresAt` cho biết thời điểm báo giá hết hiệu lực; sau mốc đó nên gọi lại trước khi đặt.

## POST /bookings

Header bắt buộc: `Idempotency-Key: <chuỗi duy nhất, tối đa 191 ký tự>`.

```json
{
  "customerName": "Nguyễn Văn A",
  "phone": "0900000000",
  "email": "a@example.com",
  "branchId": 1,
  "counterType": 2,
  "checkInTime": "2026-09-01T14:00:00+07:00",
  "checkOutTime": "2026-09-02T12:00:00+07:00",
  "adultQuantity": 2,
  "childQuantity": 0,
  "note": "",
  "roomClasses": [{ "id": 10, "quantity": 2, "note": "" }],
  "addonItems": [{ "productId": 99, "quantity": 2 }],
  "payment": { "method": "transfer", "amount": 500000 }
}
```

`payment.method` chỉ nhận `cash`, `card`, `transfer`.

Thành công — HTTP 201:

```json
{ "data": {
  "order": { "uuid": "…", "code": "DP0001", "status": 1 },
  "pricing": {
    "roomSubtotal": 1000000, "addonSubtotal": 50000, "promotionDiscount": 0,
    "total": 1050000, "totalPayment": 500000
  },
  "addonSyncState": "pending_contract",
  "createdAt": "2026-08-25T10:00:00+00:00"
} }
```

### `addonSyncState` — đọc kỹ

Tài liệu KiotViet hiện chưa công bố contract tạo dòng sản phẩm trong Order. Vì vậy plugin
**không** gửi `addonItems` sang KiotViet. Giá trị `pending_contract` nghĩa là:

> Món mua thêm đã được xác thực và tính tiền phía plugin, nhưng **chưa** nằm trong Order
> của KiotViet. Bộ phận vận hành phải nhập tay cho tới khi có endpoint chính thức.

Frontend tuyệt đối không được hiển thị là addon đã vào Order KiotViet.

### Hết phòng — HTTP 409

```json
{ "error": {
  "code": "BOOKING_CONFLICT",
  "message": "Một số lựa chọn không còn khả dụng theo KiotViet.",
  "conflicts": [
    { "type": "roomClass", "id": 10, "requested": 3, "available": 1, "reason": "insufficient_quantity" },
    { "type": "roomClass", "id": 12, "reason": "unavailable" },
    { "type": "product", "productId": 99, "reason": "not_allows_sale" }
  ]
} }
```

`reason` có thể là `insufficient_quantity`, `version_changed`, `unavailable`,
`not_found`, `not_allows_sale`, `price_unavailable`.

### Quy tắc Idempotency-Key

| Tình huống | Kết quả |
| --- | --- |
| Thiếu header | 400 `IDEMPOTENCY_KEY_REQUIRED` |
| Cùng key, cùng body, đã thành công | 201 kèm response cũ, **không** gọi KiotViet lần hai |
| Cùng key, body khác | 409 `IDEMPOTENCY_CONFLICT` |
| Cùng key, đang xử lý | 409 `IDEMPOTENCY_IN_PROGRESS` |
| Lần trước fail ở bước validate | Cho gửi lại cùng key |
| Lần trước mất kết nối giữa chừng | 409 `IDEMPOTENCY_UNRESOLVED` kèm `retryAfter`; thử lại **cùng key** sau ít phút |

Không bao giờ sinh key mới để "thử lại cho nhanh" — làm vậy có thể tạo booking trùng.

## GET /bookings/{uuid}

Công khai, nhưng `uuid` phải đúng định dạng GUID (`8-4-4-4-12` ký tự hex). Đây là
capability token: KiotViet cấp uuid khi tạo booking và plugin chỉ trả nó về đúng một lần
trong response `POST /bookings`, nên chỉ người đặt mới có. Không được đăng uuid ở nơi
công khai — ai có uuid là xem được booking đó.

```json
{ "data": { "booking": {
  "uuid": "…", "code": "DP0001", "branchId": 1,
  "status": 1, "statusText": "booked",
  "purchaseDate": "…", "createdDate": "…", "modifiedDate": "…",
  "saleChannelId": null, "adultQuantity": 2, "childQuantity": 0,
  "pricing": { "subTotal": 0, "discount": 0, "discountValue": 0, "surcharge": 0, "total": 1000000, "totalPayment": 500000 },
  "isCompletedPayment": false,
  "historyNote": "",
  "details": [
    { "uuid": "…", "productId": 10, "roomId": 55, "roomName": "P201",
      "quantity": 1, "price": 500000, "basePrice": 500000, "discount": 0, "subTotal": 500000,
      "checkInTime": "…", "checkOutTime": "…",
      "status": 1, "statusText": "booked",
      "productType": 6, "productTypeText": "room_class",
      "counterType": 2, "counterTypeText": "day",
      "parentUuid": null, "extraFeeId": null }
  ],
  "attachments": [],
  "addonLines": [
    { "productId": 99, "quantity": 2, "unitPrice": 25000, "lineTotal": 50000, "syncState": "pending_contract" }
  ]
} } }
```

Bảng ánh xạ trạng thái:

| Order `status` | `statusText` | Order Detail `status` | `statusText` |
| --- | --- | --- | --- |
| 1 | `booked` | 1 | `booked` |
| 2 | `completed` | 2 | `checked_in` |
| 3 | `cancelled` | 3 | `checked_out` |
| 4 | `unconfirmed` | 4 | `cancelled` |
| | | 5 | `unconfirmed` |

`productType`: 2 `goods`, 3 `service`, 6 `room_class`, 7 `extra_fee`.
`counterType`: 1 `hour`, 2 `day`, 3 `night`, 4 `month` (giá trị 4 chỉ xuất hiện ở dữ liệu
mirror, không dùng khi tạo booking).

**Lưu ý:** dữ liệu ở đây đọc từ mirror đã đồng bộ. Booking vừa tạo có thể chưa có đủ
`details` cho tới khi webhook hoặc worker chạy xong.

## GET /bookings

**Cần xác thực.** Route này trả về toàn bộ booking của khách sạn nên mặc định chỉ mở cho
người dùng WordPress có quyền `manage_options` (dùng cookie + nonce, hoặc application
password). Gọi không xác thực trả HTTP 401.

Khách hàng **không** dùng route này — họ xem booking của mình qua `GET /bookings/{uuid}`.

Site cần cấp quyền khác thì lọc `hotel_booking_can_list_bookings`:

```php
add_filter('hotel_booking_can_list_bookings', fn() => current_user_can('edit_shop_orders'));
```

| Tham số | Ghi chú |
| --- | --- |
| `branchId` | không bắt buộc |
| `status` | 1-4 |
| `createdFrom`, `createdTo` | ISO-8601 |
| `cursor` | lấy từ `pagination.nextCursor` của trang trước |
| `pageSize` | mặc định 20, tối đa 50 |

```json
{ "data": {
  "items": [ { "uuid": "…", "code": "…", "status": 1, "statusText": "booked", "pricing": { } } ],
  "pagination": { "pageSize": 20, "nextCursor": "MjAyNi0wOC0yNSAxMDowMDowMHzigKY" }
} }
```

Phân trang dùng cursor thay vì offset để không lệch khi có booking mới chèn vào giữa lúc
đang duyệt. `nextCursor` là `null` khi đã hết dữ liệu.

## POST /webhook

Dành riêng cho KiotViet, frontend không gọi. Yêu cầu header `x-signature` và `x-timestamp`;
chữ ký là `HMAC_SHA256(body + timestamp + retailerCode + secretKey, secretKey)`, timestamp
phải nằm trong 5 phút. Hỗ trợ `ORDER_CREATED`, `ORDER_UPDATED`, `ORDER_CANCELLED`.
