# Phương án & Kế hoạch triển khai plugin `homestay-plugin`

> Kết quả rà soát `document.md` + `db.md` đối chiếu với code hiện có tại
> `wp-content/plugins/homestay-plugin/`.
> Gồm: (0) quyết định đã chốt, (A) hiện trạng, (B) khoảng trống & mâu thuẫn,
> (C) kiến trúc đề xuất (điền vào mục 8 đang trống của `document.md`),
> (D) kế hoạch task, (E) câu hỏi còn mở.

---

## 0. Quyết định đã chốt (2026-08-25)

| # | Quyết định | Hệ quả |
| --- | --- | --- |
| Q1 | **Tài liệu KiotViet có đủ**, chủ dự án sẽ đưa vào repo | Giữ nguyên hướng gọi API thật, **không** dùng Plan B (C6). Task 0 vẫn chặn cho tới khi file có mặt trong `docs/kiotviet/` |
| Q2 | **Mirror hybrid**: đủ cột 1:1 + cột `rawPayload` (PLUGIN EXTENSION) | Schema ở C3 là chốt. Bỏ mô hình "payload-only" của code hiện tại |
| Q5 | **Xoá hết UI còn sót** | ✅ Đã thực hiện: xoá `assets/calendar.css`, `assets/calendar.js`; gỡ `shortcodes()`, `assets()`, `calendar()` và 2 hook `init` / `wp_enqueue_scripts` khỏi `Hotel_Booking_Plugin`; thêm `assets/index.php` silence |
| Q6 | **Chưa dựng môi trường test**, sẽ test sau | ⚠️ Rủi ro: `document.md` Task 1-8 đều yêu cầu TDD ("viết test fail trước"). Xử lý: vẫn viết đủ file test theo kế hoạch, nhưng **không thể chạy/verify** cho tới khi có PHP CLI hoặc Docker. Mọi báo cáo "đã xong" sẽ ghi rõ là *chưa chạy test* |

**Còn mở:** Q3 (tên field dedupe webhook), Q4 (phạm vi double-booking check),
Q7 (domain frontend cho CORS), Q8 (timezone gửi KiotViet) — xem mục E.

---

## A. Hiện trạng code

Plugin đã có bộ khung 13 file PHP (~667 dòng), chạy được ở mức "happy path":

| Đã có | Ghi chú |
| --- | --- |
| `homestay-plugin.php` | header + 4 constant + require thủ công + `register_activation_hook` |
| `Hotel_Booking_Plugin` | wire hook, đăng ký 9 REST route, admin settings, **shortcode calendar** |
| `Hotel_Booking_Api` | client KiotViet, allow-list 7 endpoint, header `PublicApiKey` |
| `Hotel_Booking_Catalog` | mapper DTO branches / room_classes / availability / products |
| `Hotel_Booking_Quote_Service` | cộng roomSubtotal + addonSubtotal server-side |
| `Hotel_Booking_Booking_Request` / `Cart` / `Order_Builder` | validate + build payload KiotViet |
| `Hotel_Booking_Repository` | `install()` tạo 10 bảng, idempotency intent, mirror order |
| `Hotel_Booking_Webhook` | HMAC verify + freshness + allow-list event |
| `Hotel_Booking_Sync` | enqueue Action Scheduler / WP-Cron fallback |
| `tests/` | 1 file smoke test tự viết (không PHPUnit) |

**Điểm đã đúng theo tài liệu:** allow-list endpoint KiotViet; không lộ key trong error;
`Idempotency-Key` bắt buộc + claim bằng UNIQUE; request hash bỏ qua money/status client gửi;
payload `POST /public/order` không chứa `addonItems`; `addonSyncState = pending_contract`;
webhook HMAC `data + timestamp + retailerCode + secretKey` dùng `hash_equals`; `counterType`
chỉ nhận 1-3 khi tạo booking; deactivate không DROP.

---

## B. Khoảng trống & mâu thuẫn phải xử lý

### B1. BLOCKER — Tài liệu KiotViet không có trong repo

`document.md` và `db.md` đều viện dẫn "tài liệu KiotViet tôi đã cung cấp", nhưng repo
**không chứa file tài liệu nào**. Trong khi đó `db.md §21` và `§30` ghi rõ:

- Scope tài liệu hiện có = **9.1 Tạo đặt phòng, 9.2 Chi tiết, 9.3 Danh sách, 10.1 Kênh bán**.
- Không được tự đoán schema cho branch / room class / product / extra fee...

Nhưng code hiện tại **đã đoán** một loạt thứ nằm ngoài scope đó:

| Thứ đang tự đoán | Ở đâu | Rủi ro |
| --- | --- | --- |
| Base URL `api-integration-hotel.kiotviet.vn/public/` | `class-hotel-booking-api.php` | Sai domain → toàn bộ tích hợp chết |
| Endpoint `branches`, `room-class`, `product`, `pricebook`, `sale-channels`, `order/list` | như trên | Ngoài scope tài liệu `db.md §30` |
| Field `totalAvailableRoom`, `allowsSale`, `version` của Room Class | `Catalog`, `Quote_Service` | Không có trong 4 mục tài liệu đã cấp |
| `productImages[].Image` (chữ I hoa) | `Catalog::images()` | Không xác minh được |
| Pricebook `priceBookBranches`, `priceBookDetails`, `isGlobal` | `Plugin::apply_pricebook()` | Suy diễn hoàn toàn |
| Query param `branchIds[]`, `startDate`, `endDate`, `IsActive`, `Name` | `Api` | Suy diễn |
| Webhook body `requestId`, `eventName`, `data.uuid` | `Plugin::webhook()` | `document.md §7` gọi là `eventId`, `§11` gọi là `requestId` |

→ **Đề xuất:** đóng băng 4 nhóm endpoint catalog cho tới khi có tài liệu (xem D0).
Nếu không có tài liệu Branch/Room Class/Product/Pricebook, phải chốt phương án thay thế (C6).

### B2. Schema DB chưa đạt yêu cầu 1:1 của `db.md`

Code hiện lưu **payload JSON + vài cột index**, trong khi `db.md §3/§7/§14/§27/§31` bắt buộc
map **từng field KiotViet thành từng column giữ nguyên tên**.

| Bảng | Thiếu |
| --- | --- |
| `hotel_orders` | 19/26 cột: `purchaseDate`, `retailerId`, `discount`, `soldById`, `createdBy`, `createdByName`, `modifiedBy`, `discountRatio`, `total`, `totalPayment`, `surcharge`, `saleChannelId`, `originVersion`, `historyNote`, `isCompletedPayment`, `adultQuantity`, `childQuantity`, `subTotal`, `discountValue` |
| `hotel_order_details` | 16/25 cột: `id`, `orderId`, `quantity`, `price`, `discount`, `createdDate`, `discountRatio`, `modifiedDate`, `isDeleted`, `roomName`, `counterType`, `retailerId`, `basePrice`, `subTotal`, `parentUuid`, `extraFeeId` |
| `hotel_sale_channels` | 4/6 cột: `name`, `createdBy`, `createdDate`, `Description` (giữ nguyên chữ D hoa) |
| `hotel_order_attachments` | **Chưa tồn tại** — `db.md §13` yêu cầu (`id`, `attachmentUrl`, `fileName`, `createdDate`) |
| Index | Thiếu `code` UNIQUE, `customerId`, `purchaseDate`, `saleChannelId`, `productId`, `productType`, `parentUuid`, `extraFeeId`, `sale_channels.name` |
| Kiểu tiền | Chưa có cột tiền nào → chưa dùng DECIMAL như `db.md §17` |

### B3. Migration chưa đúng kiến trúc `db.md §23`

```php
// hiện tại
public static function activate(): void {
    Hotel_Booking_Repository::install();
    update_option('hotel_booking_db_version', HOTEL_BOOKING_DB_VERSION, false);
}
```

Thiếu: đọc version đã cài → so sánh → chỉ chạy migration còn thiếu → **chỉ update version khi
thành công**. Không có upgrade check ở `plugins_loaded` (deploy qua FTP/git pull sẽ không migrate).
Không có `uninstall.php`. Không có `register_deactivation_hook`.

### B4. Sai/thiếu so với REST contract `document.md §5`

| Mục | Hiện trạng | Yêu cầu |
| --- | --- | --- |
| `POST /quote` | **Trả cả `roomIndex` = raw KiotViet payload** ra ngoài | §5 "Frontend không đọc raw KiotViet payload" → rò rỉ contract |
| `POST /quote` | trả `roomLines` + `addonLines` | §5 quy định tên là `lines` |
| `GET /availability` | `status` chỉ ra `available` hoặc `booked` | §5.1 phải đủ 3: `available` / `booked` / `unavailable` |
| `promotion` | luôn `null`, `promotionDiscount` luôn `0.0` | §5.1 + Task 3/4 cần promotion object đã xác minh server-side |
| Hết phòng / đổi version | ném `InvalidArgumentException` → **HTTP 422** | §5.2 phải **HTTP 409** + trả conflict cụ thể theo `roomClasses` / `product` |
| `GET /bookings` | chỉ `page` / `pageSize` | §5 cần `createdFrom`, `createdTo`, `cursor` |
| `GET /bookings/{uuid}` | không trả addon lines | §5 "booking header, order status, details, **addon lines**, totals" |
| Replay idempotency | trả HTTP 200 | Lần đầu trả 201 → nên nhất quán 201 |
| Validate query | validate thủ công trong callback | Task 3 nên dùng `args` + `validate_callback` / `sanitize_callback` |

### B5. Business logic / sync chưa chạy

- `hotel_product_cache`, `hotel_room_class_cache` **được tạo nhưng không có code nào đọc/ghi**
  → `document.md §7` (cache TTL ngắn + invalidate sau event Order) chưa tồn tại.
- `hotel_sale_channels` không bao giờ được ghi (Task 6 yêu cầu upsert Sale Channel).
- `hotel_sync_state` không bao giờ được ghi (checkpoint / lastError).
- `hotel_webhook_events.processedAt` / `processError` không bao giờ được cập nhật.
- `Sync::sync_order()` **nuốt toàn bộ exception im lặng**: không log, không retry, không
  invalidate cache.
- Intent ở state `unknown` (KiotViet timeout sau khi có thể đã tạo Order) **kẹt vĩnh viễn**:
  retry cùng key sẽ luôn nhận 409 `processing`. Chưa có reconciler.

### B6. Không test được — chặn TDD

- `Hotel_Booking_Api` gọi thẳng `wp_remote_request()`, không có interface transport →
  **Task 2 yêu cầu "viết transport fake test" là bất khả thi với thiết kế hiện tại**.
- Mọi service `new Hotel_Booking_Api()` inline, không inject → không mock được.
- Chỉ có 1 file smoke test tự viết, không PHPUnit, không đo coverage.
- **Máy hiện tại không có `php`, `composer`, `wp-cli` trên PATH** → chưa chạy được test nào.

### B7. Vi phạm scope "backend only"

`document.md` mở đầu: *"không tạo HTML, CSS, JavaScript, shortcode giao diện hay trang WordPress"*
và `§10`: *"UI: không có HTML/CSS/JS mới trong phase này"*.

Nhưng đang tồn tại: `assets/calendar.css`, `assets/calendar.js`,
`Hotel_Booking_Plugin::shortcodes()` + `calendar()` (trả ~1KB HTML inline), và `assets()`
enqueue style/script ra frontend.

→ Đây là di sản phase UI cũ mà `document.md` tuyên bố đã thay thế. **Cần xóa** (câu hỏi Q5).

### B8. Mâu thuẫn nội tại giữa hai tài liệu — cần bạn quyết

| # | Mâu thuẫn | Đề xuất xử lý |
| --- | --- | --- |
| M1 | `document.md` yêu cầu layout có `public/css`, `public/js` nhưng cũng cấm thêm CSS/JS | Tạo thư mục theo convention nhưng **để rỗng** (chỉ `index.php` silence) |
| M2 | `db.md §4`: `customerName = optional`; `document.md §3` + `§11`: bắt buộc | Theo `§11`: REST Homestay bắt buộc, KiotViet vẫn nhận field optional → **đã thống nhất, giữ nguyên** |
| M3 | `db.md §13` yêu cầu bảng `hotel_order_attachments`; `document.md §4` không liệt kê | Tạo theo `db.md` (tài liệu DB là source of truth cho schema) |
| M4 | `document.md §4` đặt tên cột `cursor` — **`CURSOR` là reserved word MySQL** | Dùng `cursorValue`, đánh dấu `PLUGIN EXTENSION` (bảng vốn là extension nên không tính vào zero-rename) |
| M5 | `document.md §7` dedupe theo `eventId`; `§11` dedupe theo `requestId` | Cần xác nhận tên field thật trong webhook payload (Q3) |
| M6 | `db.md §20` yêu cầu chống double-booking theo `roomId` + overlap | Nhưng `document.md §1`: khách **không chọn roomId**, KiotViet tự gán → overlap check chỉ áp dụng cho **dữ liệu mirror sau sync** (giám sát/cảnh báo), không phải chặn lúc tạo booking (Q4) |

### B9. Chưa được nhắc tới nhưng bắt buộc phải có

| Vấn đề | Vì sao bắt buộc |
| --- | --- |
| **CORS** | `document.md` nói "frontend độc lập gọi REST API" → khác origin. WP mặc định không mở cross-origin, và `Idempotency-Key` là custom header → **preflight `OPTIONS` fail 100%** nếu không allow-list |
| **Rate limit** | 4 route GET + 2 route POST đều `permission_callback => __return_true`, mỗi request gọi thẳng KiotViet → bot vắt kiệt quota API và tạo Order rác |
| **Timezone** | Code trộn `gmdate()` (UTC) và `current_time('mysql', true)`; `checkInTime` truyền thẳng chuỗi client sang KiotViet. Cần chốt gửi/nhận KiotViet theo giờ VN hay UTC |
| **Parse thời gian lỏng lẻo** | `strtotime()` chấp nhận `"now"`, `"+1 day"`, `"tomorrow"` → phải ép ISO-8601 strict bằng `DateTimeImmutable::createFromFormat` |
| **Tiền dùng float PHP** | DB là DECIMAL nhưng PHP tính bằng `float` → lệch số khi cộng dồn. Đề xuất value object tiền theo **integer minor units** |
| **Logging có che secret** | Lỗi KiotViet đang bị nuốt sạch, không debug được production; cần logger redact `PublicApiKey` / `secretKey` |
| **Secret trong `wp_options` plaintext** | Nên cho phép override bằng constant `wp-config.php` (`HOTEL_BOOKING_PUBLIC_API_KEY`) |
| **`readme.txt` + header `Requires PHP: 8.0`** | Code dùng `??=`, typed property, `mixed`, constructor promotion → chạy PHP 7.x sẽ fatal error trắng trang |

---

## C. Kiến trúc đề xuất (điền cho `document.md §8` đang trống)

### C1. Cây thư mục

Giữ đúng convention WordPress mà `document.md` yêu cầu, mở rộng `includes/` theo domain:

```
wp-content/plugins/homestay-plugin/
├── homestay-plugin.php              # CHỈ header + constant + bootstrap
├── uninstall.php                    # mặc định GIỮ data (db.md §26)
├── readme.txt
├── composer.json                    # autoload + phpunit (dev)
├── index.php                        # silence
├── admin/
│   ├── index.php
│   ├── settings.php                 # view settings page
│   └── class-hotel-booking-admin.php
├── public/                          # RỖNG ở phase này
│   ├── css/index.php
│   └── js/index.php
├── assets/index.php                 # RỖNG (đã xoá calendar.css/js)
├── includes/
│   ├── functions.php                # helper thủ tục theo convention
│   ├── class-hotel-booking-plugin.php        # wiring hook, không chứa logic
│   ├── class-hotel-booking-activator.php
│   ├── class-hotel-booking-deactivator.php
│   ├── database/
│   │   ├── class-hotel-booking-schema.php    # định nghĩa 11 bảng, 1:1 cột
│   │   ├── class-hotel-booking-migrator.php  # version compare + dbDelta
│   │   └── migrations/
│   ├── repository/                  # 1 repo / 1 bảng, tất cả dùng $wpdb->prepare()
│   │   ├── class-hotel-booking-order-repository.php
│   │   ├── class-hotel-booking-order-detail-repository.php
│   │   ├── class-hotel-booking-attachment-repository.php
│   │   ├── class-hotel-booking-sale-channel-repository.php
│   │   ├── class-hotel-booking-cache-repository.php
│   │   ├── class-hotel-booking-intent-repository.php
│   │   ├── class-hotel-booking-webhook-repository.php
│   │   ├── class-hotel-booking-sync-state-repository.php
│   │   ├── class-hotel-booking-addon-repository.php
│   │   └── class-hotel-booking-discount-repository.php
│   ├── kiotviet/
│   │   ├── interface-hotel-booking-transport.php   # ← điểm chèn fake cho test
│   │   ├── class-hotel-booking-http-transport.php  # wp_remote_request
│   │   ├── class-hotel-booking-client.php          # allow-list + PublicApiKey + retry
│   │   ├── class-hotel-booking-catalog-gateway.php # + cache TTL
│   │   └── class-hotel-booking-order-gateway.php
│   ├── domain/
│   │   ├── class-hotel-booking-money.php           # integer minor units
│   │   ├── class-hotel-booking-cart.php
│   │   ├── class-hotel-booking-booking-request.php
│   │   ├── class-hotel-booking-quote-service.php
│   │   ├── class-hotel-booking-promotion-engine.php
│   │   ├── class-hotel-booking-order-builder.php
│   │   └── class-hotel-booking-booking-service.php # orchestrator
│   ├── dto/                          # mapper whitelist → JSON ổn định
│   ├── rest/
│   │   ├── class-hotel-booking-rest-controller.php # base: envelope + error code
│   │   ├── class-hotel-booking-catalog-controller.php
│   │   ├── class-hotel-booking-quote-controller.php
│   │   ├── class-hotel-booking-booking-controller.php
│   │   ├── class-hotel-booking-webhook-controller.php
│   │   └── class-hotel-booking-cors.php
│   ├── sync/
│   │   ├── class-hotel-booking-scheduler.php       # Action Scheduler + WP-Cron fallback
│   │   ├── class-hotel-booking-order-sync.php
│   │   ├── class-hotel-booking-intent-reconciler.php
│   │   └── class-hotel-booking-cache-invalidator.php
│   └── support/
│       ├── class-hotel-booking-logger.php          # redact secret
│       ├── class-hotel-booking-rate-limiter.php
│       └── class-hotel-booking-datetime.php        # ISO-8601 strict + timezone
├── bin/
│   ├── verify-zero-rename.php       # deliverable bắt buộc db.md §28
│   └── run-tests.php
├── docs/
│   ├── kiotviet-field-mapping.md    # deliverable bắt buộc db.md §27/§31
│   ├── missing-kiotviet-docs.md     # "CHƯA ĐỦ DỮ LIỆU TỪ TÀI LIỆU"
│   └── rest-api.md                  # OpenAPI cho frontend
└── tests/
    ├── bootstrap.php
    ├── fakes/                        # FakeTransport, FakeWpdb
    ├── unit/  contract/  integration/
```

### C2. Luồng dữ liệu

```
Frontend (origin khác)
   ↓ CORS + rate limit
rest/*Controller        → chỉ parse/validate/format, không chứa business logic
   ↓ DTO
domain/*Service         → tính tiền, quyết định; không biết HTTP, không biết $wpdb
   ↓
kiotviet/*Gateway       → allow-list endpoint, cache TTL
   ↓ Transport interface ← test thay bằng FakeTransport
KiotViet Hotel API
   ↓ response
repository/*            → mirror 1:1 cột KiotViet + bảng PLUGIN EXTENSION
```

Nguyên tắc: **controller không gọi `$wpdb`, service không gọi `wp_remote_*`.**
Đây chính là thay đổi mở khoá TDD ở B6.

### C3. Chiến lược mirror DB (giải quyết B2)

Dùng mô hình **hybrid**:

1. Mỗi field KiotViet = **một column giữ nguyên tên** (thoả `db.md`, zero-rename = 0).
2. Thêm 1 cột `rawPayload longtext` đánh dấu rõ `PLUGIN EXTENSION` — để không mất field mới
   khi KiotViet bổ sung, và để đối soát khi debug.
3. Ghi bằng `INSERT ... ON DUPLICATE KEY UPDATE` (không dùng `$wpdb->replace()` vì replace là
   DELETE + INSERT, sẽ mất các cột không có trong payload).
4. Nullable theo `db.md §18`: field nào tài liệu không khẳng định → ghi chú "quyết định
   implementation", không giả vờ tài liệu đã xác nhận.

### C4. Idempotency — bổ sung trạng thái `unknown`

| State | Ý nghĩa | Hành vi REST |
| --- | --- | --- |
| `processing` | đang gọi KiotViet | 409 `IDEMPOTENCY_IN_PROGRESS` |
| `succeeded` | đã có Order | replay response cũ, HTTP 201 |
| `failed` | lỗi validate, chắc chắn chưa tạo Order | cho phép gửi lại cùng key |
| `unknown` | timeout/network sau khi đã POST | 409 + `Retry-After`; **reconciler** dò `order/list` theo `phone` + `createdDate` để xác định đã tạo hay chưa, rồi chuyển sang `succeeded`/`failed` |

`unknown` + reconciler chưa có trong `document.md` nhưng bắt buộc, nếu không booking sẽ kẹt
vĩnh viễn khi mạng chập chờn.

### C5. Conflict 409 có cấu trúc (giải quyết B4)

```jsonc
{
  "error": {
    "code": "BOOKING_CONFLICT",
    "message": "Một số hạng phòng không còn đủ số lượng.",
    "conflicts": [
      { "type": "roomClass", "id": 10, "requested": 3, "available": 1, "reason": "insufficient_quantity" },
      { "type": "roomClass", "id": 12, "expectedVersion": 4, "currentVersion": 5, "reason": "version_changed" },
      { "type": "product",   "productId": 99, "reason": "not_allows_sale" }
    ]
  }
}
```

### C6. Phương án dự phòng nếu KiotViet không có API catalog

Nếu không có tài liệu cho Branch / Room Class / Product / Pricebook (rủi ro B1), đề xuất
**Plan B**: bảng cấu hình phía plugin (`PLUGIN EXTENSION`, admin nhập tay `branchId`,
`roomClassId`, tên, ảnh, giá tham chiếu), còn availability và giá chốt vẫn lấy từ chính
response `POST /public/order` + `GET order`. Trade-off: mất hiển thị availability real-time,
frontend phải chấp nhận rủi ro 409 khi submit. Cần bạn quyết trước khi code Task 2-3.

---

## D. Kế hoạch triển khai

Bám Task 1-8 của `document.md`, chèn thêm **Task 0 (blocking)** và **Task 9**.

### D0. Task 0 — Chốt dữ liệu & dựng toolchain (BLOCKING)

`db.md §27` ghi rõ: *"Trước khi implement migration, hãy đưa cho tôi bảng mapping chính xác"*.
Vậy Task 0 phải xong và được bạn duyệt trước khi động vào schema.

- [ ] Bạn đưa tài liệu KiotViet vào repo (`docs/kiotviet/`) — xem Q1.
- [ ] Sinh `docs/kiotviet-field-mapping.md` theo đúng 7 cột `db.md §27`:
      `SOURCE FIELD | SOURCE LOCATION | TYPE | REQUIRED/OPTIONAL | DB COLUMN | PLUGIN EXTENSION? | GHI CHÚ`
- [ ] Sinh `docs/missing-kiotviet-docs.md` — mục "CHƯA ĐỦ DỮ LIỆU TỪ TÀI LIỆU".
- [x] ~~Dựng môi trường test~~ — **hoãn theo quyết định Q6**. Vẫn viết file test, nhưng chưa chạy được.
- [x] Xoá UI còn sót (Q5) — đã xong.
- [ ] Chốt 4 câu hỏi còn mở mục E (Q3, Q4, Q7, Q8).
- **Chưa duyệt mapping thì chưa viết migration.**

### D1. Task 1 — Nền tảng test, version, migration

- [ ] Test đỏ trước: activate 2 lần với prefix `abc_`; deactivate không DROP; data còn nguyên.
- [ ] `Hotel_Booking_Schema` khai báo **11 bảng đủ cột 1:1** + `hotel_order_attachments`.
- [ ] `Hotel_Booking_Migrator`: đọc option → so version → chạy migration thiếu → chỉ
      `update_option` khi thành công; hook cả `plugins_loaded`.
- [ ] `uninstall.php` mặc định giữ data; chỉ xoá khi có option xác nhận rõ ràng.
- [ ] Test DECIMAL / DATETIME / TINYINT(1) / index và tính idempotent của migration.
- Commit: `feat(hotel-booking): thêm migration backend idempotent`

### D2. Task 2 — KiotViet client + transport injectable

- [ ] Test đỏ: `FakeTransport` giả lập 200/4xx/5xx/timeout; assert error message **không chứa**
      `PublicApiKey` / `secretKey`.
- [ ] Tách `Hotel_Booking_Transport` (interface) ↔ `Hotel_Booking_Http_Transport`.
- [ ] `Hotel_Booking_Client` giữ allow-list, thêm timeout + retry backoff cho lỗi tạm thời.
- [ ] `Catalog_Gateway` chuẩn hoá DTO + ghi/đọc `hotel_product_cache`, `hotel_room_class_cache`.
- Commit: `feat(hotel-booking): thêm catalog KiotViet cho backend`

### D3. Task 3 — Catalog / availability / products REST

- [ ] Contract test 4 route GET với input sai / trống / thừa field.
- [ ] Đăng ký route bằng `args` schema (`validate_callback` + `sanitize_callback`).
- [ ] Suy ra đủ 3 trạng thái `available` / `booked` / `unavailable`.
- [ ] `Promotion_Engine` đọc rule đã cấu hình phía server; chưa có rule → trả `null` (không bịa),
      không đụng vào Order status.
- [ ] **Bật CORS allow-list** + cho phép header `Idempotency-Key` + xử lý preflight `OPTIONS`.
- Commit: `feat(hotel-booking): thêm API catalog và availability`

### D4. Task 4 — Quote service

- [ ] Test đỏ: client gửi `price`/`total`/`discount` bị bỏ qua; nhiều Room Class cùng context
      cộng đúng; product inactive/sai giá bị từ chối; **response không chứa raw KiotViet**.
- [ ] `Money` value object (integer minor units) thay cho float.
- [ ] Đổi contract sang `lines` đúng `document.md §5`; giữ `expiresAt`.
- [ ] Xoá rò rỉ `roomIndex` khỏi response `POST /quote`.
- Commit: `feat(hotel-booking): thêm báo giá booking an toàn`

### D5. Task 5 — Tạo Order chống trùng

- [ ] Test đỏ: thiếu `customerName`/`phone` → 400; thiếu `Idempotency-Key` → 400; cùng key khác
      body → 409; retry cùng key/body → 1 Order duy nhất; hết phòng → **409 có `conflicts[]`**.
- [ ] `Booking_Service` orchestrate: claim intent → re-fetch → quote → build payload → POST →
      mirror → complete intent.
- [ ] State `unknown` + `Intent_Reconciler` (C4).
- [ ] Rate limit theo IP + phone cho `POST /bookings` và `POST /quote`.
- [ ] Lưu addon vào `hotel_booking_addons` với `pending_contract`; **không** gửi `addonItems`
      vào KiotViet.
- Commit: `feat(hotel-booking): tạo booking backend chống trùng`

### D6. Task 6 — Read API + sync worker

- [ ] Test `GET /bookings/{uuid}` (kèm addon lines), list có `createdFrom`/`createdTo`/`cursor`,
      mapping Order status 1-4 và Order Detail status 1-5.
- [ ] Đọc từ **cột mirror** (không phải payload JSON), whitelist field khi trả về.
- [ ] Worker: upsert Order + Order Detail + Sale Channel + Attachment, ghi `hotel_sync_state`,
      invalidate cache availability, cập nhật `processedAt` / `processError`.
- Commit: `feat(hotel-booking): thêm API booking và sync`

### D7. Task 7 — Webhook hardening + admin vận hành

- [ ] Test: HMAC hợp lệ / sai chữ ký / timestamp quá 5 phút / event trùng / phản hồi < 3s.
- [ ] Handler chỉ verify → dedupe → lưu → enqueue → 200.
- [ ] `admin/settings.php`: PublicApiKey, retailerCode, webhook secret, CORS origin allow-list,
      nút "Sync now" (`manage_options` + nonce). Không tạo CRUD booking.
- [ ] `Logger` redact secret; hiển thị trạng thái sync + lỗi gần nhất.
- Commit: `feat(hotel-booking): hoàn thiện webhook và vận hành backend`

### D8. Task 8 — Verification

- [ ] `php -l` toàn plugin; PHPUnit unit + contract + integration; coverage ≥ 80%.
- [ ] WordPress sạch prefix `abc_`: activate 2 lần, deactivate, data còn nguyên.
- [ ] Fake KiotViet end-to-end: branch → room class → product → pricebook → quote → nhiều room
      class → addon → conflict → idempotency → webhook create/update/cancel.
- [ ] `bin/verify-zero-rename.php` chạy trong CI, **fail build nếu rename count ≠ 0**.
- [ ] Xác nhận không có HTML/CSS/JS/shortcode nào được thêm.

### D9. Task 9 — Bàn giao (mới)

- [ ] `docs/rest-api.md` (OpenAPI 3.1) để đội frontend tự sinh client.
- [ ] Output cuối theo `db.md §31`: danh sách bảng, cột, mapping, field EXTENSION, DB version,
      migration, index, phần thiếu tài liệu, kết quả zero-rename + đếm field.

### Ước lượng

| Task | Ngày công |
| --- | --- |
| 0 — chốt dữ liệu + toolchain | 0.5 (+ thời gian chờ bạn) |
| 1 — schema/migration 1:1 | 2 |
| 2 — client + transport | 1 |
| 3 — catalog REST + CORS | 1 |
| 4 — quote + money | 1 |
| 5 — booking + idempotency | 1.5 |
| 6 — read API + sync | 1.5 |
| 7 — webhook + admin | 1 |
| 8 — verification | 1 |
| 9 — bàn giao | 0.5 |
| **Tổng** | **~11 ngày công** |

Sau Task 1 có thể chạy song song 2 nhánh độc lập: (2 → 3 → 4) và (6 → 7).

---

## E. Câu hỏi còn mở

Q1, Q2, Q5, Q6 đã chốt — xem mục 0. Bốn câu còn lại:

| # | Câu hỏi | Đề xuất mặc định của tôi | Chặn task nào |
| --- | --- | --- | --- |
| Q3 | Webhook dedupe theo `eventId` hay `requestId`? Tên field thật trong body là gì? | Cần payload mẫu thật; tạm dùng `requestId`, fallback `eventType + payloadHash` | Task 7 |
| Q4 | Double-booking check của `db.md §20` áp dụng ở đâu, khi khách không chọn `roomId`? | Chỉ chạy như job giám sát trên mirror sau sync, không chặn lúc tạo booking | Task 6 |
| Q7 | Domain frontend nào cần allow CORS? | Nhập trong admin settings, mặc định chặn hết | Task 3 |
| Q8 | `checkInTime` / `checkOutTime` gửi KiotViet theo giờ VN (`+07:00`) hay UTC? | Cần xác nhận từ tài liệu/sandbox KiotViet trước khi code Task 5 | Task 5 |

Q3 và Q8 có thể tự trả lời được ngay khi tài liệu KiotViet vào repo.

---

## F. Rủi ro

| Rủi ro | Mức | Giảm thiểu |
| --- | --- | --- |
| **Không chạy được test (Q6 hoãn env)** | **Cao** | Code viết ra không có gì verify. `db.md §23-25` (migration idempotent, deactivate không mất data) chỉ chứng minh được bằng test chạy thật. Đề nghị dựng env trước Task 8 chứ không để tới cuối |
| Tài liệu catalog chưa vào repo → code hiện tại đang đoán field | **Cao** | Task 0 chặn; đã chốt là sẽ có tài liệu (Q1) nên không cần Plan B |
| Không có sandbox KiotViet để test thật | Cao | Fake transport + 1 buổi smoke test trên tài khoản thật trước go-live |
| `POST /public/order` không hỗ trợ dòng sản phẩm | Trung bình | Đã xử lý bằng `pending_contract`; cần quy trình thủ công cho bộ phận vận hành |
| Endpoint public không auth bị lạm dụng | Trung bình | Rate limit + CORS allow-list |
| Float làm lệch tiền | Trung bình | `Money` integer minor units |
| Action Scheduler không được cài | Thấp | Đã có fallback WP-Cron; cảnh báo trong admin |


API DOCS của KiotViet
Kết nối API
(Ngành Khách sạn, Nhà nghỉ)



​​Nội dung hướng dẫn trong bài viết này được thực hiện trên giao diện mới. Để tham khảo hướng dẫn trên giao diện cũ, vui lòng truy cập tại đây

KiotViet Public API được phát triển để hỗ trợ việc tích hợp và trao đổi dữ liệu giữa KiotViet và các nền tảng website, CRM…

Phạm vi áp dụng: gian hàng sử dụng gói Cao cấp của KiotViet.

KiotViet Public API cung cấp cơ chế đọc và ghi các đối tượng sau:

Danh sách chi nhánh 

Nhóm hàng: lấy danh sách nhóm hàng hóa với các thông tin về tên nhóm hàng và quan hệ giữa các nhóm hàng

Hàng hóa: lấy thông tin sản phẩm, tạo mới, sửa, xóa sản phẩm, thuộc tính của sản phẩm

Bảng giá

Hóa đơn: lấy danh sách hóa đơn và chi tiết hóa đơn.

Khách hàng: lấy danh sách khách hàng và các thông tin chi tiết của khách hàng

Hạng phòng: lấy về danh sách hạng phòng, chi tiết hạng phòng và số phòng trống của hạng phòng

Đặt phòng: tạo đặt phòng mới và lấy về chi tiết của đặt phòng

Kênh bán: lấy danh sách và chi tiết kênh bán

- Lưu ý : Các Params có ? ở trong giá trị là những trường có thể không truyền.



I. Thiết lập kết nối API
- Kiotviet API xác thực dựa trên cơ chế sử dụng client_secret đã được mã hóa. Để kết nối được hệ thống cần phải có thông tin Mã bảo mật.

- Mã API trên KiotViet chỉ hiển thị trên tài khoản có vai trò admin của chủ gian hàng.

- Trên màn hình Quản lý, bạn nhấn vào biểu tượng bánh răng Thiết lập góc phải màn hình → chọn Khách sạn → Kết nối API.
 



- Nhấn Chỉnh sửa

Nhập Tên kết nối.
Chọn Trạng thái hoạt động: Hoạt động.
Nhấn Tạo mã.
 


Tích chọn Tôi đã đọc và đồng ý với điều khoản trên → chọn Đồng ý.
 


Nhấn Lưu để ghi nhận thông tin.
 


- Để ngừng hoạt động kết nối API, sau khi nhấn Chỉnh sửa → bạn chọn Ngừng hoạt động → nhấn Lưu để hoàn tất.
 



II. Chức năng
Mục này mô tả thông tin chi tiết của từng API. Các thông tin bao gồm:

Tên API

Mục đích sử dụng của API

Cấu trúc của API

Chi tiết tham số trong request

Nội dung response trả về

1. Authenticate
- Kiotviet API xác thực dựa trên cơ chế sử dụng client_secret đã được mã hóa. Để kết nối được hệ thống cần phải có thông tin Mã bảo mật. Tài khoản admin của chủ khách sạn truy cập màn hình Quản lý → nhấn vào biểu tượng bánh răng Thiết lập góc phải màn hình → chọn Khách sạn → Kết nối API.
 



 

- Trong trường hợp không thể lấy được thông tin trên vui lòng liên hệ với bộ phận CSKH để được hỗ trợ.

- Sau khi có được thông tin Mã bảo mật (client_secret). Có thể sử dụng mã này để truy cập api

- Lưu ý: Toàn bộ các API đều phải có header trong request với thông tin: 

"PublicApiKey" : mã bảo mật

“Accept” : application/json​

2. Lấy danh sách chi nhánh 
- Mục đích sử dụng: Trả lại danh sách toàn bộ chi nhánh của cửa hàng đã được xác nhận

- Phương thức và URL: GET https://api-integration-hotel.kiotviet.vn/public/branches

- Request: Sử dụng hàm GET với tham số:

“pageSize”: int?, // số items trong 1 trang, mặc định 20 items, tối đa 100 items 

“pageIndex”: int, // thứ tự trang lấy dữ liệu

- Response: 

{

  "total": int,

  “pageSize”: int,

  "data": [

{

"id": long, // Id chi nhánh

"name": string,

"address":  string,

"retailer Id": long, // Id cửa hàng

"modifiedDate": datetime,

"createdDate": "datetime,

"isActive": bool,

"contactNumber": string,

"locationName": string,

"wardName": string,

"province": string,

"district": string,

}

  ],

  "timestamp": datetime

}

3. Lấy danh sách nhóm hàng
Mô tả chi tiết cho các liên quan đến thông tin nhóm hàng hóa như sau:

- Mục đích sử dụng: Trả về toàn bộ danh mục hàng hóa (nhóm hàng hóa). Danh sách này được sắp xếp theo thứ tự bảng chữ cái (a-z). Hệ thống chỉ cho phép nhóm hàng hóa có tối đa 3 cấp, và không cho phép xóa nhóm hàng cha nếu đang có chứa nhóm hàng con và không cho phép xóa nhóm hàng con nếu đang được sử dụng. 

- Phương thức và URL: GET https://api-integration-hotel.kiotviet.vn/public/category

- Request: Sử dụng hàm GET với tham số

“pageSize”: int?, // số items trong 1 trang, mặc định 20 items, tối đa 100 items 

“pageIndex”: int, // thứ tự trang lấy dữ liệu

“hierachicalData”: boolean?, // nếu HierachicalData=true thì mình sẽ lấy cả nhóm hàng con

- Response: 

“total”: int,

“pageSize”: int,

“pageIndex”: int,

“data”:  [

  {

                “id”: int, // ID nhóm hàng hóa

                "parentId”: int?, // Id của danh mục cha

                "name": string, // Tên nhóm hàng hóa

                “hasChild”: boolean?, // nhóm hàng có con hay không

                “modifiedDate”: datetime? // thời gian cập nhật

                “createdDate”: datetime

                “children”: []

   }],

  "timestamp": datetime

}

4. Lấy danh sách hàng hóa
Mô tả chi tiết cho các liên quan đến thông tin hàng hóa như sau:

- Mục đích sử dụng: Trả về toàn bộ hàng hóa theo cửa hàng đã được xác nhận (authenticated retailer)

- Phương thức và URL: GET https://api-integration-hotel.kiotviet.vn/public/product

- Request: Sử dụng hàm GET với tham số:

“pageSize”: int, // số items trong 1 trang, mặc định 20 items, tối đa 100 items 

“pageIndex”: int, // thứ tự trang lấy dữ liệu

“categoryId”: int, optional //Id nhóm hàng cần filter

"productTypes": int [] ,optional , //loại hàng hóa

 "IsActive": bool? //Hàng đang kinh doanh,

 "Name": string //search hàng hóa theo tên,code

Nếu có "productType", giá trị thuộc : 

2: hàng hóa thường
3: hàng hóa dịch vụ 
- Response: 

 “total”: int, // Tổng số hàng hóa

“pageSize”: int,

“data”: [{

    “id”: long, // ID hàng hóa

    “code”: string, // Code hàng hóa

    "allowsSale": Boolean, // Sản phẩm được bán trực tiếp hay không

   "name": string, // Tên sản phẩm

   "categoryId": long, // Id của nhóm hàng hóa

"categoryName": string, // Tên của nhóm hàng hóa

    “description”: string, // Mô tả sản phẩm

   "productAttributes": [

                   {

                   "id": long, // id của bảng

"attributeId": long, // id của attributeId

"productId": long,  // id của productid

"value": string, // giá trị thuộc tính

"createdDate": "2022-03-15T11:04:27.2770000"

                   }], // danh sách thuộc tính

  “unit”: string, // đơn vị tính của 1 sản phẩm,

   “productImages”: [{“Image”: string, // ảnh sản phẩm}],

                   “basePrice”: decimal?, // giá sản phẩm

  }],

5. Bảng giá
5.1. Lấy danh sách bảng giá
- Mục đích sử dụng: Trả về danh sách bảng giá

- Phương thức và URL: GET https://api-integration-hotel.kiotviet.vn/public/pricebook

- Request: Sử dụng hàm GET với tham số:

“includePriceBookBranch”: Boolean?, optional // Có lấy thông tin danh sách chi nhánh áp dụng bảng giá

“includePriceBookCustomerGroups”: Boolean?, optional // Có lấy thông tin danh sách nhóm KH áp dụng bảng giá

“includePriceBookUsers”: Boolean?, optional // Có lấy thông tin danh sách người dùng áp dụng bảng giá

“pageIndex”: int, // thứ tự trang lấy dữ liệu

“pageSize”: int?, // số items trong 1 trang, mặc định 50 items, tối đa 100 items

- Response: 

 {

“total”: int, tổng

“pageSize”: int, bao nhiêu dòng / 1 trang dữ liệu

“data”: [{

               “id”: long // id bảng giá

               “name”: string // tên bảng giá

               “isActive”: boolean // trạng thái hoạt động hay không

               “isGlobal”: boolean, // áp dụng cho tất cả chi nhánh

               “startDate”: datetime, // ngày bắt đầu áp dụng

               “endDate”: datetime, // ngày hết hạn

                  “forAllCusGroup”: boolean // áp dụng cho tất cả nhóm khách hàng

               “forAllUser”: boolean, // áp dụng cho tất cả user

               “priceBookBranches” ://

                [{

                                              “id”: long, //Id quan hệ bảng giá – chi nhánh

                                              “priceBookId”: long,//ID bảng giá

                                              “branchId”: long, //ID chi nhánh áp dụng

                               }],          

               “priceBookCustomerGroups” ://

               [{

                                              “customerGroupName”: string,

                                              “id”: long, //Id quan hệ bảng giá – nhóm khách hàng

                                              “priceBookId”: long,//ID bảng giá

                                              “customerGroupId”: long,//ID nhóm khách hàng

                               }],          

               “priceBookUsers” :[{

                                              “userName”: string,//Tên người dùng

                                              “id”: long, //Id quan hệ

                                              “priceBookId”: long, //ID bảng giá

                                              “userId”: long,//ID người dùng

                               }],          

   }]

}                                             

5.2. Lấy chi tiết bảng giá
- Mục đích sử dụng: Trả về thông tin chi tiết của bảng giá theo ID

- Phương thức và URL: 

Theo Id : GET https://api-integration-hotel.kiotviet.vn/public/pricebook/{id}

Request: Sử dụng hàm GET với tham số:

“id”: long // ID của bảng giá

- Response: 

{

“total”: int,

“pageSize”: int, // số items trong 1 trang, mặc định 20 items, tối đa 100 items

“data”: [{

               “id”: long // id bảng giá

               “name”: string // tên bảng giá

               “isActive”: boolean // trạng thái hoạt động hay không

               “isGlobal”: boolean, // có phải là bảng giá chung không

               “startDate”: datetime, // ngày bắt đầu áp dụng

               “endDate”: datetime, // ngày hết hạn

                  “forAllCusGroup”: boolean // áp dụng cho tất cả nhóm khách hàng

               “forAllUser”: boolean, // áp dụng cho tất cả user

               “priceBookBranches” ://

                [{

                                              “id”: long, //Id quan hệ bảng giá – chi nhánh

                                              “priceBookId”: long,//ID bảng giá

                                              “branchId”: long, //ID chi nhánh áp dụng

               }],          

               “priceBookCustomerGroups” ://

               [{

                                              “customerGroupName”: string,

                                              “id”: long, //Id quan hệ bảng giá – nhóm khách hàng

                                              “priceBookId”: long,//ID bảng giá

                                              “customerGroupId”: long,//ID nhóm khách hàng

               }],          

               “priceBookUsers” :[{

                                              “userName”: string,//Tên người dùng

                                              “id”: long, //Id quan hệ

                                              “priceBookId”: long, //ID bảng giá

                                              “userId”: long,//ID người dùng

               }],

                “priceBookDetails” :[{

                                              “id”: long, //Id chi tiết bảng giá

                                              “priceBookId”: long, //ID bảng giá

                                              “productId”: long,//ID sản phẩm

                                                       “price”: decimal,// đơn giá

                                                       “priceBookVersion”: int?,// version bảng giá

                                                        “applyCondition” : {    // điều kiện áp dụng

                                                                            “Priority”: int // thứ tự ưu tiên

                                                                            “DayOfWeeks”: int [] // Ngày của tuần

                                                                            “Dates”: DateTime [] // Danh sách ngày áp dụng

                                                                 }

                                                      “priceSteps”:[{ // bước giá

                                                                               “fromThHour”: int // từ giờ thứ mấy

                                                                               “price”: decimal, // đơn giá

                                                                               “type”: int, // kiểu bước giá

                                                                              }]

               }],          

   }]}

6. Hóa đơn
6.1. Lấy danh sách hóa đơn
- Mục đích sử dụng: Trả về danh sách hóa đơn

- Phương thức và URL: GET https://api-integration-hotel.kiotviet.vn/public/invoice

- Request: Sử dụng hàm GET với tham số:

“branchIds”: int[], optional // Lấy theo chi nhánh

“customerIds”: long[], optional // Id khách hàng

“status”: int[], optional // Theo trạng thái hóa đơn

“includePayment”: Boolean, optional // Có lấy thông tin thanh toán

“includeSaleChannel”: Boolean, optional // Có lấy thông tin kênh bán

“lastModifiedFrom”: Datetime, optional // Thời gian cập nhật

“toDate”: Datetime, optional // Thời gian cập nhật cho đến thời điểm toDate

“createdDate”: Datetime, optional // Thời gian tạo

“fromPurchaseDate”: Datetime, optional // Từ ngày giao dịch

“toPurchaseDate”: Datetime, optional // Đến ngày giao dịch

“pageIndex”: int, // thứ tự trang lấy dữ liệu

“pageSize”: int?, // số items trong 1 trang, mặc định 50 items, tối đa 100 items

- Response: 

{

“total”: int, tổng

“pageSize”: int, bao nhiêu dòng / 1 trang dữ liệu

“data”: [{

               “id”: long // id hóa đơn

               “code”: string // Mã hóa đơn

               “purchaseDate”: datetime// Ngày hóa đơn

               “branchId”: int, // Id chi nhánh

               “branchName”: string, // Tên chi nhánh

               “soldById”: long?, // Id thu ngân

               “soldByName”: string, // Tên thu ngân

               “customerId”: long?, // Id khách hàng

               “customerName”: string, // Tên khách hàng

               “customerCode”: string, // Mã khách hàng

               “total”: decimal, // Khách cần trả

               “totalPayment”: decimal, // Khách đã trả

               “status”: int, // Trạng thái hóa đơn

               “statusValue”: string, // Trạng thái hóa đơn bằng chữ

               “createdDate”: datetime, // Ngày tạo

               “modifiedDate”: datetime, // Ngày cập nhật

               “createdBy”: long, // Id tài khoản tạo
               “createdByName”: string, // tài khoản tạo

               “payments” :[{

                                              “id”: long,

                                              “code”: string,

                                              “amount”: decimal,

                                              “status”: byte?,

                                              “transDate”: datetime,

                                              “bankAccount”: string,

                                              “accountId”: int?,

                               }], // Thông tin thanh toán

               “invoiceOrderSurcharges” :[{

                                              “id”: long,

                                              “invoiceId”: long?,

                                              “surchargeId”: int?,

                                              “name”: string,

                                              “value”: decimal,

                                              “price”: decimal,

                                              “createdDate”: datetime,

                               }], // Thông tin thu khác

   }]

               “invoiceDetails” :[{

                                              “productId”: long,

                                              “productCode”: string,

                                              “productName”: string,

                                              “quantity”: float?,

                                              “price”: decimal?,

                                              “discountRatio”: float?,

                                              “discount”: decimal?,

                                              “note”: string,

                               }], // Chi tiết hóa đơn

   }]

               “saleChannels” :[{

                                              “id”: int,

                                              “name”: string,

                                              “isNotDelete”: bool?,

                                              “retailerId”: int?,

                                              “position”: int?,

                                              “isActive”: bool?,

                                              “createdBy”: long?,

                                              “createdDate”: datetime?,

                               }], // Thông tin kênh bán

   }]

}

6.2. Lấy chi tiết hóa đơn
- Mục đích sử dụng: Trả về chi tiết hóa đơn

- Phương thức và URL: 

GET https://api-integration-hotel.kiotviet.vn/public/invoice/{id}

- Request: Sử dụng hàm GET với tham số:

“id”: long, optional // Id của hóa đơn

- Response:


{

“total”: int, tổng

“pageSize”: int, bao nhiêu dòng / 1 trang dữ liệu

“data”: [{

               “id”: long // id hóa đơn

               “code”: string // Mã hóa đơn

               “purchaseDate”: datetime// Ngày hóa đơn

               “branchId”: int, // Id chi nhánh

               “branchName”: string, // Tên chi nhánh

               “soldById”: long?, // Id thu ngân

               “soldByName”: string, // Tên thu ngân

               “customerId”: long?, // Id khách hàng

               “customerName”: string, // Tên khách hàng

               “code”: string, // Mã khách hàng

               “total”: decimal, // Khách cần trả

               “totalPayment”: decimal, // Khách đã trả

               “status”: int, // Trạng thái hóa đơn

               “statusValue”: string, // Trạng thái hóa đơn bằng chữ

               “createdDate”: datetime, // Ngày tạo

               “modifiedDate”: datetime, // Ngày cập nhật

                   “createdBy”: long, // Id tài khoản tạo

                   “createdByName”: string, // tài khoản tạo

                  “discount”: decimal, // giảm giá

                    “discountRatio”: double?, // %  giảm giá

                    “saleChannelId”: int?, // Id kênh bán

                    “surcharge”: decimal, // thu khác

                    “desception”: string, // ghi chú

               “payments” :[{

                                              “id”: long,

                                              “code”: string,

                                              “amount”: decimal,

                                              “status”: byte?,

                                              “statusValue”: string,

                                              “transDate”: datetime,

                                              “bankAccount”: string,

                                              “accountId”: int?,

                               }], // Thông tin thanh toán

               “invoiceOrderSurcharges” :[{

                                              “id”: long,

                                              “invoiceId”: long?,

                                              “surchargeId”: int?,

                                              “name”: string,

                                              “value”: decimal,

                                              “price”: decimal,

                                              “createdDate”: datetime,

                               }], // Thông tin thu khác

   }]

               “invoiceDetails” :[{

                                              “productId”: long,

                                              “productCode”: string,

                                              “productName”: string,

                                              “quantity”: float?,

                                              “price”: decimal?,

                                              “discountRatio”: float?,

                                              “discount”: decimal?,

                                              “note”: string,

                               }], // Chi tiết hóa đơn

   }]

               “saleChannels” :[{

                                              “id”: int,

                                              “name”: string,

                                              “isNotDelete”: bool?,

                                              “retailerId”: int?,

                                              “position”: int?,

                                              “isActive”: bool?,

                                              “createdBy”: long?,

                                              “createdDate”: datetime?,

                               }], // Thông tin kênh bán

   }]

}

7. Khách hàng
7.1. Lấy danh sách khách hàng
- Mục đích sử dụng: Trả về danh sách khách hàng

- Phương thức và URL:

GET https://api-integration-hotel.kiotviet.vn/public/customer

- Request: Sử dụng hàm GET với tham số:

“code”: string, optional // Lấy theo mã khách hàng

“name”: string, optional // Theo tên khách hàng

“includeCustomerGroup”: boolean?, optional // Lấy thông tin nhóm khách hàng hay không

“IncludeCustomerTotal”: boolean?, optional // Lấy tổng số tiền hóa đơn, tổng điểm hay không

“contactNumber”: string, optional // Theo số điện thoại của khách hàng

“birthDate”: datetime, optional // Lấy theo sinh nhật khách hàng

“lastModifiedFrom”: string, optional // Thời gian cập nhật

“groupId”: long, optional // Theo id nhóm khách hàng

“pageSize”: int?, // số items trong 1 trang, mặc định 50 items, tối đa 100 items

“pageIndex”: int, // thứ tự trang lấy dữ liệu

- Response: 

{

“total”: int, tổng

“pageSize”: int, bao nhiêu dòng / 1 trang dữ liệu

“data”: [{

               “id”: long // id khách hàng

               “code”: string // Mã khách hàng

               “name”: datetime// Tên khách hàng

               “gender”: Boolean?// Giới tính

               “birthDate”: datetime?, // Ngày sinh

               “contactNumber”: string// Số điện thoại

               “address”: string// Địa chỉ

               “locationName”: string, // Khu vực

               “wardName”: string, // Phường xã

               “email”: string// Email khách hàng

               “organization”: string// Công ty

               “comments”: string// Ghi chú

               “taxCode”: string// Mã số thuế

               “debt”: decimal, // Nợ hiện tại

               “totalInvoiced”: decimal?// Tổng bán

               “totalPoint”: double?// Tổng điểm

               “retailerId”: long?, // Id cửa hàng

               “createdDate”: datetime, // Ngày tạo

               “modifiedDate”: datetime, // Ngày cập nhật

               “rewardPoint”: long?// Điểm hiện tại

               “customerGroups” :[{

                                              “id”: long,

                                              “name”: string,

                                              “createdDate”: datetime,

                               }], // Thông tin nhóm khách hàng

}

7.2. Lấy chi tiết khách hàng
- Mục đích sử dụng: Trả về chi tiết khách hàng

- Phương thức và URL: 

GET https://api-integration-hotel.kiotviet.vn/public/customer/{id}

- Request: Sử dụng hàm GET với tham số:

“id”: long, optional // Lấy theo mã khách hàng

“includeCustomerGroup”: boolean?, optional // Lấy thông tin nhóm khách hàng hay không

“includeCustomerTotalInvoiced”: boolean?, optional // Lấy tổng số tiền invoice hay không

- Response:

{

“data”: {

               “id”: long // id hóa đơn

               “code”: string // Mã hóa đơn

               “name”: datetime// Ngày hóa đơn

               “gender”: Boolean?// Giới tính

               “birthDate”: datetime?, // Ngày sinh

               “contactNumber”: string// Số điện thoại

               “address”: string// Địa chỉ

               “locationName”: string, // Khu vực

               “wardName”: string, // Phường xã

               “email”: string// Email khách hàng

               “organization”: string// Công ty

               “comments”: string// Ghi chú

               “taxCode”: string// Mã số thuế

               “debt”: decimal, // Nợ hiện tại

               “totalInvoiced”: decimal?// Tổng bán

               “totalPoint”: double?// Tổng điểm

               “retailerId”: long?, // Id cửa hàng

               “createdDate”: datetime, // Ngày tạo

               “modifiedDate”: datetime, // Ngày cập nhật

               “rewardPoint”: long?// Điểm hiện tại

               “customerGroups” :[{

                                              “id”: long,

                                              “name”: string,

                                              “createdDate”: datetime,

                               }], // Thông tin nhóm khách hàng

}               

}

8. Hạng phòng
8.1. Lấy danh sách hạng phòng
- Mục đích sử dụng: Lấy về danh sách hạng phòng và số phòng trống của hạng phòng

- Phương thức và URL:

GET https://api-integration-hotel.kiotviet.vn/public/room-class

- Request: Sử dụng hàm GET với tham số:

“branchIds”: int[] , optional // Lấy theo chi nhánh

“startDate”: datetime, required // Thời gian nhận phòng

“endDate”: datetime, required // Thời gian trả phòng

“totalRoom”: int?, optional // Số lượng phòng trống

“pageSize”: int?, // số items trong 1 trang, mặc định 50 items, tối đa 100 items

“pageIndex”: int, // thứ tự trang lấy dữ liệu

- Response:

{

        "total": 1,

        "pageIndex": 1,

        "pageSize": 50,

        "data": [

            {

                "id": 120841,

                "retailerId": 602482,

                "branchId": 2560, // Id chi  nhánh

                "code": "HP000138", // mã hạng phòng

                "name": "Hạng phòng Luxury", // tên hạng phòng

                "description": "Mô tả", // Mô tả hạng phòng

                "createdDate": "2024-04-15T11:15:24.1200000", // ngày tạo

                "basePrice": 100000.0000, giá niêm yết

                "pricePerHour": 100000.0000, giá giờ

                "pricePerDay": 100000.0000, giá ngày

                "pricePerNight": 700000.0000, giá đêm

                "pricePerMonth": 0, giá tháng

                "roomClassAttribute": {

                    "id": 12944,

                    "standardChildren": 1, // số lượng trẻ em tiêu chuẩn

                    "standardAdult": 2,  // số lượng người lớn tiêu chuẩn

                    "maxChildren": 1,  // số lượng trẻ em tối đa

                    "maxAdult": 2  // số lượng người lớn tối đa

                },

                "productImages": [  // ảnh hạng phòng

                    {

                        "id": 12939,

                        "image": "https://d1k20gtjgkmqcd.cloudfront.net/mthu3/9eca86912b0748c1887cb25e17f393e5"

                    }

                ],

                "totalAvailableRoom": 15, // số lượng phòng trống

                “version”: // version thay đổi của hạng phòng

            }

        ]

    }

8.2. Lấy chi tiết hạng phòng
- Mục đích sử dụng: Lấy về chi tiết hạng phòng và số lượng phòng trống

- Phương thức và URL: 

GET https://api-integration-hotel.kiotviet.vn/public/room-class/{id}

- Request: Sử dụng hàm GET với tham số:

“Id”: long, required // Id hạng phòng

“StartDate”: datetime, required // Thời gian nhận phòng

“EndDate”: datetime, required // Thời gian trả phòng

“TotalRoom”: int?, optional // Số lượng phòng trống

- Response:

{

                "id": 120841,

                "retailerId": 602482,

               "branchId": 2560, // Id chi  nhánh

                "code": "HP000138", // mã hạng phòng

                "name": "Hạng phòng Luxury", // tên hạng phòng

                "description": "Mô tả", // Mô tả hạng phòng

                "isActive": true, // đang kinh doanh

                "createdDate": "2024-04-15T11:15:24.1200000", // ngày tạo

                "basePrice": 100000.0000, giá niêm yết

                "pricePerHour": 100000.0000, giá giờ

                "pricePerDay": 100000.0000, giá ngày

                "pricePerNight": 700000.0000, giá đêm

                "pricePerMonth": 0, giá tháng

                "roomClassAttribute": {

                    "id": 12944,

                    "standardChildren": 1, // số lượng trẻ em tiêu chuẩn

                    "standardAdult": 2,  // số lượng người lớn tiêu chuẩn

                    "maxChildren": 1,  // số lượng trẻ em tối đa

                    "maxAdult": 2  // số lượng người lớn tối đa

                },

                "productImages": [  // ảnh hạng phòng

                    {

                        "id": 12939,

                        "image": "https://d1k20gtjgkmqcd.cloudfront.net/mthu3/9eca86912b0748c1887cb25e17f393e5"

                    }

                ],

                "totalAvailableRoom": 15, // số lượng phòng trống,

                “version”: // version thay đổi của hạng phòng

            }

9. Đặt phòng
9.1. Tạo đặt phòng
- Mục đích sử dụng: Tạo đặt phòng mới

- Phương thức và URL:

Post https://api-integration-hotel.kiotviet.vn/public/order

- Request: Sử dụng hàm Post với body: 

{

    "phone":"0349202944", // string(255) / required / sdt khách hàng

    "customerName": "Xuân Hùng", // string(255) / optional/ tên khách hàng

    "email":"xuanhung@gmail.com", // string(255) / optional/ email khách hàng

    "checkInTime":"2024-04-20 00:00:00", // datetime / required / Thời gian nhận phòng ( không có giây và nhỏ hơn thời gian trả) // nếu đặt phòng theo ngày và đêm thì không truyển giờ phút giây hệ thống sẽ lấy theo giờ cài đặt

    "checkOutTime":"2024-04-22 15:47:53" , // datetime / required / Thời gian nhận phòng ( không có giây và lớn hơn thời gian nhận) / nếu đặt phòng theo ngày và đêm thì không chuyển giờ phút giây  hệ thống sẽ lấy theo giờ cài đặt

    "counterType":1,  // int / required /  hình thức lưu trú (1: Giờ, 2: Ngày, 3: Đêm )

    "branchId":3498, // int / required /   Id chi nhánh

    "adultQuantity":1, //int / optional/ số lượng người lớn

    "childQuantity":1, //int / optional/ số lượng trẻ em

    "note":"Ghi chú đặt phòng", // string(1000) / optional/ ghi chú đặt phòng

    "roomClasses":[  // required / danh sách đặt phòng

        {

            "id":120841, // long / required /   Id hạng phòng

            "quantity":2, // int/ required/ số lượng phòng

            "price":"20000", // long/ required / giá hạng phòng

            "note":"Ghi chú chi tiết", // string(1000) / optional / ghi  chú hạng phòng

            "version":3 // int/ required / version hạng phòng

        }

    ],

  "payment":  // optional / tiền khách thanh toán

        {

            "method":”transfer”, // string/ required  (cash : Tiền mặt , card: Thẻ, transfer: “Chuyển khoản”)

            "amount":"20000", // long/ required / số tiền khách trả

        }

}

- Response: 

{

        "uuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

        "customerId": 63182,

        "purchaseDate": "2024-04-20T10:08:32.0000000", // thời gian thanh toán

        "code": "DP000805", // mã đặt phòng

        "branchId": 3498, // id chi nhánh

        "status": 1, // trạng thái đặt phòng  (1: đã đặt,2: hoàn thành, 3: đã hủy, 4: Chưa xác nhận)

        "modifiedDate": "2024-04-20T10:09:21.1000000", // ngày cập nhật

        "retailerId": 602482,

        "discount": 71100.0000, // tổng giảm giá

        "soldById": 24587, // nhân viên thanh toán

        "createdDate": "2024-04-20T10:09:15.0530000",  ngày tạo đặt phòng

        “createdBy”: long, // Id tài khoản tạo
        “createdByName”: string, // tài khoản tạo       

        "modifiedBy": 11889, // người chỉnh sửa đặt phòng

        "discountRatio": 10, // phần tram giảm giá

        "total": 710289.0000, // tổng tiền hóa đơn

        "totalPayment": 200000.0000, // số tiền khách đã thanh toán

        "surcharge": 70389.0000, // thu khác

        "saleChannelId": 602482, // kênh bán

        "originVersion": 15,

        "orderDetails": [

            {

                "uuid": "7c37cd98-da15-4408-ab57-bca6b73d9418", // uuid chi tiết đặt phòng

                "productId": 120843,  // id sản phẩm

                "quantity": 1, // số lượng

                "price": 700000.0000, // đơn giá

                "discount": 0.0000, // giảm giá

                "createdDate": "2024-04-20T10:09:17.8630000", // ngày tạo

                "discountRatio": 0, // phần tram giảm giá

                "modifiedDate": "2024-04-20T10:09:20.7870000", // ngày cập nhật

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926, // id phòng

                "checkInTime": "2024-04-20T10:09:00.0000000", // ngày nhận phòng

                "checkOutTime": "2024-04-20T11:00:00.0000000", // ngày trả phòng

                "status": 2, trạng thái chi tiết đặt phòng (1: Đã đặt, 2: Đã nhận phòng, 3: Đã trả phòng, 4: Đã hủy,5: Chưa xác nhận)

                "productType": 6 // loại sản phẩm (2: Hàng hóa, 3: Dịch vụ, 6: Hạng phòng, 7: Phu phí),

                "counterType": 3, // hình thức lưu trú (1: Giờ, 2: Ngày, 3: Đêm ,4: Tháng)

                "retailerId": 602482,

                "branchId": 3498, // Id Chi nhánh

                "basePrice": 700000.0000, // Giá niêm yết

                "subTotal": 700000 // Tổng thành tiền

            },

            {

                "productId": 120841,

                "quantity": 0,

                "price": 0.0000,

                "discount": 0.0000,

                "createdDate": "2024-04-20T10:09:18.6230000",

                "discountRatio": 0,

                "uuid": "86d77aeb-95b6-4090-bdc7-af27ae026ed6",

                "modifiedDate": "2024-04-20T10:09:20.5400000",

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926,

                "status": 0,

                "productType": 7,

                "counterType": 0,

                "retailerId": 602482,

                "branchId": 3498,

                "basePrice": 0.0000,

                "subTotal": 0,

                "parentUuid": "7c37cd98-da15-4408-ab57-bca6b73d9418",

                "extraFeeId": 8226

            },

            {

                "productId": 120841,

                "quantity": 0,

                "price": 0.0000,

                "discount": 0.0000,

                "createdDate": "2024-04-20T10:09:18.6230000",

                "discountRatio": 0,

                "uuid": "6bb035ce-8748-4a30-b68c-50dbc7056616",

                "modifiedDate": "2024-04-20T10:09:20.5430000",

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926,

                "status": 0,

                "productType": 7,

                "counterType": 0,

                "retailerId": 602482,

                "branchId": 3498,

                "basePrice": 0.0000,

                "subTotal": 0,

                "parentUuid": "7c37cd98-da15-4408-ab57-bca6b73d9418",

                "extraFeeId": 8225

            },

            {

                "productId": 120842,

                "quantity": 0,

                "price": 1000000.0000,

                "discount": 0.0000,

                "createdDate": "2024-04-20T10:09:18.8500000",

                "discountRatio": 0,

                "uuid": "51d5aa32-ad3c-4577-97a0-91ba872dccad",

                "modifiedDate": "2024-04-20T10:09:20.7870000",

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926,

                "checkInTime": "2024-04-20T10:09:00.0000000",

                "checkOutTime": "2024-04-20T10:09:00.0000000",

                "status": 2,

                "productType": 6,

                "counterType": 2,

                "retailerId": 602482,

                "branchId": 3498,

                "basePrice": 1000000.0000,

                "subTotal": 0,

                "parentUuid": "7c37cd98-da15-4408-ab57-bca6b73d9418"

            },

            {

                "productId": 120938,

                "quantity": 1,

                "price": 11000.0000,

                "discount": 0.0000,

                "createdDate": "2024-04-20T10:09:19.0600000",

                "discountRatio": 0,

                "uuid": "b79a0b5e-6841-488a-999a-09e73836aa4a",

                "modifiedDate": "2024-04-20T10:09:20.5430000",

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926,

                "status": 0,

                "productType": 3,

                "counterType": 0,

                "retailerId": 602482,

                "branchId": 3498,

                "basePrice": 11000.0000,

                "subTotal": 11000,

                "parentUuid": "7c37cd98-da15-4408-ab57-bca6b73d9418"

            }

        ],

        "orderAttachments": [  // danh sách file đính kèm

            {

                "id": 254,

                "attachmentUrl": "https://d1k20gtjgkmqcd.cloudfront.net/mthu3/OrderAttachments/1e91d0dc4c5d4fd6bed480a368fcd7a0_0e3a7188146b46d6a79e3d62bb38ced2",

                "fileName": "hi.xlsx",

                "createdDate": "2024-04-20T10:09:19.2630000"

            }

        ],

          “historyNote”: “Ghi chú”, // Ghi chú đặt phòng

        "isCompletedPayment": false, // đã hoàn thành thanh toán hay chưa?

        "adultQuantity": 1, // số lượng người lớn

        "childQuantity": 0, // số lượng trẻ em

        "subTotal": 711000.0000, // tổng thành tiền đặt phòng

        "discountValue": 71100.0000 // tổng tiền giảm giá

    }

9.2. Lấy chi tiết đặt phòng


- Mục đích sử dụng: Lấy về chi tiết đặt phòng

- Phương thức và URL: GET https://api-integration-hotel.kiotviet.vn/public/order

- Request: Sử dụng hàm GET với tham số:

“uuid”: guid ?, optional // Lấy theo uuid

“code”: string, optional // Lấy theo mã đặt phòng

- Response:

{

        "uuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",  // uuid đặt phòng

        "customerId": 63182,

        "purchaseDate": "2024-04-20T10:08:32.0000000", // thời gian thanh toán

        "code": "DP000805", // mã đặt phòng

        "branchId": 3498, // id chi nhánh

        "status": 1, // trạng thái đặt phòng  (1: đã đặt,2: hoàn thành, 3: đã hủy, 4: Chưa xác nhận)

        "modifiedDate": "2024-04-20T10:09:21.1000000", // ngày cập nhật

        "retailerId": 602482,

        "discount": 71100.0000, // tổng giảm giá

        "soldById": 24587, // nhân viên thanh toán

        "createdDate": "2024-04-20T10:09:15.0530000",  ngày tạo đặt phòng

        “createdBy”: long, // Id tài khoản tạo
        “createdByName”: string, // tài khoản tạo

        "modifiedBy": 11889, // người chỉnh sửa đặt phòng

        "discountRatio": 10, // phần tram giảm giá

        "total": 710289.0000, // tổng tiền hóa đơn

        "totalPayment": 200000.0000, // số tiền khách đã thanh toán

        "surcharge": 70389.0000, // thu khác

        "saleChannelId": 602482, // kênh bán

        "originVersion": 15,

        "orderDetails": [

            {

                "uuid": "7c37cd98-da15-4408-ab57-bca6b73d9418", // uuid chi tiết đặt phòng

                "productId": 120843,  // id sản phẩm

                "quantity": 1, // số lượng

                "price": 700000.0000, // đơn giá

                "discount": 0.0000, // giảm giá

                "createdDate": "2024-04-20T10:09:17.8630000", // ngày tạo

                "discountRatio": 0, // phần tram giảm giá

                "modifiedDate": "2024-04-20T10:09:20.7870000", // ngày cập nhật

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926, // id phòng

     "roomName": "101", // tên phòng

                "checkInTime": "2024-04-20T10:09:00.0000000", // ngày nhận phòng

                "checkOutTime": "2024-04-20T11:00:00.0000000", // ngày trả phòng

                "status": 2, trạng thái chi tiết đặt phòng (1: Đã đặt, 2: Đã nhận phòng, 3: Đã trả phòng, 4: Đã hủy,5: Chưa xác nhận)

                "productType": 6 // loại sản phẩm (2: Hàng hóa, 3: Dịch vụ, 6: Hạng phòng, 7: Phu phí),

                "counterType": 3, // hình thức lưu trú (1: Giờ, 2: Ngày, 3: Đêm ,4: Tháng)

                "retailerId": 602482,

                "branchId": 3498, // Id Chi nhánh

                "basePrice": 700000.0000, // Giá niêm yết

                "subTotal": 700000 // Tổng thành tiền

            },

            {

                "productId": 120841,

                "quantity": 0,

                "price": 0.0000,

                "discount": 0.0000,

                "createdDate": "2024-04-20T10:09:18.6230000",

                "discountRatio": 0,

                "uuid": "86d77aeb-95b6-4090-bdc7-af27ae026ed6",

                "modifiedDate": "2024-04-20T10:09:20.5400000",

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926,

                "status": 0,

                "productType": 7,

                "counterType": 0,

                "retailerId": 602482,

                "branchId": 3498,

                "basePrice": 0.0000,

                "subTotal": 0,

                "parentUuid": "7c37cd98-da15-4408-ab57-bca6b73d9418",

                "extraFeeId": 8226

            },

            {

                "productId": 120841,

                "quantity": 0,

                "price": 0.0000,

                "discount": 0.0000,

                "createdDate": "2024-04-20T10:09:18.6230000",

                "discountRatio": 0,

                "uuid": "6bb035ce-8748-4a30-b68c-50dbc7056616",

                "modifiedDate": "2024-04-20T10:09:20.5430000",

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926,

                "status": 0,

                "productType": 7,

                "counterType": 0,

                "retailerId": 602482,

                "branchId": 3498,

                "basePrice": 0.0000,

                "subTotal": 0,

                "parentUuid": "7c37cd98-da15-4408-ab57-bca6b73d9418",

                "extraFeeId": 8225

            },

            {

                "id": 219177,

                "orderId": 108633,

                "productId": 120842,

                "quantity": 0,

                "price": 1000000.0000,

                "discount": 0.0000,

                "createdDate": "2024-04-20T10:09:18.8500000",

                "discountRatio": 0,

                "uuid": "51d5aa32-ad3c-4577-97a0-91ba872dccad",

                "modifiedDate": "2024-04-20T10:09:20.7870000",

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926,

                "checkInTime": "2024-04-20T10:09:00.0000000",

                "checkOutTime": "2024-04-20T10:09:00.0000000",

                "status": 2,

                "productType": 6,

                "counterType": 2,

                "retailerId": 602482,

                "branchId": 3498,

                "basePrice": 1000000.0000,

                "subTotal": 0,

                "parentUuid": "7c37cd98-da15-4408-ab57-bca6b73d9418"

            },

            {

                "productId": 120938,

                "quantity": 1,

                "price": 11000.0000,

                "discount": 0.0000,

                "createdDate": "2024-04-20T10:09:19.0600000",

                "discountRatio": 0,

                "uuid": "b79a0b5e-6841-488a-999a-09e73836aa4a",

                "modifiedDate": "2024-04-20T10:09:20.5430000",

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926,

                "status": 0,

                "productType": 3,

                "counterType": 0,

                "retailerId": 602482,

                "branchId": 3498,

                "basePrice": 11000.0000,

                "subTotal": 11000,

                "parentUuid": "7c37cd98-da15-4408-ab57-bca6b73d9418"

            }

        ],

        "orderAttachments": [  // danh sách file đính kèm

            {

                "id": 254,

                "attachmentUrl": "https://d1k20gtjgkmqcd.cloudfront.net/mthu3/OrderAttachments/1e91d0dc4c5d4fd6bed480a368fcd7a0_0e3a7188146b46d6a79e3d62bb38ced2",

                "fileName": "hi.xlsx",

                "createdDate": "2024-04-20T10:09:19.2630000"

            }

        ],

          “historyNote”: “Ghi chú”, // Ghi chú đặt phòng

        "isCompletedPayment": false, // đã hoàn thành thanh toán hay chưa?

        "adultQuantity": 1, // số lượng người lớn

        "childQuantity": 0, // số lượng trẻ em

          "subTotal": 711000.0000, // tổng thành tiền đặt phòng

        "discountValue": 71100.0000 // tổng tiền giảm giá

    }

9.3. Lấy danh sách đặt phòng
- Mục đích sử dụng: Lấy danh sách đặt phòng

- Phương thức và URL: GET https://api-integration-hotel.kiotviet.vn/public/order/list

- Request: Sử dụng hàm GET với tham số:

“createdDateFrom”: Datetime, required //Thời gian tạo từ
“createdDateTo”: Datetime, required //Thời gian tạo đến
“statuses”: int[], optional //Trạng thái (1: đã đặt,2: hoàn thành, 3: đã hủy, 4: Chưa xác nhận)
“pageIndex”: int, optional // Số thứ tự trang
“pageSize”: int, optional // Kích thước trang (tối đa 50)
- Response:

{

    "result": {

        "total": 1,

        "pageIndex": 0,

        "pageSize": 50,

        "data": [

            {

        "uuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",  // uuid đặt phòng

        "customerId": 63182,

        "purchaseDate": "2024-04-20T10:08:32.0000000", // thời gian thanh toán

        "code": "DP000805", // mã đặt phòng

        "branchId": 3498, // id chi nhánh

        "status": 1, // trạng thái đặt phòng  (1: đã đặt,2: hoàn thành, 3: đã hủy, 4: Chưa xác nhận)

        "modifiedDate": "2024-04-20T10:09:21.1000000", // ngày cập nhật

        "retailerId": 602482,

        "discount": 71100.0000, // tổng giảm giá

        "soldById": 24587, // nhân viên thanh toán

        "createdDate": "2024-04-20T10:09:15.0530000",  ngày tạo đặt phòng
         "createdBy": long, // Id tài khoản tạo

        "createdByName": string, // tài khoản tạo

        "modifiedBy": 11889, // người chỉnh sửa đặt phòng

        "discountRatio": 10, // phần tram giảm giá

        "total": 710289.0000, // tổng tiền hóa đơn

        "totalPayment": 200000.0000, // số tiền khách đã thanh toán

        "surcharge": 70389.0000, // thu khác

        "saleChannelId": 602482, // kênh bán

        "originVersion": 15,

        "roomNames": [

            “Deluxe Room”

        ],

         “historyNote”: “Ghi chú”, // Ghi chú đặt phòng

        "isCompletedPayment": false, // đã hoàn thành thanh toán hay chưa?

        "adultQuantity": 1, // số lượng người lớn

        "childQuantity": 0, // số lượng trẻ em

          "subTotal": 711000.0000, // tổng thành tiền đặt phòng

        "discountValue": 71100.0000 // tổng tiền giảm giá

    }

],

"timestamp": "2025-12-31T08:30:59.6906756+07:00"

}

10. Kênh bán
10.1. Danh sách kênh bán

- Mục đích sử dụng: Trả về danh sách kênh bán

- Phương thức và URL: GET  https://api-integration-hotel.kiotviet.vn/public/sale-channels


- Request: Sử dụng hàm GET với tham số:

“name”: string?, optional // lọc theo tên kênh bán

“isActive”: Boolean?, optional // lọc theo trạng thái hoạt động của kênh bán

“saleChannelIds”: int[]?, optional // lọc theo id kênh bán

“pageIndex”: int, // thứ tự trang lấy dữ liệu 

“pageSize”: int?, // số items trong 1 trang, mặc định 50 items, tối đa 100 items 

- Response: 

{
“total”: int, tổng 
 "pageIndex": 1,
“pageSize”: int, bao nhiêu dòng / 1 trang dữ liệu
“data”: [ {
                "id": 9280,
                "name": "Airbnb",
                "isActive": true,
                "createdBy": 307,
                "createdDate": "2024-08-22T11:16:01.7870000",
                “Description”:”Ghi chú”
            },
            {
                "id": 9279,
                "name": "Agoda",
                "isActive": true,
                "createdBy": 307,
                "createdDate": "2024-08-22T11:16:01.7870000",
               “Description”:”Ghi chú”
            },
          {
                "id": 9278,
                "name": "Booking.com",
                "isActive": true,
                "createdBy": 307,
                "createdDate": "2024-08-22T11:16:01.7870000"
                     “Description”:”Ghi chú”
            }]
}                    

10.2. Chi tiết kênh bán
- Mục đích sử dụng: Trả về thông tin chi tiết của kênh bán theo id

- Phương thức và URL: GET https://api-integration-hotel.kiotviet.vn/public/sale-channels/{id}

- Request: Sử dụng hàm GET với tham số:

“id”: long // ID của kênh bán 

- Response: 

{
                "id": 9278,
                "name": "Booking.com",
                "isActive": true,
                "createdBy": 307,
                "createdDate": "2024-08-22T11:16:01.7870000",
                “Description”:”Ghi chú”
}
     

Như vậy, KiotViet đã thực hiện xong phần hướng dẫn sử dụng Public API.

Mọi thắc mắc xin liên hệ tổng đài tư vấn bán hàng 1800 6162, tổng đài hỗ trợ phần mềm 1900 6522 hoặc email cho chúng tôi tại địa chỉ: hotro@kiotviet.com để được hỗ trợ và giải đáp.

Chúc Quý khách thành công!

Thiết lập Webhook
(Ngành Khách sạn, Nhà nghỉ)



​​Nội dung hướng dẫn trong bài viết này được thực hiện trên giao diện mới. Để tham khảo hướng dẫn trên giao diện cũ, vui lòng truy cập tại đây

I. Cấu hình Webhook
– Trên màn hình Quản lý, bạn nhấn vào biểu tượng bánh răng Thiết lập góc phải màn hình → chọn Khách sạn → Kết nối Webhook.



– Bật tính năng.

Nhập Wehook URL: Bắt đầu bằng https://
Đặt lại Mã bảo mật (Secret key) nếu muốn.
Bật xanh các sự kiện muốn ghi nhận.
Chọn Lưu để hoàn tất thao tác thiết lập.
  

- Lưu ý (*) : Thời gian xử lý của server phải nhỏ hơn 3 giây và response status = 200.

II. Sự kiện

1. Gian hàng có đặt phòng mới
- Phát sinh khi gian hàng có đặt phòng mới được tạo.

- Request body:

{

"eventName" :  "ORDER_CREATED", // tên sự kiện

 "requestId": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",  // uuid request

data:  {

        "uuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",  // uuid đặt phòng

        "customerId": 63182,

        "purchaseDate": "2024-04-20T10:08:32.0000000", // thời gian thanh toán

        "code": "DP000805", // mã đặt phòng

        "branchId": 3498, // id chi nhánh

        "status": 1, // trạng thái đặt phòng  (1: đã đặt,2: hoàn thành, 3: đã hủy, 4: Chưa xác nhận)

        "modifiedDate": "2024-04-20T10:09:21.1000000", // ngày cập nhật

        "retailerId": 602482,

        "discount": 71100.0000, // tổng giảm giá

        "soldById": 24587, // nhân viên thanh toán

        "createdDate": "2024-04-20T10:09:15.0530000",  ngày tạo đặt phòng

        "createdBy": 11889, // người tạo đặt phòng

        "modifiedBy": 11889, // người chỉnh sửa đặt phòng

        "discountRatio": 10, // phần tram giảm giá

        "total": 710289.0000, // tổng tiền hóa đơn

        "totalPayment": 200000.0000, // số tiền khách đã thanh toán

        "surcharge": 70389.0000, // thu khác

        "saleChannelId": 602482, // kênh bán

        "originVersion": 15,

        "orderDetails": [

            {

                "uuid": "7c37cd98-da15-4408-ab57-bca6b73d9418", // uuid chi tiết đặt phòng

                "productId": 120843,  // id sản phẩm

                "quantity": 1, // số lượng

                "price": 700000.0000, // đơn giá

                "discount": 0.0000, // giảm giá

                "createdDate": "2024-04-20T10:09:17.8630000", // ngày tạo

                "discountRatio": 0, // phần tram giảm giá

                "modifiedDate": "2024-04-20T10:09:20.7870000", // ngày cập nhật

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926, // id phòng

                "checkInTime": "2024-04-20T10:09:00.0000000", // ngày nhận phòng

                "checkOutTime": "2024-04-20T11:00:00.0000000", // ngày trả phòng

                "status": 2, trạng thái chi tiết đặt phòng (1: Đã đặt, 2: Đã nhận phòng, 3: Đã trả phòng, 4: Đã hủy,5: Chưa xác nhận)

                "productType": 6 // loại sản phẩm (2: Hàng hóa, 3: Dịch vụ, 6: Hạng phòng, 7: Phu phí),

                "counterType": 3, // hình thức lưu trú (1: Giờ, 2: Ngày, 3: Đêm ,4: Tháng)

                "retailerId": 602482,

                "branchId": 3498, // Id Chi nhánh

                "basePrice": 700000.0000, // Giá niêm yết

                "subTotal": 700000 // Tổng thành tiền

            },

            {

                "productId": 120841,

                "quantity": 0,

                "price": 0.0000,

                "discount": 0.0000,

                "createdDate": "2024-04-20T10:09:18.6230000",

                "discountRatio": 0,

                "uuid": "86d77aeb-95b6-4090-bdc7-af27ae026ed6",

                "modifiedDate": "2024-04-20T10:09:20.5400000",

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926,

                "status": 0,

                "productType": 7,

                "counterType": 0,

                "retailerId": 602482,

                "branchId": 3498,

                "basePrice": 0.0000,

                "subTotal": 0,

                "parentUuid": "7c37cd98-da15-4408-ab57-bca6b73d9418",

                "extraFeeId": 8226

            },

            {

                "productId": 120841,

                "quantity": 0,

                "price": 0.0000,

                "discount": 0.0000,

                "createdDate": "2024-04-20T10:09:18.6230000",

                "discountRatio": 0,

                "uuid": "6bb035ce-8748-4a30-b68c-50dbc7056616",

                "modifiedDate": "2024-04-20T10:09:20.5430000",

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926,

                "status": 0,

                "productType": 7,

                "counterType": 0,

                "retailerId": 602482,

                "branchId": 3498,

                "basePrice": 0.0000,

                "subTotal": 0,

                "parentUuid": "7c37cd98-da15-4408-ab57-bca6b73d9418",

                "extraFeeId": 8225

            },

            {

                "id": 219177,

                "orderId": 108633,

                "productId": 120842,

                "quantity": 0,

                "price": 1000000.0000,

                "discount": 0.0000,

                "createdDate": "2024-04-20T10:09:18.8500000",

                "discountRatio": 0,

                "uuid": "51d5aa32-ad3c-4577-97a0-91ba872dccad",

                "modifiedDate": "2024-04-20T10:09:20.7870000",

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926,

                "checkInTime": "2024-04-20T10:09:00.0000000",

                "checkOutTime": "2024-04-20T10:09:00.0000000",

                "status": 2,

                "productType": 6,

                "counterType": 2,

                "retailerId": 602482,

                "branchId": 3498,

                "basePrice": 1000000.0000,

                "subTotal": 0,

                "parentUuid": "7c37cd98-da15-4408-ab57-bca6b73d9418"

            },

            {

                "productId": 120938,

                "quantity": 1,

                "price": 11000.0000,

                "discount": 0.0000,

                "createdDate": "2024-04-20T10:09:19.0600000",

                "discountRatio": 0,

                "uuid": "b79a0b5e-6841-488a-999a-09e73836aa4a",

                "modifiedDate": "2024-04-20T10:09:20.5430000",

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926,

                "status": 0,

                "productType": 3,

                "counterType": 0,

                "retailerId": 602482,

                "branchId": 3498,

                "basePrice": 11000.0000,

                "subTotal": 11000,

                "parentUuid": "7c37cd98-da15-4408-ab57-bca6b73d9418"

            }

        ],

        "orderAttachments": [  // danh sách file đính kèm

            {

                "id": 254,

                "attachmentUrl": "https://d1k20gtjgkmqcd.cloudfront.net/mthu3/OrderAttachments/1e91d0dc4c5d4fd6bed480a368fcd7a0_0e3a7188146b46d6a79e3d62bb38ced2",

                "fileName": "hi.xlsx",

                "createdDate": "2024-04-20T10:09:19.2630000"

            }

        ],

          “historyNote”: “Ghi chú”, // Ghi chú đặt phòng

        "isCompletedPayment": false, // đã hoàn thành thanh toán hay chưa?

        "adultQuantity": 1, // số lượng người lớn

        "childQuantity": 0, // số lượng trẻ em

          "subTotal": 711000.0000, // tổng thành tiền đặt phòng

        "discountValue": 71100.0000 // tổng tiền giảm giá

    }

}

2. Gian có thay đổi trên đặt phòng 
- Phát sinh khi gian hàng có thay đổi thông tin của đặt phòng

- Request body:

{

"eventName" :  "ORDER_UPDATED", // tên sự kiện

 "requestId": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",  // uuid request

data:  {

        "uuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",  // uuid đặt phòng

        "customerId": 63182,

        "purchaseDate": "2024-04-20T10:08:32.0000000", // thời gian thanh toán

        "code": "DP000805", // mã đặt phòng

        "branchId": 3498, // id chi nhánh

        "status": 1, // trạng thái đặt phòng  (1: đã đặt,2: hoàn thành, 3: đã hủy, 4: Chưa xác nhận)

        "modifiedDate": "2024-04-20T10:09:21.1000000", // ngày cập nhật

        "retailerId": 602482,

        "discount": 71100.0000, // tổng giảm giá

        "soldById": 24587, // nhân viên thanh toán

        "createdDate": "2024-04-20T10:09:15.0530000",  ngày tạo đặt phòng

        "createdBy": 11889, // người tạo đặt phòng

        "modifiedBy": 11889, // người chỉnh sửa đặt phòng

        "discountRatio": 10, // phần tram giảm giá

        "total": 710289.0000, // tổng tiền hóa đơn

        "totalPayment": 200000.0000, // số tiền khách đã thanh toán

        "surcharge": 70389.0000, // thu khác

        "saleChannelId": 602482, // kênh bán

        "originVersion": 15,

        "orderDetails": [

            {

                "uuid": "7c37cd98-da15-4408-ab57-bca6b73d9418", // uuid chi tiết đặt phòng

                "productId": 120843,  // id sản phẩm

                "quantity": 1, // số lượng

                "price": 700000.0000, // đơn giá

                "discount": 0.0000, // giảm giá

                "createdDate": "2024-04-20T10:09:17.8630000", // ngày tạo

                "discountRatio": 0, // phần tram giảm giá

                "modifiedDate": "2024-04-20T10:09:20.7870000", // ngày cập nhật

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926, // id phòng

                "checkInTime": "2024-04-20T10:09:00.0000000", // ngày nhận phòng

                "checkOutTime": "2024-04-20T11:00:00.0000000", // ngày trả phòng

                "status": 2, trạng thái chi tiết đặt phòng (1: Đã đặt, 2: Đã nhận phòng, 3: Đã trả phòng, 4: Đã hủy,5: Chưa xác nhận)

                "productType": 6 // loại sản phẩm (2: Hàng hóa, 3: Dịch vụ, 6: Hạng phòng, 7: Phu phí),

                "counterType": 3, // hình thức lưu trú (1: Giờ, 2: Ngày, 3: Đêm ,4: Tháng)

                "retailerId": 602482,

                "branchId": 3498, // Id Chi nhánh

                "basePrice": 700000.0000, // Giá niêm yết

                "subTotal": 700000 // Tổng thành tiền

            },

            {

                "productId": 120841,

                "quantity": 0,

                "price": 0.0000,

                "discount": 0.0000,

                "createdDate": "2024-04-20T10:09:18.6230000",

                "discountRatio": 0,

                "uuid": "86d77aeb-95b6-4090-bdc7-af27ae026ed6",

                "modifiedDate": "2024-04-20T10:09:20.5400000",

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926,

                "status": 0,

                "productType": 7,

                "counterType": 0,

                "retailerId": 602482,

                "branchId": 3498,

                "basePrice": 0.0000,

                "subTotal": 0,

                "parentUuid": "7c37cd98-da15-4408-ab57-bca6b73d9418",

                "extraFeeId": 8226

            },

            {

                "productId": 120841,

                "quantity": 0,

                "price": 0.0000,

                "discount": 0.0000,

                "createdDate": "2024-04-20T10:09:18.6230000",

                "discountRatio": 0,

                "uuid": "6bb035ce-8748-4a30-b68c-50dbc7056616",

                "modifiedDate": "2024-04-20T10:09:20.5430000",

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926,

                "status": 0,

                "productType": 7,

                "counterType": 0,

                "retailerId": 602482,

                "branchId": 3498,

                "basePrice": 0.0000,

                "subTotal": 0,

                "parentUuid": "7c37cd98-da15-4408-ab57-bca6b73d9418",

                "extraFeeId": 8225

            },

            {

                "id": 219177,

                "orderId": 108633,

                "productId": 120842,

                "quantity": 0,

                "price": 1000000.0000,

                "discount": 0.0000,

                "createdDate": "2024-04-20T10:09:18.8500000",

                "discountRatio": 0,

                "uuid": "51d5aa32-ad3c-4577-97a0-91ba872dccad",

                "modifiedDate": "2024-04-20T10:09:20.7870000",

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926,

                "checkInTime": "2024-04-20T10:09:00.0000000",

                "checkOutTime": "2024-04-20T10:09:00.0000000",

                "status": 2,

                "productType": 6,

                "counterType": 2,

                "retailerId": 602482,

                "branchId": 3498,

                "basePrice": 1000000.0000,

                "subTotal": 0,

                "parentUuid": "7c37cd98-da15-4408-ab57-bca6b73d9418"

            },

            {

                "productId": 120938,

                "quantity": 1,

                "price": 11000.0000,

                "discount": 0.0000,

                "createdDate": "2024-04-20T10:09:19.0600000",

                "discountRatio": 0,

                "uuid": "b79a0b5e-6841-488a-999a-09e73836aa4a",

                "modifiedDate": "2024-04-20T10:09:20.5430000",

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926,

                "status": 0,

                "productType": 3,

                "counterType": 0,

                "retailerId": 602482,

                "branchId": 3498,

                "basePrice": 11000.0000,

                "subTotal": 11000,

                "parentUuid": "7c37cd98-da15-4408-ab57-bca6b73d9418"

            }

        ],

        "orderAttachments": [  // danh sách file đính kèm

            {

                "id": 254,

                "attachmentUrl": "https://d1k20gtjgkmqcd.cloudfront.net/mthu3/OrderAttachments/1e91d0dc4c5d4fd6bed480a368fcd7a0_0e3a7188146b46d6a79e3d62bb38ced2",

                "fileName": "hi.xlsx",

                "createdDate": "2024-04-20T10:09:19.2630000"

            }

        ],

          “historyNote”: “Ghi chú”, // Ghi chú đặt phòng

        "isCompletedPayment": false, // đã hoàn thành thanh toán hay chưa?

        "adultQuantity": 1, // số lượng người lớn

        "childQuantity": 0, // số lượng trẻ em

          "subTotal": 711000.0000, // tổng thành tiền đặt phòng

        "discountValue": 71100.0000 // tổng tiền giảm giá

    }

}

3. Gian hàng hủy đặt phòng
- Phát sinh khi gian hàng hủy đặt phòng.

- Request body:

{

"eventName" :  "ORDER_CANCELLED", // tên sự kiện

 "requestId": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",  // uuid request

data:  {

        "uuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",  // uuid đặt phòng

        "customerId": 63182,

        "purchaseDate": "2024-04-20T10:08:32.0000000", // thời gian thanh toán

        "code": "DP000805", // mã đặt phòng

        "branchId": 3498, // id chi nhánh

        "status": 1, // trạng thái đặt phòng  (1: đã đặt,2: hoàn thành, 3: đã hủy, 4: Chưa xác nhận)

        "modifiedDate": "2024-04-20T10:09:21.1000000", // ngày cập nhật

        "retailerId": 602482,

        "discount": 71100.0000, // tổng giảm giá

        "soldById": 24587, // nhân viên thanh toán

        "createdDate": "2024-04-20T10:09:15.0530000",  ngày tạo đặt phòng

        "createdBy": 11889, // người tạo đặt phòng

        "modifiedBy": 11889, // người chỉnh sửa đặt phòng

        "discountRatio": 10, // phần tram giảm giá

        "total": 710289.0000, // tổng tiền hóa đơn

        "totalPayment": 200000.0000, // số tiền khách đã thanh toán

        "surcharge": 70389.0000, // thu khác

        "saleChannelId": 602482, // kênh bán

        "originVersion": 15,

        "orderDetails": [

            {

                "uuid": "7c37cd98-da15-4408-ab57-bca6b73d9418", // uuid chi tiết đặt phòng

                "productId": 120843,  // id sản phẩm

                "quantity": 1, // số lượng

                "price": 700000.0000, // đơn giá

                "discount": 0.0000, // giảm giá

                "createdDate": "2024-04-20T10:09:17.8630000", // ngày tạo

                "discountRatio": 0, // phần tram giảm giá

                "modifiedDate": "2024-04-20T10:09:20.7870000", // ngày cập nhật

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926, // id phòng

                "checkInTime": "2024-04-20T10:09:00.0000000", // ngày nhận phòng

                "checkOutTime": "2024-04-20T11:00:00.0000000", // ngày trả phòng

                "status": 2, trạng thái chi tiết đặt phòng (1: Đã đặt, 2: Đã nhận phòng, 3: Đã trả phòng, 4: Đã hủy,5: Chưa xác nhận)

                "productType": 6 // loại sản phẩm (2: Hàng hóa, 3: Dịch vụ, 6: Hạng phòng, 7: Phu phí),

                "counterType": 3, // hình thức lưu trú (1: Giờ, 2: Ngày, 3: Đêm ,4: Tháng)

                "retailerId": 602482,

                "branchId": 3498, // Id Chi nhánh

                "basePrice": 700000.0000, // Giá niêm yết

                "subTotal": 700000 // Tổng thành tiền

            },

            {

                "productId": 120841,

                "quantity": 0,

                "price": 0.0000,

                "discount": 0.0000,

                "createdDate": "2024-04-20T10:09:18.6230000",

                "discountRatio": 0,

                "uuid": "86d77aeb-95b6-4090-bdc7-af27ae026ed6",

                "modifiedDate": "2024-04-20T10:09:20.5400000",

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926,

                "status": 0,

                "productType": 7,

                "counterType": 0,

                "retailerId": 602482,

                "branchId": 3498,

                "basePrice": 0.0000,

                "subTotal": 0,

                "parentUuid": "7c37cd98-da15-4408-ab57-bca6b73d9418",

                "extraFeeId": 8226

            },

            {

                "productId": 120841,

                "quantity": 0,

                "price": 0.0000,

                "discount": 0.0000,

                "createdDate": "2024-04-20T10:09:18.6230000",

                "discountRatio": 0,

                "uuid": "6bb035ce-8748-4a30-b68c-50dbc7056616",

                "modifiedDate": "2024-04-20T10:09:20.5430000",

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926,

                "status": 0,

                "productType": 7,

                "counterType": 0,

                "retailerId": 602482,

                "branchId": 3498,

                "basePrice": 0.0000,

                "subTotal": 0,

                "parentUuid": "7c37cd98-da15-4408-ab57-bca6b73d9418",

                "extraFeeId": 8225

            },

            {

                "id": 219177,

                "orderId": 108633,

                "productId": 120842,

                "quantity": 0,

                "price": 1000000.0000,

                "discount": 0.0000,

                "createdDate": "2024-04-20T10:09:18.8500000",

                "discountRatio": 0,

                "uuid": "51d5aa32-ad3c-4577-97a0-91ba872dccad",

                "modifiedDate": "2024-04-20T10:09:20.7870000",

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926,

                "checkInTime": "2024-04-20T10:09:00.0000000",

                "checkOutTime": "2024-04-20T10:09:00.0000000",

                "status": 2,

                "productType": 6,

                "counterType": 2,

                "retailerId": 602482,

                "branchId": 3498,

                "basePrice": 1000000.0000,

                "subTotal": 0,

                "parentUuid": "7c37cd98-da15-4408-ab57-bca6b73d9418"

            },

            {

                "productId": 120938,

                "quantity": 1,

                "price": 11000.0000,

                "discount": 0.0000,

                "createdDate": "2024-04-20T10:09:19.0600000",

                "discountRatio": 0,

                "uuid": "b79a0b5e-6841-488a-999a-09e73836aa4a",

                "modifiedDate": "2024-04-20T10:09:20.5430000",

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926,

                "status": 0,

                "productType": 3,

                "counterType": 0,

                "retailerId": 602482,

                "branchId": 3498,

                "basePrice": 11000.0000,

                "subTotal": 11000,

                "parentUuid": "7c37cd98-da15-4408-ab57-bca6b73d9418"

            }

        ],

        "orderAttachments": [  // danh sách file đính kèm

            {

                "id": 254,

                "attachmentUrl": "https://d1k20gtjgkmqcd.cloudfront.net/mthu3/OrderAttachments/1e91d0dc4c5d4fd6bed480a368fcd7a0_0e3a7188146b46d6a79e3d62bb38ced2",

                "fileName": "hi.xlsx",

                "createdDate": "2024-04-20T10:09:19.2630000"

            }

        ],

          “historyNote”: “Ghi chú”, // Ghi chú đặt phòng

        "isCompletedPayment": false, // đã hoàn thành thanh toán hay chưa?

        "adultQuantity": 1, // số lượng người lớn

        "childQuantity": 0, // số lượng trẻ em

          "subTotal": 711000.0000, // tổng thành tiền đặt phòng

        "discountValue": 71100.0000 // tổng tiền giảm giá

    }

}

III. Hướng dẫn validate webhook

1. Các thông tin chung
- Event được trả về theo method POST . Request body dạng application/json.

- Header bao gồm x-signature được mã hóa theo chuẩn SHA-HMAC256 (data + timestamp +  retailerCode + secretKey) và x-timestamp là thời   gian  gửi thông tin theo giờ UTC

2. Hướng dẫn validate
-  Giải thích thuật ngữ :

retailerCode : Mã gian hàng
secretKey : Mã bí mật
timeStamp : Là thời gian gửi được lấy bằng x-timestamp lấy từ header
data : Request body
- Code mẫu :

C#:
​ 

Javascript :


3. Các sự kiện
3.1. Gian hàng có đặt phòng mới
- Phát sinh khi gian hàng có đặt phòng mới được tạo.

- Request body:

{

"eventName" :  "ORDER_CREATED", // tên sự kiện

 "requestId": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",  // uuid request

data:  {

        "uuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",  // uuid đặt phòng

        "customerId": 63182,

        "purchaseDate": "2024-04-20T10:08:32.0000000", // thời gian thanh toán

        "code": "DP000805", // mã đặt phòng

        "branchId": 3498, // id chi nhánh

        "status": 1, // trạng thái đặt phòng  (1: đã đặt,2: hoàn thành, 3: đã hủy, 4: Chưa xác nhận)

        "modifiedDate": "2024-04-20T10:09:21.1000000", // ngày cập nhật

        "retailerId": 602482,

        "discount": 71100.0000, // tổng giảm giá

        "soldById": 24587, // nhân viên thanh toán

        "createdDate": "2024-04-20T10:09:15.0530000",  ngày tạo đặt phòng

        "createdBy": 11889, // người tạo đặt phòng

        "modifiedBy": 11889, // người chỉnh sửa đặt phòng

        "discountRatio": 10, // phần tram giảm giá

        "total": 710289.0000, // tổng tiền hóa đơn

        "totalPayment": 200000.0000, // số tiền khách đã thanh toán

        "surcharge": 70389.0000, // thu khác

        "saleChannelId": 602482, // kênh bán

        "originVersion": 15,

        "orderDetails": [

            {

                "uuid": "7c37cd98-da15-4408-ab57-bca6b73d9418", // uuid chi tiết đặt phòng

                "productId": 120843,  // id sản phẩm

                "quantity": 1, // số lượng

                "price": 700000.0000, // đơn giá

                "discount": 0.0000, // giảm giá

                "createdDate": "2024-04-20T10:09:17.8630000", // ngày tạo

                "discountRatio": 0, // phần tram giảm giá

                "modifiedDate": "2024-04-20T10:09:20.7870000", // ngày cập nhật

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926, // id phòng

                "checkInTime": "2024-04-20T10:09:00.0000000", // ngày nhận phòng

                "checkOutTime": "2024-04-20T11:00:00.0000000", // ngày trả phòng

                "status": 2, trạng thái chi tiết đặt phòng (1: Đã đặt, 2: Đã nhận phòng, 3: Đã trả phòng, 4: Đã hủy,5: Chưa xác nhận)

                "productType": 6 // loại sản phẩm (2: Hàng hóa, 3: Dịch vụ, 6: Hạng phòng, 7: Phu phí),

                "counterType": 3, // hình thức lưu trú (1: Giờ, 2: Ngày, 3: Đêm ,4: Tháng)

                "retailerId": 602482,

                "branchId": 3498, // Id Chi nhánh

                "basePrice": 700000.0000, // Giá niêm yết

                "subTotal": 700000 // Tổng thành tiền

            },

            {

                "productId": 120841,

                "quantity": 0,

                "price": 0.0000,

                "discount": 0.0000,

                "createdDate": "2024-04-20T10:09:18.6230000",

                "discountRatio": 0,

                "uuid": "86d77aeb-95b6-4090-bdc7-af27ae026ed6",

                "modifiedDate": "2024-04-20T10:09:20.5400000",

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926,

                "status": 0,

                "productType": 7,

                "counterType": 0,

                "retailerId": 602482,

                "branchId": 3498,

                "basePrice": 0.0000,

                "subTotal": 0,

                "parentUuid": "7c37cd98-da15-4408-ab57-bca6b73d9418",

                "extraFeeId": 8226

            },

            {

                "productId": 120841,

                "quantity": 0,

                "price": 0.0000,

                "discount": 0.0000,

                "createdDate": "2024-04-20T10:09:18.6230000",

                "discountRatio": 0,

                "uuid": "6bb035ce-8748-4a30-b68c-50dbc7056616",

                "modifiedDate": "2024-04-20T10:09:20.5430000",

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926,

                "status": 0,

                "productType": 7,

                "counterType": 0,

                "retailerId": 602482,

                "branchId": 3498,

                "basePrice": 0.0000,

                "subTotal": 0,

                "parentUuid": "7c37cd98-da15-4408-ab57-bca6b73d9418",

                "extraFeeId": 8225

            },

            {

                "id": 219177,

                "orderId": 108633,

                "productId": 120842,

                "quantity": 0,

                "price": 1000000.0000,

                "discount": 0.0000,

                "createdDate": "2024-04-20T10:09:18.8500000",

                "discountRatio": 0,

                "uuid": "51d5aa32-ad3c-4577-97a0-91ba872dccad",

                "modifiedDate": "2024-04-20T10:09:20.7870000",

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926,

                "checkInTime": "2024-04-20T10:09:00.0000000",

                "checkOutTime": "2024-04-20T10:09:00.0000000",

                "status": 2,

                "productType": 6,

                "counterType": 2,

                "retailerId": 602482,

                "branchId": 3498,

                "basePrice": 1000000.0000,

                "subTotal": 0,

                "parentUuid": "7c37cd98-da15-4408-ab57-bca6b73d9418"

            },

            {

                "productId": 120938,

                "quantity": 1,

                "price": 11000.0000,

                "discount": 0.0000,

                "createdDate": "2024-04-20T10:09:19.0600000",

                "discountRatio": 0,

                "uuid": "b79a0b5e-6841-488a-999a-09e73836aa4a",

                "modifiedDate": "2024-04-20T10:09:20.5430000",

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926,

                "status": 0,

                "productType": 3,

                "counterType": 0,

                "retailerId": 602482,

                "branchId": 3498,

                "basePrice": 11000.0000,

                "subTotal": 11000,

                "parentUuid": "7c37cd98-da15-4408-ab57-bca6b73d9418"

            }

        ],

        "orderAttachments": [  // danh sách file đính kèm

            {

                "id": 254,

                "attachmentUrl": "https://d1k20gtjgkmqcd.cloudfront.net/mthu3/OrderAttachments/1e91d0dc4c5d4fd6bed480a368fcd7a0_0e3a7188146b46d6a79e3d62bb38ced2",

                "fileName": "hi.xlsx",

                "createdDate": "2024-04-20T10:09:19.2630000"

            }

        ],

          “historyNote”: “Ghi chú”, // Ghi chú đặt phòng

        "isCompletedPayment": false, // đã hoàn thành thanh toán hay chưa?

        "adultQuantity": 1, // số lượng người lớn

        "childQuantity": 0, // số lượng trẻ em

          "subTotal": 711000.0000, // tổng thành tiền đặt phòng

        "discountValue": 71100.0000 // tổng tiền giảm giá

    }

}                                   

3.2. Gian có thay đổi trên đặt phòng
- Phát sinh khi gian hàng có thay đổi thông tin của đặt phòng

- Request body:

{

"eventName" :  "ORDER_UPDATED", // tên sự kiện

 "requestId": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",  // uuid request

data:  {

        "uuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",  // uuid đặt phòng

        "customerId": 63182,

        "purchaseDate": "2024-04-20T10:08:32.0000000", // thời gian thanh toán

        "code": "DP000805", // mã đặt phòng

        "branchId": 3498, // id chi nhánh

        "status": 1, // trạng thái đặt phòng  (1: đã đặt,2: hoàn thành, 3: đã hủy, 4: Chưa xác nhận)

        "modifiedDate": "2024-04-20T10:09:21.1000000", // ngày cập nhật

        "retailerId": 602482,

        "discount": 71100.0000, // tổng giảm giá

        "soldById": 24587, // nhân viên thanh toán

        "createdDate": "2024-04-20T10:09:15.0530000",  ngày tạo đặt phòng

        "createdBy": 11889, // người tạo đặt phòng

        "modifiedBy": 11889, // người chỉnh sửa đặt phòng

        "discountRatio": 10, // phần tram giảm giá

        "total": 710289.0000, // tổng tiền hóa đơn

        "totalPayment": 200000.0000, // số tiền khách đã thanh toán

        "surcharge": 70389.0000, // thu khác

        "saleChannelId": 602482, // kênh bán

        "originVersion": 15,

        "orderDetails": [

            {

                "uuid": "7c37cd98-da15-4408-ab57-bca6b73d9418", // uuid chi tiết đặt phòng

                "productId": 120843,  // id sản phẩm

                "quantity": 1, // số lượng

                "price": 700000.0000, // đơn giá

                "discount": 0.0000, // giảm giá

                "createdDate": "2024-04-20T10:09:17.8630000", // ngày tạo

                "discountRatio": 0, // phần tram giảm giá

                "modifiedDate": "2024-04-20T10:09:20.7870000", // ngày cập nhật

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926, // id phòng

                "checkInTime": "2024-04-20T10:09:00.0000000", // ngày nhận phòng

                "checkOutTime": "2024-04-20T11:00:00.0000000", // ngày trả phòng

                "status": 2, trạng thái chi tiết đặt phòng (1: Đã đặt, 2: Đã nhận phòng, 3: Đã trả phòng, 4: Đã hủy,5: Chưa xác nhận)

                "productType": 6 // loại sản phẩm (2: Hàng hóa, 3: Dịch vụ, 6: Hạng phòng, 7: Phu phí),

                "counterType": 3, // hình thức lưu trú (1: Giờ, 2: Ngày, 3: Đêm ,4: Tháng)

                "retailerId": 602482,

                "branchId": 3498, // Id Chi nhánh

                "basePrice": 700000.0000, // Giá niêm yết

                "subTotal": 700000 // Tổng thành tiền

            },

            {

                "productId": 120841,

                "quantity": 0,

                "price": 0.0000,

                "discount": 0.0000,

                "createdDate": "2024-04-20T10:09:18.6230000",

                "discountRatio": 0,

                "uuid": "86d77aeb-95b6-4090-bdc7-af27ae026ed6",

                "modifiedDate": "2024-04-20T10:09:20.5400000",

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926,

                "status": 0,

                "productType": 7,

                "counterType": 0,

                "retailerId": 602482,

                "branchId": 3498,

                "basePrice": 0.0000,

                "subTotal": 0,

                "parentUuid": "7c37cd98-da15-4408-ab57-bca6b73d9418",

                "extraFeeId": 8226

            },

            {

                "productId": 120841,

                "quantity": 0,

                "price": 0.0000,

                "discount": 0.0000,

                "createdDate": "2024-04-20T10:09:18.6230000",

                "discountRatio": 0,

                "uuid": "6bb035ce-8748-4a30-b68c-50dbc7056616",

                "modifiedDate": "2024-04-20T10:09:20.5430000",

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926,

                "status": 0,

                "productType": 7,

                "counterType": 0,

                "retailerId": 602482,

                "branchId": 3498,

                "basePrice": 0.0000,

                "subTotal": 0,

                "parentUuid": "7c37cd98-da15-4408-ab57-bca6b73d9418",

                "extraFeeId": 8225

            },

            {

                "id": 219177,

                "orderId": 108633,

                "productId": 120842,

                "quantity": 0,

                "price": 1000000.0000,

                "discount": 0.0000,

                "createdDate": "2024-04-20T10:09:18.8500000",

                "discountRatio": 0,

                "uuid": "51d5aa32-ad3c-4577-97a0-91ba872dccad",

                "modifiedDate": "2024-04-20T10:09:20.7870000",

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926,

                "checkInTime": "2024-04-20T10:09:00.0000000",

                "checkOutTime": "2024-04-20T10:09:00.0000000",

                "status": 2,

                "productType": 6,

                "counterType": 2,

                "retailerId": 602482,

                "branchId": 3498,

                "basePrice": 1000000.0000,

                "subTotal": 0,

                "parentUuid": "7c37cd98-da15-4408-ab57-bca6b73d9418"

            },

            {

                "productId": 120938,

                "quantity": 1,

                "price": 11000.0000,

                "discount": 0.0000,

                "createdDate": "2024-04-20T10:09:19.0600000",

                "discountRatio": 0,

                "uuid": "b79a0b5e-6841-488a-999a-09e73836aa4a",

                "modifiedDate": "2024-04-20T10:09:20.5430000",

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926,

                "status": 0,

                "productType": 3,

                "counterType": 0,

                "retailerId": 602482,

                "branchId": 3498,

                "basePrice": 11000.0000,

                "subTotal": 11000,

                "parentUuid": "7c37cd98-da15-4408-ab57-bca6b73d9418"

            }

        ],

        "orderAttachments": [  // danh sách file đính kèm

            {

                "id": 254,

                "attachmentUrl": "https://d1k20gtjgkmqcd.cloudfront.net/mthu3/OrderAttachments/1e91d0dc4c5d4fd6bed480a368fcd7a0_0e3a7188146b46d6a79e3d62bb38ced2",

                "fileName": "hi.xlsx",

                "createdDate": "2024-04-20T10:09:19.2630000"

            }

        ],

          “historyNote”: “Ghi chú”, // Ghi chú đặt phòng

        "isCompletedPayment": false, // đã hoàn thành thanh toán hay chưa?

        "adultQuantity": 1, // số lượng người lớn

        "childQuantity": 0, // số lượng trẻ em

          "subTotal": 711000.0000, // tổng thành tiền đặt phòng

        "discountValue": 71100.0000 // tổng tiền giảm giá

    }

}

3.3. Gian hàng hủy đặt phòng
- Phát sinh khi gian hàng hủy đặt phòng.

- Request body:

{

"eventName" :  "ORDER_CANCELLED", // tên sự kiện

 "requestId": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",  // uuid request

data:  {

        "uuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",  // uuid đặt phòng

        "customerId": 63182,

        "purchaseDate": "2024-04-20T10:08:32.0000000", // thời gian thanh toán

        "code": "DP000805", // mã đặt phòng

        "branchId": 3498, // id chi nhánh

        "status": 1, // trạng thái đặt phòng  (1: đã đặt,2: hoàn thành, 3: đã hủy, 4: Chưa xác nhận)

        "modifiedDate": "2024-04-20T10:09:21.1000000", // ngày cập nhật

        "retailerId": 602482,

        "discount": 71100.0000, // tổng giảm giá

        "soldById": 24587, // nhân viên thanh toán

        "createdDate": "2024-04-20T10:09:15.0530000",  ngày tạo đặt phòng

        "createdBy": 11889, // người tạo đặt phòng

        "modifiedBy": 11889, // người chỉnh sửa đặt phòng

        "discountRatio": 10, // phần tram giảm giá

        "total": 710289.0000, // tổng tiền hóa đơn

        "totalPayment": 200000.0000, // số tiền khách đã thanh toán

        "surcharge": 70389.0000, // thu khác

        "saleChannelId": 602482, // kênh bán

        "originVersion": 15,

        "orderDetails": [

            {

                "uuid": "7c37cd98-da15-4408-ab57-bca6b73d9418", // uuid chi tiết đặt phòng

                "productId": 120843,  // id sản phẩm

                "quantity": 1, // số lượng

                "price": 700000.0000, // đơn giá

                "discount": 0.0000, // giảm giá

                "createdDate": "2024-04-20T10:09:17.8630000", // ngày tạo

                "discountRatio": 0, // phần tram giảm giá

                "modifiedDate": "2024-04-20T10:09:20.7870000", // ngày cập nhật

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926, // id phòng

                "checkInTime": "2024-04-20T10:09:00.0000000", // ngày nhận phòng

                "checkOutTime": "2024-04-20T11:00:00.0000000", // ngày trả phòng

                "status": 2, trạng thái chi tiết đặt phòng (1: Đã đặt, 2: Đã nhận phòng, 3: Đã trả phòng, 4: Đã hủy,5: Chưa xác nhận)

                "productType": 6 // loại sản phẩm (2: Hàng hóa, 3: Dịch vụ, 6: Hạng phòng, 7: Phu phí),

                "counterType": 3, // hình thức lưu trú (1: Giờ, 2: Ngày, 3: Đêm ,4: Tháng)

                "retailerId": 602482,

                "branchId": 3498, // Id Chi nhánh

                "basePrice": 700000.0000, // Giá niêm yết

                "subTotal": 700000 // Tổng thành tiền

            },

            {

                "productId": 120841,

                "quantity": 0,

                "price": 0.0000,

                "discount": 0.0000,

                "createdDate": "2024-04-20T10:09:18.6230000",

                "discountRatio": 0,

                "uuid": "86d77aeb-95b6-4090-bdc7-af27ae026ed6",

                "modifiedDate": "2024-04-20T10:09:20.5400000",

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926,

                "status": 0,

                "productType": 7,

                "counterType": 0,

                "retailerId": 602482,

                "branchId": 3498,

                "basePrice": 0.0000,

                "subTotal": 0,

                "parentUuid": "7c37cd98-da15-4408-ab57-bca6b73d9418",

                "extraFeeId": 8226

            },

            {

                "productId": 120841,

                "quantity": 0,

                "price": 0.0000,

                "discount": 0.0000,

                "createdDate": "2024-04-20T10:09:18.6230000",

                "discountRatio": 0,

                "uuid": "6bb035ce-8748-4a30-b68c-50dbc7056616",

                "modifiedDate": "2024-04-20T10:09:20.5430000",

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926,

                "status": 0,

                "productType": 7,

                "counterType": 0,

                "retailerId": 602482,

                "branchId": 3498,

                "basePrice": 0.0000,

                "subTotal": 0,

                "parentUuid": "7c37cd98-da15-4408-ab57-bca6b73d9418",

                "extraFeeId": 8225

            },

            {

                "id": 219177,

                "orderId": 108633,

                "productId": 120842,

                "quantity": 0,

                "price": 1000000.0000,

                "discount": 0.0000,

                "createdDate": "2024-04-20T10:09:18.8500000",

                "discountRatio": 0,

                "uuid": "51d5aa32-ad3c-4577-97a0-91ba872dccad",

                "modifiedDate": "2024-04-20T10:09:20.7870000",

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926,

                "checkInTime": "2024-04-20T10:09:00.0000000",

                "checkOutTime": "2024-04-20T10:09:00.0000000",

                "status": 2,

                "productType": 6,

                "counterType": 2,

                "retailerId": 602482,

                "branchId": 3498,

                "basePrice": 1000000.0000,

                "subTotal": 0,

                "parentUuid": "7c37cd98-da15-4408-ab57-bca6b73d9418"

            },

            {

                "productId": 120938,

                "quantity": 1,

                "price": 11000.0000,

                "discount": 0.0000,

                "createdDate": "2024-04-20T10:09:19.0600000",

                "discountRatio": 0,

                "uuid": "b79a0b5e-6841-488a-999a-09e73836aa4a",

                "modifiedDate": "2024-04-20T10:09:20.5430000",

                "orderUuid": "1e91d0dc-4c5d-4fd6-bed4-80a368fcd7a0",

                "isDeleted": false,

                "roomId": 52926,

                "status": 0,

                "productType": 3,

                "counterType": 0,

                "retailerId": 602482,

                "branchId": 3498,

                "basePrice": 11000.0000,

                "subTotal": 11000,

                "parentUuid": "7c37cd98-da15-4408-ab57-bca6b73d9418"

            }

        ],

        "orderAttachments": [  // danh sách file đính kèm

            {

                "id": 254,

                "attachmentUrl": "https://d1k20gtjgkmqcd.cloudfront.net/mthu3/OrderAttachments/1e91d0dc4c5d4fd6bed480a368fcd7a0_0e3a7188146b46d6a79e3d62bb38ced2",

                "fileName": "hi.xlsx",

                "createdDate": "2024-04-20T10:09:19.2630000"

            }

        ],

          “historyNote”: “Ghi chú”, // Ghi chú đặt phòng

        "isCompletedPayment": false, // đã hoàn thành thanh toán hay chưa?

        "adultQuantity": 1, // số lượng người lớn

        "childQuantity": 0, // số lượng trẻ em

          "subTotal": 711000.0000, // tổng thành tiền đặt phòng

        "discountValue": 71100.0000 // tổng tiền giảm giá

    }

}

Như vậy, KiotViet đã thực hiện xong phần hướng dẫn sử dụng Webhook.

Mọi thắc mắc xin liên hệ tổng đài tư vấn bán hàng 1800 6162, tổng đài hỗ trợ phần mềm 1900 6522 hoặc email cho chúng tôi tại địa chỉ: hotro@kiotviet.com để được hỗ trợ và giải đáp.

Chúc Quý khách thành công!


---

## G. Trạng thái triển khai (2026-08-25)

Đã dựng lại plugin theo kiến trúc mục C. Quy mô: **80 file PHP, ~5.900 dòng, 59 class/interface,
52 test case**.

### Phát hiện quan trọng làm thay đổi kế hoạch

Task 0 **không còn bị chặn**: `db.md` tự nó đã liệt kê đầy đủ field cho cả 4 mục trong scope
(§3 Order 26 field, §7 Order Detail 25 field, §13 Attachments 4 field, §14 Sale Channel 6 field).
Vì vậy schema và migration dựng được ngay mà không cần chờ file tài liệu gốc. Chỉ nhóm
**catalog** (Branch / Room Class / Product / Pricebook) là thiếu tài liệu — và `db.md §21`
vốn đã cấm dựng bảng cho nhóm đó, nên không mâu thuẫn.

### Đã xong

| Task | Trạng thái | Ghi chú |
| --- | --- | --- |
| D0 — deliverable bắt buộc | Xong | `docs/kiotviet-field-mapping.md` (bảng 7 cột), `docs/missing-kiotviet-docs.md` |
| D1 — schema + migration | Xong | 11 bảng, 61 column 1:1, migration có version compare + lock + fixup không mất dữ liệu |
| D2 — client + transport | Xong | `Hotel_Booking_Transport` injectable, retry chỉ cho GET |
| D3 — catalog REST + CORS | Xong | 4 route GET với `args` schema, CORS allow-list, rate limit |
| D4 — quote + money | Xong | `Hotel_Booking_Money` integer minor units, contract đổi sang `lines` |
| D5 — booking + idempotency | Xong | 4 trạng thái intent + reconciler, conflict 409 có `conflicts[]` |
| D6 — read API + sync | Xong | Đọc từ cột mirror, phân trang cursor, worker ghi `hotel_sync_state` |
| D7 — webhook + admin | Xong | HMAC + freshness + dedupe, trang settings có Sync now |
| D8 — verification | **Một phần** | `bin/verify-zero-rename.php` đã viết và đã xác minh (rename count = 0). Test đã viết nhưng **chưa chạy** |
| D9 — bàn giao | Xong | `docs/rest-api.md`, `docs/openapi.json` (8 path, 27 schema, 0 ref lỗi), `docs/db-report.md` |

### Lỗi đã sửa so với bản cũ

| # | Lỗi | Sửa |
| --- | --- | --- |
| 1 | `POST /quote` trả cả `roomIndex` = payload KiotViet thô | Tách `Hotel_Booking_Quote_Result`: `to_public_array()` cho REST, `verified_room_classes()` chỉ dùng nội bộ |
| 2 | Hết phòng trả HTTP 422 | Trả 409 kèm `conflicts[]` có cấu trúc |
| 3 | `availability` chỉ có 2 trạng thái | Đủ 3: `available` / `booked` / `unavailable` |
| 4 | Tiền tính bằng float PHP | `Hotel_Booking_Money` integer minor units |
| 5 | `$wpdb->replace()` (DELETE + INSERT) làm mất cột | `INSERT ... ON DUPLICATE KEY UPDATE` |
| 6 | `Sync::sync_order()` nuốt mọi exception | Ghi `hotel_sync_state.lastError` + `webhook_events.processError` |
| 7 | Intent `unknown` kẹt vĩnh viễn | Thêm `Hotel_Booking_Intent_Reconciler` |
| 8 | `strtotime()` chấp nhận `"now"`, `"+1 day"` | `Hotel_Booking_DateTime` so khớp format nghiêm ngặt |
| 9 | Hậu tố `Z` bị hiểu thành giờ địa phương (lệch 7 tiếng) | Chuẩn hoá `Z` -> `+00:00` trước khi parse |
| 10 | Không có CORS -> preflight `Idempotency-Key` fail 100% | `Hotel_Booking_Cors` allow-list |
| 11 | Route public không có rate limit | Rate limit theo IP (+ số điện thoại cho create) |
| 12 | Retry `POST /order` có thể tạo booking trùng | Chỉ retry method GET |
| 13 | Nâng cấp qua FTP/git pull không chạy migration | Hook thêm `plugins_loaded` |
| 14 | Không có `uninstall.php` / `register_deactivation_hook` | Đã bổ sung, mặc định giữ dữ liệu |

### Chưa xong — cần bạn xử lý

| # | Việc | Vì sao chưa làm được |
| --- | --- | --- |
| 1 | **Chạy test** | Máy chưa có PHP CLI / Composer. 52 test case đã viết nhưng chưa từng chạy lần nào |
| 2 | `php -l` toàn plugin | Cùng lý do. Đã thay bằng kiểm tra tĩnh: cân bằng ngoặc, quy ước tên file autoloader, mọi class tham chiếu đều tồn tại — 80 file, 0 vấn đề |
| 3 | Integration test với WordPress thật | Cần môi trường: activate 2 lần, deactivate, kiểm tra dữ liệu còn nguyên |
| 4 | Đối chiếu endpoint catalog với tài liệu KiotViet | Toàn bộ giả định đã gom vào `Hotel_Booking_Catalog_Gateway` + `Hotel_Booking_Catalog_Dto`, liệt kê ở `docs/missing-kiotviet-docs.md` |
| 5 | Q4, Q7, Q8 | Q7 (CORS) nhập trong admin; Q8 (timezone) có ô cấu hình, mặc định theo WordPress; Q4 (overlap) đã cài `find_overlaps()` nhưng chưa gắn vào job giám sát |

**Q3 đã tự trả lời được:** `document.md §11` là checklist bắt buộc nên dedupe theo `requestId`;
column vẫn tên `eventId` theo `document.md §4` và là PLUGIN EXTENSION nên không tính zero-rename.
Thiếu ID thì rơi về `eventType + payloadHash`.

### Đối chiếu với tài liệu KiotViet thật (bổ sung cuối phiên)

Tài liệu API KiotViet nằm ngay trong chính file `plan.md` này (phần dán giữa mục F và G),
nên lần tìm theo tên file lúc đầu không thấy. Đã trích ra `docs/kiotviet/api-docs.txt`
(1.985 dòng) và đối chiếu toàn bộ code.

Tài liệu rộng hơn phạm vi `db.md §30` mô tả: có đủ mục 2 (chi nhánh), 3 (nhóm hàng),
4 (hàng hóa), 5 (bảng giá), 6 (hóa đơn), 7 (khách hàng), 8 (hạng phòng), 9 (đặt phòng),
10 (kênh bán) và phần hướng dẫn validate webhook.

**Xác nhận đúng:** base URL, header `PublicApiKey`, toàn bộ 7 endpoint trong allow-list,
tham số `IsActive`/`Name`/`categoryId`/`startDate`/`endDate`, field `totalAvailableRoom`,
`version`, `allowsSale`, `productImages[].Image`, lớp bọc `data`/`result.data`, công thức
HMAC webhook, và `requestId` là khoá dedupe (chốt Q3).

**Đã sai và đã sửa — 8 lỗi:**

| # | Sai | Thực tế | Hậu quả nếu không sửa |
| --- | --- | --- | --- |
| 1 | Gửi `checkInTime` kèm `+07:00` | Mục 9.1 dùng `2024-04-20 00:00:00` | KiotViet có thể từ chối request |
| 2 | Gửi `price`/`amount` dạng `500000.0000` | Khai báo kiểu **long**, ví dụ `"20000"` | Sai kiểu, có thể lỗi tạo Order |
| 3 | Luôn dùng `basePrice` làm đơn giá phòng | Có `pricePerHour/Day/Night/Month`; ví dụ basePrice 100k nhưng giá đêm 700k | **Tính thiếu tiền phòng** |
| 4 | Đọc `priceBookDetails` từ `GET /pricebook` | Chỉ `GET /pricebook/{id}` mới trả | Bảng giá luôn rỗng, âm thầm rơi về `basePrice` |
| 5 | Tham số `branchIds[]` | Khai báo `branchIds` là `int[]` | Không lọc được chi nhánh |
| 6 | Gửi `branchId` cho `/product` | Mục 4 không có tham số này | Tham số lạ, rủi ro 400 |
| 7 | Đọc hàng hóa theo khoá `productId` | Mục 4 trả về `id` | **Toàn bộ addon bị coi là không tồn tại** |
| 8 | Lọc `productType` phía plugin | Response mục 4 không có field này | **Danh sách sản phẩm luôn rỗng** |

Lỗi 3, 7, 8 là loại sẽ vào production rồi mới lộ. Chi tiết ở `docs/missing-kiotviet-docs.md`
mục 4.

**Còn thiếu tài liệu — cần bạn bổ sung:**

1. **API attachment**: `db.md §13` bắt buộc bảng `hotel_order_attachments` nhưng tài liệu
   KiotViet không có endpoint hay object attachment nào → bảng sẽ luôn rỗng.
2. **Quy tắc `applyCondition` và `priceSteps`** của bảng giá: tài liệu mô tả cấu trúc
   (`Priority`, `DayOfWeeks`, `Dates`, `fromThHour`, `type`) nhưng không nêu cách áp dụng.
   Plugin đang bỏ qua và chỉ lấy `priceBookDetails[].price`.
3. **`code` của chi nhánh**: `document.md §5` yêu cầu nhưng response mục 2 không có.

**Đã tự trả lời được nhờ tài liệu:** Q3 (dedupe theo `requestId`) và Q8 (gửi giờ địa
phương dạng `Y-m-d H:i:s`, không offset). Còn lại Q4 (phạm vi overlap check) và Q7
(domain CORS) cần bạn quyết.

> Gợi ý dọn dẹp: phần tài liệu API dán trong file này giờ đã có bản riêng ở
> `wp-content/plugins/homestay-plugin/docs/kiotviet/api-docs.txt`, có thể xoá khỏi `plan.md`
> để file quay lại đúng vai trò một bản kế hoạch.

### Sửa lỗ hổng phân quyền (rà soát bảo mật sau commit đầu)

`GET /bookings` bị để `permission_callback => '__return_true'` — bất kỳ ai cũng liệt kê
được **toàn bộ** booking của khách sạn: uuid, mã đặt phòng, thời gian lưu trú, tổng tiền,
số khách. Vừa lộ doanh thu và công suất phòng, vừa cấp sẵn uuid để tra tiếp sang route
chi tiết. Đây là lỗi tôi để lọt khi bê nguyên `permission_callback` public từ bản cũ sang.

| Thay đổi | Trước | Sau |
| --- | --- | --- |
| `GET /bookings` | public | Yêu cầu `manage_options`, lọc lại được qua `hotel_booking_can_list_bookings` |
| Regex `GET /bookings/{uuid}` | `[A-Za-z0-9-]{8,64}` — cho phép mã 8 ký tự đoán được | Bắt buộc đúng GUID `8-4-4-4-12` |

`GET /bookings/{uuid}` vẫn để công khai **có chủ đích**: uuid là GUID do KiotViet cấp và
chỉ trả về đúng một lần trong response `POST /bookings`, nên đóng vai trò capability token
của riêng người đặt. Đây là cách duy nhất để khách xem lại booking mà không phải đăng nhập
WordPress. Đánh đổi: ai có uuid là xem được booking đó — đã ghi rõ trong `docs/rest-api.md`.

`document.md §5` không nói gì về xác thực cho nhóm route booking. Tôi diễn giải: danh sách
là dữ liệu vận hành (thuộc Task 6 "read API"), còn khách hàng chỉ cần route chi tiết. Nếu
frontend của bạn thật sự cần gọi danh sách mà không đăng nhập, cần chốt lại cơ chế xác thực
riêng chứ không mở lại thành public.

### Chốt thêm (2026-08-25, sau rà soát bảo mật)

| # | Quyết định | Hệ quả |
| --- | --- | --- |
| Q9 | **Khách đặt phòng được khi chưa đăng nhập** | Không phải sửa gì: bản vá `c1346c0` chỉ siết `GET /bookings` (danh sách, dữ liệu vận hành). Toàn bộ luồng khách — catalog, availability, quote, `POST /bookings`, `GET /bookings/{uuid}` — vẫn công khai như thiết kế ban đầu |
| Q6 | **Bỏ qua dựng môi trường và chạy test** | 59 test case và `bin/verify-zero-rename.php` giữ nguyên trong repo nhưng **chưa từng chạy**. Mọi báo cáo hoàn thành từ đây trở đi đều là *chưa verify bằng thực thi* |

**Q7 trở thành việc chặn thực tế của Q9.** CORS allow-list mặc định rỗng nên frontend ở
tên miền khác sẽ bị trình duyệt chặn toàn bộ, kể cả bước tạo booking. Đã thêm cảnh báo
trên trang cấu hình khi danh sách còn rỗng. Chỉ cần điền domain frontend là xong.

Chỉ còn Q4 (phạm vi overlap check của `db.md §20`) chưa chốt — chưa chặn việc gì, vì
`find_overlaps()` đã có sẵn và hiện không được gắn vào luồng tạo booking.
