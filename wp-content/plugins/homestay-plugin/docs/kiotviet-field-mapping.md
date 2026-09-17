# Bảng mapping field KiotViet → DB column

> Deliverable bắt buộc theo `db.md §27` và `§31`.
> Nguồn: **chỉ** các mục tài liệu đã được cung cấp trong `db.md` — §3 (Order), §4/§5/§6
> (request tạo đặt phòng), §7 (Order Detail), §13 (Attachments), §14 (Sale Channel),
> §15/§16 (tham số API list).
> Scope theo `db.md §30`: 9.1 Tạo đặt phòng, 9.2 Chi tiết, 9.3 Danh sách, 10.1 Kênh bán.
>
> **Quy ước:** cột `DB COLUMN` giữ nguyên 100% tên field KiotViet. Mọi cột do plugin thêm
> đều được đánh dấu `Yes` ở cột `PLUGIN EXTENSION?`.

---

## 1. `{prefix}hotel_orders` — mirror Order (db.md §3)

| SOURCE FIELD | SOURCE LOCATION | TYPE THEO TÀI LIỆU | REQUIRED / OPTIONAL | DB COLUMN | PLUGIN EXTENSION? | GHI CHÚ |
| --- | --- | --- | --- | --- | --- | --- |
| uuid | Order | guid | response | `uuid` | No | PRIMARY KEY, giữ nguyên tên |
| customerId | Order | int | response | `customerId` | No | §17 → bigint unsigned |
| purchaseDate | Order | datetime | response | `purchaseDate` | No | §17 → DATETIME, không đổi thành `_at` |
| code | Order | string | response | `code` | No | Index thường, **không** UNIQUE (xem GHI CHÚ A) |
| branchId | Order | int | required ở create request | `branchId` | No | §17 → bigint unsigned |
| status | Order | int (1-4) | response | `status` | No | 1 đã đặt, 2 hoàn thành, 3 đã hủy, 4 chưa xác nhận (§3) |
| modifiedDate | Order | datetime | response | `modifiedDate` | No | §17 → DATETIME |
| retailerId | Order | int | response | `retailerId` | No | §17 → bigint unsigned |
| discount | Order | money | response | `discount` | No | §17 → DECIMAL, cấm FLOAT |
| soldById | Order | int | response | `soldById` | No | §17 → bigint unsigned |
| createdDate | Order | datetime | response | `createdDate` | No | §17 → DATETIME, không đổi thành `created_at` |
| createdBy | Order | int | response | `createdBy` | No | §17 → bigint unsigned |
| createdByName | Order | string | response | `createdByName` | No | varchar(255) — quyết định implementation |
| modifiedBy | Order | int | response | `modifiedBy` | No | §17 → bigint unsigned |
| discountRatio | Order | number | response | `discountRatio` | No | DECIMAL(9,4) — quyết định implementation |
| total | Order | money | response | `total` | No | §17 → DECIMAL |
| totalPayment | Order | money | response | `totalPayment` | No | §17 → DECIMAL |
| surcharge | Order | money | response | `surcharge` | No | §17 → DECIMAL |
| saleChannelId | Order | int | response | `saleChannelId` | No | §17 → bigint unsigned; index theo §19 |
| originVersion | Order | *không nêu* | response | `originVersion` | No | Tài liệu không nêu kiểu → varchar(64) để không mất dữ liệu dù là số hay chuỗi. Quyết định implementation (§18) |
| historyNote | Order | string | response | `historyNote` | No | TEXT — quyết định implementation |
| isCompletedPayment | Order | boolean | response | `isCompletedPayment` | No | §17 → TINYINT(1) |
| adultQuantity | Order | int | optional ở create request | `adultQuantity` | No | §18 → nullable |
| childQuantity | Order | int | optional ở create request | `childQuantity` | No | §18 → nullable |
| subTotal | Order | money | response | `subTotal` | No | §17 → DECIMAL |
| discountValue | Order | money | response | `discountValue` | No | §17 → DECIMAL |
| name | Customer detail (`GET /customer/{id}`) | string | response | `customerName` | **Yes** | Tên hiển thị được xác minh từ `customerId`; không thuộc response Order và chỉ lưu tên, không lưu thông tin liên hệ khách |
| — | — | — | — | `rawPayload` | **Yes** | Bản JSON gốc của response. Không có trong KiotViet. Giữ để không mất field mới và để đối soát khi debug |
| — | — | — | — | `syncedAt` | **Yes** | Thời điểm plugin ghi mirror. Không có trong KiotViet |

**GHI CHÚ A —** `db.md §19` cho phép "xem xét unique cho `code`" nhưng cũng yêu cầu:
*"Nếu tài liệu không đảm bảo uniqueness của field nào thì phải nêu rõ trước khi áp dụng."*
Tài liệu được cung cấp **không** khẳng định `code` là duy nhất, và `document.md §4` chỉ liệt kê
`code` ở nhóm *index*. → Chỉ áp dụng UNIQUE cho `uuid`. `code` là KEY thường.

---

## 2. `{prefix}hotel_order_details` — mirror Order Detail (db.md §7)

| SOURCE FIELD | SOURCE LOCATION | TYPE THEO TÀI LIỆU | REQUIRED / OPTIONAL | DB COLUMN | PLUGIN EXTENSION? | GHI CHÚ |
| --- | --- | --- | --- | --- | --- | --- |
| id | OrderDetail | int | response | `id` | No | Không dùng AUTO_INCREMENT — đây là id do KiotViet cấp |
| orderId | OrderDetail | int | response | `orderId` | No | §17 → bigint unsigned |
| uuid | OrderDetail | guid | response | `uuid` | No | PRIMARY KEY (document.md §4: uuid unique) |
| productId | OrderDetail | int | response | `productId` | No | §17 → bigint unsigned |
| quantity | OrderDetail | number | response | `quantity` | No | Tài liệu không nêu là số nguyên → DECIMAL(18,4) để không mất phần thập phân với dịch vụ. Quyết định implementation (§18) |
| price | OrderDetail | money | response | `price` | No | §17 → DECIMAL |
| discount | OrderDetail | money | response | `discount` | No | §17 → DECIMAL |
| createdDate | OrderDetail | datetime | response | `createdDate` | No | §17 → DATETIME |
| discountRatio | OrderDetail | number | response | `discountRatio` | No | DECIMAL(9,4) — quyết định implementation |
| modifiedDate | OrderDetail | datetime | response | `modifiedDate` | No | §17 → DATETIME |
| orderUuid | OrderDetail | guid | response | `orderUuid` | No | Giữ nguyên tên; index theo §19 |
| isDeleted | OrderDetail | boolean | response | `isDeleted` | No | §17 → TINYINT(1) |
| roomId | OrderDetail | int | response | `roomId` | No | Khách không chọn `roomId`; KiotViet gán sau (document.md §1) |
| roomName | OrderDetail | string | response | `roomName` | No | varchar(255) — quyết định implementation |
| checkInTime | OrderDetail | datetime | required ở create request | `checkInTime` | No | §17 → DATETIME |
| checkOutTime | OrderDetail | datetime | required ở create request | `checkOutTime` | No | §17 → DATETIME |
| status | OrderDetail | int (1-5) | response | `status` | No | 1 đã đặt, 2 đã nhận phòng, 3 đã trả phòng, 4 đã hủy, 5 chưa xác nhận (§8) |
| productType | OrderDetail | int (2,3,6,7) | response | `productType` | No | 2 hàng hóa, 3 dịch vụ, 6 hạng phòng, 7 phụ phí (§9) |
| counterType | OrderDetail | int (1-4) | response | `counterType` | No | 1 giờ, 2 ngày, 3 đêm, 4 tháng (§10). Giá trị 4 chỉ mirror/read-only |
| retailerId | OrderDetail | int | response | `retailerId` | No | §17 → bigint unsigned |
| branchId | OrderDetail | int | response | `branchId` | No | §17 → bigint unsigned |
| basePrice | OrderDetail | money | response | `basePrice` | No | §17 → DECIMAL |
| subTotal | OrderDetail | money | response | `subTotal` | No | §17 → DECIMAL |
| parentUuid | OrderDetail | guid | response | `parentUuid` | No | Liên kết detail con → cha (§11). Index trực tiếp trên `parentUuid` |
| extraFeeId | OrderDetail | int | response | `extraFeeId` | No | §12 giữ nguyên tên; §21 không dựng bảng phụ phí riêng |
| — | — | — | — | `rawPayload` | **Yes** | JSON gốc của detail |
| — | — | — | — | `syncedAt` | **Yes** | Thời điểm plugin ghi mirror |

---

## 3. `{prefix}hotel_sale_channels` — mirror Sale Channel (db.md §14)

| SOURCE FIELD | SOURCE LOCATION | TYPE THEO TÀI LIỆU | REQUIRED / OPTIONAL | DB COLUMN | PLUGIN EXTENSION? | GHI CHÚ |
| --- | --- | --- | --- | --- | --- | --- |
| id | SaleChannel | int | response | `id` | No | PRIMARY KEY |
| name | SaleChannel | string | response | `name` | No | Index theo §19 (prefix 191 ký tự cho utf8mb4) |
| isActive | SaleChannel | boolean | response | `isActive` | No | §17 → TINYINT(1); index theo §19 |
| createdBy | SaleChannel | int | response | `createdBy` | No | §17 → bigint unsigned |
| createdDate | SaleChannel | datetime | response | `createdDate` | No | §17 → DATETIME |
| Description | SaleChannel | string | response | `Description` | No | Giữ nguyên chữ `D` hoa theo §14/§29. Không đổi thành `description` |
| — | — | — | — | `rawPayload` | **Yes** | JSON gốc |
| — | — | — | — | `syncedAt` | **Yes** | Thời điểm plugin ghi mirror |

---

## 4. `{prefix}hotel_order_attachments` — Attachments (db.md §13)

| SOURCE FIELD | SOURCE LOCATION | TYPE THEO TÀI LIỆU | REQUIRED / OPTIONAL | DB COLUMN | PLUGIN EXTENSION? | GHI CHÚ |
| --- | --- | --- | --- | --- | --- | --- |
| id | Attachment | int | response | `id` | No | PRIMARY KEY |
| attachmentUrl | Attachment | string | response | `attachmentUrl` | No | TEXT (URL có thể dài) |
| fileName | Attachment | string | response | `fileName` | No | varchar(255) |
| createdDate | Attachment | datetime | response | `createdDate` | No | §17 → DATETIME |
| — | — | — | — | `orderUuid` | **Yes** | `db.md §13` yêu cầu ghi rõ: `orderUuid = PLUGIN EXTENSION` vì object attachment trong tài liệu không mô tả field này. Đây là khoá liên kết do plugin thêm, không phải field KiotViet |
| — | — | — | — | `rawPayload` | **Yes** | JSON gốc |

---

## 5. Field request tạo đặt phòng (db.md §4/§5/§6)

Các field này được validate ở domain layer, không sinh thêm column mirror
(Order/Order Detail đã chứa kết quả). Ghi lại để chứng minh zero-rename ở lớp payload.

| SOURCE FIELD | SOURCE LOCATION | TYPE THEO TÀI LIỆU | REQUIRED / OPTIONAL | DB COLUMN | PLUGIN EXTENSION? | GHI CHÚ |
| --- | --- | --- | --- | --- | --- | --- |
| phone | CreateBooking request | string | required | — | No | Gửi nguyên tên sang `POST /public/order` |
| customerName | CreateBooking request | string | optional (KiotViet) | — | No | REST Homestay bắt buộc (document.md §11). Không đổi tên field |
| email | CreateBooking request | string | optional | — | No | — |
| checkInTime | CreateBooking request | datetime | required | — | No | — |
| checkOutTime | CreateBooking request | datetime | required | — | No | — |
| counterType | CreateBooking request | int | required | — | No | Tạo booking chỉ cho 1/2/3 (§4 + document.md §11) |
| branchId | CreateBooking request | int | required | — | No | — |
| adultQuantity | CreateBooking request | int | optional | — | No | — |
| childQuantity | CreateBooking request | int | optional | — | No | — |
| note | CreateBooking request | string | optional | — | No | — |
| roomClasses | CreateBooking request | array | required | — | No | Phần tử đúng 5 field: `id`, `quantity`, `price`, `note`, `version` (§5) |
| roomClasses[].id | CreateBooking request | int | required | — | No | Không đổi thành `roomClassId` (§5) |
| roomClasses[].quantity | CreateBooking request | int | required | — | No | — |
| roomClasses[].price | CreateBooking request | money | required | — | No | Server tự điền từ KiotViet, không nhận từ client (document.md §11) |
| roomClasses[].note | CreateBooking request | string | optional | — | No | — |
| roomClasses[].version | CreateBooking request | int | required | — | No | Server tự điền, không nhận từ client |
| payment | CreateBooking request | object | optional | — | No | Đúng 2 field `method`, `amount` (§6) |
| payment.method | CreateBooking request | string | required nếu có payment | — | No | Chỉ `cash`, `card`, `transfer` (§6) |
| payment.amount | CreateBooking request | money | required nếu có payment | — | No | §17 → DECIMAL khi lưu |

`db.md §6` cấm tự thêm `transactionCode`, `status`, `paidAt`, `createdBy`, `updatedAt` vào
payment. → Plugin không thêm bất kỳ field nào trong số đó.

---

## 6. Tham số API list (db.md §15/§16) — giữ nguyên tên ở lớp DTO/API-compatible

| SOURCE FIELD | SOURCE LOCATION | TYPE | REQUIRED / OPTIONAL | DB COLUMN | PLUGIN EXTENSION? | GHI CHÚ |
| --- | --- | --- | --- | --- | --- | --- |
| createdDateFrom | Order list request | datetime | optional | — | No | Giữ nguyên tên khi gọi KiotViet |
| createdDateTo | Order list request | datetime | optional | — | No | — |
| statuses | Order list request | int[] | optional | — | No | 1-4 |
| pageIndex | Order list request | int | optional | — | No | — |
| pageSize | Order list request | int | optional | — | No | Tối đa 50 (§15) — plugin clamp đúng 50 |
| name | SaleChannel list request | string | optional | — | No | — |
| isActive | SaleChannel list request | bool | optional | — | No | — |
| saleChannelIds | SaleChannel list request | int[] | optional | — | No | — |
| pageIndex | SaleChannel list request | int | optional | — | No | — |
| pageSize | SaleChannel list request | int | optional | — | No | Mặc định 50, tối đa 100 (§16) |

---

## 7. Bảng PLUGIN EXTENSION (toàn bộ column là extension)

Theo `document.md §4`. Không có field nào trong nhóm này được coi là field KiotViet.

| Bảng | Column | GHI CHÚ |
| --- | --- | --- |
| `hotel_product_cache` | `productId`, `branchId`, `payload`, `cachedAt`, `expiresAt` | Cache Product/Pricebook. `productId`/`branchId` chỉ là khoá tra cứu, không phải mirror schema |
| `hotel_room_class_cache` | `roomClassId`, `branchId`, `payload`, `cachedAt`, `expiresAt` | Cache Room Class/availability |
| `hotel_booking_intents` | `id`, `idempotencyKey`, `requestHash`, `state`, `orderUuid`, `response`, `attempts`, `lastError`, `createdAt`, `updatedAt` | Idempotency |
| `hotel_webhook_events` | `eventId`, `eventType`, `payloadHash`, `payload`, `receivedAt`, `processedAt`, `processError` | Dedupe webhook |
| `hotel_sync_state` | `resource`, `cursorValue`, `lastSyncedAt`, `lastError` | `cursorValue` thay cho `cursor` vì `CURSOR` là reserved word của MySQL 8 |
| `hotel_booking_addons` | `id`, `orderUuid`, `productId`, `quantity`, `unitPrice`, `lineTotal`, `syncState`, `createdAt` | Không phải schema KiotViet (document.md §4) |
| `hotel_plugin_order_discounts` | `id`, `orderUuid`, `ruleCode`, `amount`, `meta`, `createdAt` | Khuyến mại phía plugin |

---

## 8. Tổng kết đếm field

| Chỉ số | Giá trị |
| --- | --- |
| Column lấy trực tiếp từ tài liệu KiotViet | 61 (Order 26 + Order Detail 25 + Sale Channel 6 + Attachment 4) |
| Column plugin tự bổ sung trong bảng mirror | 9 (`customerName` x1, `rawPayload` x4, `syncedAt` x3, `orderUuid` ở attachments x1) |
| Column trong bảng PLUGIN EXTENSION thuần | 41 |
| Field KiotViet bị rename | 0 |

Xác minh tự động: `php bin/verify-zero-rename.php` (fail build nếu khác 0).
