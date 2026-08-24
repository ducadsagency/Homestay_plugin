# Kế hoạch backend plugin Homestay theo KiotViet

> Tài liệu này thay thế các kế hoạch UI trước đó. Phase hiện tại chỉ hoàn thiện backend/plugin để frontend độc lập gọi REST API; không tạo HTML, CSS, JavaScript, shortcode giao diện hay trang WordPress.

**Mục tiêu:** Xây dựng các API, dữ liệu mirror và business logic ổn định tại wp-content/plugins/homestay-plugin/ để frontend có thể tự dựng danh sách chi nhánh, phòng/hạng phòng, giá, trạng thái, menu, cart và trang xác nhận mà không sửa core backend.

**Luồng đích**

    Frontend khách hàng
            ↓
    REST API / DTO công khai
            ↓
    Homestay Plugin
            ↓
    Business Logic + cache/mirror/sync
            ↓
    KiotViet Hotel

## 1. Quyết định và giới hạn

- Thư mục plugin duy nhất: wp-content/plugins/homestay-plugin/.
- KiotViet Hotel là nguồn chuẩn cho branch, Room Class, sản phẩm, bảng giá, availability và Order.
- Plugin dùng PublicApiKey; không trả key/secret trong REST response, log hoặc error message.
- Mọi bảng dùng $wpdb->prefix. Migration idempotent; deactivate không DROP table hoặc xóa data.
- Một booking có thể có nhiều Room Class với quantity, nhưng chỉ một branchId, counterType, checkInTime và checkOutTime. Context khác tạo Order khác.
- Khách không chọn roomId trước khi tạo Order; KiotViet tự gán phòng vật lý.
- customerName và phone là bắt buộc ở API create booking.
- Selected/Đang chọn chỉ là UI state; backend không trả nó như trạng thái lưu trữ và không lưu database.
- Booking không tin price, total, discount, status hay version do frontend gửi. Backend đọc lại KiotViet trước khi tạo Order.
- Idempotency-Key bắt buộc cho create booking.
- WordPress không update/cancel Order ở phase này. Webhook/API sync là nguồn cập nhật trạng thái.
- counterType giữ nguyên: 1 giờ, 2 ngày, 3 đêm. Giá trị 4 chỉ mirror/read-only khi KiotViet trả về.

## 2. Điều kiện quan trọng cho menu/sản phẩm mua thêm

Tài liệu KiotViet được cung cấp có:

- GET /public/product để lấy hàng hóa/dịch vụ, gồm productId, code, name, categoryId, categoryName, description, unit, productImages và basePrice.
- Pricebook để kiểm tra giá.
- POST /public/order chỉ công bố payload booking với roomClasses[] và payment; không công bố field dòng sản phẩm/menu mua thêm.

Vì vậy plugin **không được tự bịa** một field như products, menuItems hoặc orderDetails trong payload POST /public/order.

Phase này vẫn chuẩn bị đầy đủ:

1. API danh sách menu/sản phẩm.
2. API quote cộng tiền phòng, menu và khuyến mại.
3. Request contract nhận addonItems.
4. Validation product, quantity và giá server-side.
5. Extension table lưu selection đã xác thực liên kết với orderUuid.

Tuy nhiên, adapter gửi addonItems vào KiotViet chỉ được bật khi có endpoint/payload KiotViet chính thức cho dòng sản phẩm trong Order. Trước thời điểm đó, response create booking phải nêu rõ addonSyncState = pending_contract, không được báo sai rằng menu đã nằm trong Order KiotViet.

## 3. Quy tắc dữ liệu KiotViet

KiotViet rename count = 0. Không đổi camelCase/capitalization sang snake_case.

| Entity | Field KiotViet phải giữ nguyên |
| --- | --- |
| Booking request | phone, customerName, email, checkInTime, checkOutTime, counterType, branchId, adultQuantity, childQuantity, note, roomClasses, payment |
| Room Class | id, quantity, price, note, version |
| Product | productId, code, name, categoryId, categoryName, description, unit, productImages, basePrice |
| Order | uuid, customerId, purchaseDate, code, branchId, status, modifiedDate, retailerId, discount, soldById, createdDate, createdBy, createdByName, modifiedBy, discountRatio, total, totalPayment, surcharge, saleChannelId, originVersion, historyNote, isCompletedPayment, adultQuantity, childQuantity, subTotal, discountValue |
| Order Detail | id, orderId, uuid, productId, quantity, price, discount, createdDate, discountRatio, modifiedDate, orderUuid, isDeleted, roomId, roomName, checkInTime, checkOutTime, status, productType, counterType, retailerId, branchId, basePrice, subTotal, parentUuid, extraFeeId |
| Sale Channel | id, name, isActive, createdBy, createdDate, Description |

Order status: 1 đã đặt, 2 hoàn thành, 3 đã hủy, 4 chưa xác nhận.

Order Detail status: 1 đã đặt, 2 đã nhận phòng, 3 đã trả phòng, 4 đã hủy, 5 chưa xác nhận.

productType: 2 hàng hóa, 3 dịch vụ, 6 hạng phòng, 7 phụ phí.

## 4. Dữ liệu mirror và PLUGIN EXTENSION

| Bảng | Mục đích |
| --- | --- |
| {prefix}hotel_orders | Mirror Order KiotViet; uuid unique, indexes code/customerId/branchId/status/purchaseDate/createdDate/saleChannelId |
| {prefix}hotel_order_details | Mirror Order Detail; uuid unique, indexes orderUuid/orderId/roomId+status+checkInTime+checkOutTime/productId/productType/counterType/branchId |
| {prefix}hotel_sale_channels | Mirror Sale Channel; id unique, index isActive |
| {prefix}hotel_product_cache | PLUGIN EXTENSION cache Product/Pricebook: productId, branchId, payload, cachedAt, expiresAt |
| {prefix}hotel_room_class_cache | PLUGIN EXTENSION cache Room Class/availability: roomClassId, branchId, payload, cachedAt, expiresAt |
| {prefix}hotel_booking_intents | PLUGIN EXTENSION idempotency: idempotencyKey, requestHash, state, orderUuid, createdAt, updatedAt |
| {prefix}hotel_webhook_events | PLUGIN EXTENSION dedupe: eventId, eventType, payloadHash, receivedAt, processedAt, processError |
| {prefix}hotel_sync_state | PLUGIN EXTENSION checkpoint: resource, cursor, lastSyncedAt, lastError |
| {prefix}hotel_booking_addons | PLUGIN EXTENSION: orderUuid, productId, quantity, unitPrice, lineTotal, syncState, createdAt. Không phải schema KiotViet |
| {prefix}hotel_plugin_order_discounts | PLUGIN EXTENSION: orderUuid, ruleCode, amount, meta, createdAt |

Tiền dùng DECIMAL; thời gian dùng DATETIME; boolean dùng TINYINT(1). Không tạo calendar cell hàng loạt.

## 5. Public REST contract

Mọi response dùng DTO ổn định. Frontend không đọc trực tiếp database table hoặc raw KiotViet payload.

| Route | Input | Response chính |
| --- | --- | --- |
| GET /hotel-booking/v1/branches | không | items: id, name, code, address, isActive |
| GET /hotel-booking/v1/room-classes | branchId | items: id, name, description, images, basePrice, productType |
| GET /hotel-booking/v1/availability | branchId, counterType, checkInTime, checkOutTime | items: roomClassId, name, images, availableQuantity, price, version, status, promotion |
| GET /hotel-booking/v1/products | branchId, productTypes=2,3, categoryId?, search? | items: productId, code, name, description, unit, images, price, available, productType |
| POST /hotel-booking/v1/quote | booking context, roomClasses[], addonItems[] | roomSubtotal, addonSubtotal, promotionDiscount, total, lines, expiresAt |
| POST /hotel-booking/v1/bookings | customerName, phone, context, roomClasses[], addonItems[], payment?; Idempotency-Key | order uuid/code/status, financial totals, addonSyncState |
| GET /hotel-booking/v1/bookings/{uuid} | uuid | booking header, order status, details, addon lines, totals |
| GET /hotel-booking/v1/bookings | branchId?, status?, createdFrom?, createdTo?, cursor? | paginated booking summaries |
| POST /hotel-booking/v1/webhook | KiotViet signed raw body | HTTP 200 after dedupe/enqueue |

### 5.1 DTO trạng thái cho frontend

- status chỉ có booked, available hoặc unavailable, suy ra từ response KiotViet/availability.
- selected không nằm trong response persistent; frontend tự gán khi người dùng chọn.
- promotion là object pricing/UI: ruleCode, label, amount, percent, appliesTo, expiresAt. Không phải Order status.
- price là giá server xác minh tại thời điểm query; quote trả expiresAt để frontend biết cần refresh.

### 5.2 Contract create booking

Body chỉ nhận selection, không nhận money/status từ frontend:

    {
      customerName,
      phone,
      email?,
      branchId,
      counterType,
      checkInTime,
      checkOutTime,
      adultQuantity?,
      childQuantity?,
      note?,
      roomClasses: [{ id, quantity, note? }],
      addonItems: [{ productId, quantity }],
      payment?: { method, amount }
    }

Server trả:

    {
      order: { uuid, code, status },
      pricing: { roomSubtotal, addonSubtotal, promotionDiscount, total, totalPayment },
      addonSyncState,
      createdAt
    }

Khác Idempotency-Key hoặc thiếu key: HTTP 400. Cùng key với body hash khác: HTTP 409. Cùng key/body đã thành công: trả response cũ, không gọi KiotViet lần hai. Hết phòng/giá-version thay đổi: HTTP 409 và trả roomClasses/product conflict cụ thể.

## 6. Business logic

1. Parse và validate request: customerName/phone bắt buộc; checkOutTime > checkInTime; counterType 1-3; quantity nguyên dương; payment method chỉ cash/card/transfer.
2. Khóa logic idempotency theo key + canonical request hash.
3. Tải lại branch, Room Class availability/version/price và Product/Pricebook từ KiotViet.
4. Xác minh quantity Room Class không vượt availableQuantity; product phải active/allowsSale và quantity hợp lệ.
5. Tính roomSubtotal, addonSubtotal, promotionDiscount và total phía server. Client price/total/discount bị loại bỏ.
6. Xây payload KiotViet chỉ với field tài liệu công bố: phone, customerName, email, checkInTime, checkOutTime, counterType, branchId, adultQuantity, childQuantity, note, roomClasses, payment.
7. POST /public/order. Thành công thì upsert Order, Order Detail, Sale Channel.
8. Lưu addon selection đã tính giá vào hotel_booking_addons với syncState pending_contract hoặc synced sau khi có adapter KiotViet chính thức.
9. Hoàn tất idempotency intent và trả DTO. Nếu bước KiotViet lỗi, không ghi Order local giả và cho phép retry an toàn.

## 7. Webhook và sync

Webhook xác minh:

    signature = HMAC_SHA256(data + timestamp + retailerCode + secretKey, secretKey)

- Kiểm x-signature bằng hash_equals và x-timestamp trong cửa sổ 5 phút.
- Dedupe eventId; nếu event không có ID thì eventType + payloadHash.
- Hỗ trợ ORDER_CREATED, ORDER_UPDATED, ORDER_CANCELLED.
- Handler chỉ ghi event/enqueue và trả 200 nhanh.
- Worker dùng Action Scheduler; fallback WP-Cron. Worker tải lại Order từ KiotViet, upsert mirror và cập nhật sync state.
- API booking/availability đọc KiotViet hoặc cache có TTL ngắn; cache bị invalidated sau event Order.

## 8. Cấu trúc backend

| File | Trách nhiệm |
| --- | --- |
| homestay-plugin.php | constants, load classes, activation/deactivation |
| includes/class-hotel-booking-plugin.php | routes, hooks, dependency wiring |
| includes/class-hotel-booking-api.php | HTTP KiotViet, endpoint allow-list, lỗi sạch |
| includes/class-hotel-booking-catalog.php (tạo) | DTO Branch/Room Class/Product/Pricebook/availability |
| includes/class-hotel-booking-cart.php | context invariant và aggregate room/addon selection |
| includes/class-hotel-booking-booking-request.php | parse/validate public request |
| includes/class-hotel-booking-quote-service.php (tạo) | revalidate và tính các totals |
| includes/class-hotel-booking-order-builder.php | build payload POST /public/order |
| includes/class-hotel-booking-repository.php (tạo) | dbDelta, upsert, idempotency, cache |
| includes/class-hotel-booking-sync.php (tạo) | background sync và cache invalidation |
| includes/class-hotel-booking-webhook.php | HMAC/timestamp/dedupe |
| includes/class-hotel-booking-admin.php (tạo) | API setting và sync read-only |
| tests/unit/*.php (tạo) | unit/contract test backend |

Không sửa assets/calendar.js, assets/calendar.css và không thêm view/shortcode/UI trong phase này.

## 9. Task triển khai theo TDD

### Task 1: Nền tảng test, version và migrations

- [ ] Viết test fail với prefix abc_, activate hai lần, deactivate không DROP table.
- [ ] Tạo HOTEL_BOOKING_DB_VERSION, dbDelta cho bảng phần 4 và repository SQL dùng $wpdb->prepare().
- [ ] Test DECIMAL/DATETIME/index và migration idempotent.
- [ ] Commit: feat(hotel-booking): thêm migration backend idempotent.

### Task 2: KiotViet catalog adapter

- [ ] Viết transport fake test PublicApiKey, branches(), room_classes(), products(), pricebook() và lỗi không lộ secret.
- [ ] Thêm allow-list GET /public/branches, GET /public/room-class, GET /public/product và Pricebook chính thức.
- [ ] Chuẩn hóa DTO branch, Room Class, product, price và cache TTL.
- [ ] Commit: feat(hotel-booking): thêm catalog KiotViet cho backend.

### Task 3: Availability, promotion và products API

- [ ] Viết contract test cho branches, room-classes, availability, products với input sai/trống.
- [ ] Expose bốn GET route phần 5; validate/sanitize query; trả fields whitelist.
- [ ] Tính status booked/available/unavailable từ KiotViet. selected không có trong data persistent.
- [ ] Expose promotion object extension, chỉ khi server xác minh rule; không đổi Order status.
- [ ] Commit: feat(hotel-booking): thêm API catalog và availability.

### Task 4: Quote service

- [ ] Viết test fail: client price/total/discount bị bỏ qua; nhiều Room Class cùng context cộng đúng; addon product inactive/sai giá bị từ chối.
- [ ] Tạo QuoteService::quote(BookingRequest): QuoteResult với roomSubtotal, addonSubtotal, promotionDiscount, total, lines, expiresAt.
- [ ] POST quote re-fetch Room Class/Product/Pricebook, tính tất cả money server-side.
- [ ] Commit: feat(hotel-booking): thêm báo giá booking an toàn.

### Task 5: Tạo Order chống trùng

- [ ] Viết test fail customerName/phone thiếu, Idempotency-Key thiếu, conflict quantity, retry cùng key và reuse key/body khác.
- [ ] BookingRequest validate body; Cart chỉ chấp nhận một context và nhiều Room Class/addon item.
- [ ] Claim intent, quote/revalidate lại, build roomClasses[] KiotViet đúng tên field và POST /public/order.
- [ ] Mirror response; không truyền addonItems vào KiotViet khi API chưa công bố contract; lưu extension addon với pending_contract.
- [ ] Commit: feat(hotel-booking): tạo booking backend chống trùng.

### Task 6: Booking read API và sync

- [ ] Viết test GET bookings/{uuid}, list filter/cursor và mapping Order/Detail status.
- [ ] Expose read API chỉ từ mirror/cache đã sync; escape/whitelist response.
- [ ] Implement worker upsert Order/Detail/Sale Channel, sync checkpoint và cache invalidation.
- [ ] Commit: feat(hotel-booking): thêm API booking và sync.

### Task 7: Webhook hardening và admin vận hành

- [ ] Viết test HMAC hợp lệ, signature sai, timestamp hết hạn, event lặp và HTTP 200 nhanh.
- [ ] Implement webhook verify/dedupe/enqueue; Action Scheduler fallback WP-Cron.
- [ ] Thêm settings PublicApiKey/webhook secret và sync-now với manage_options + nonce; không tạo CRUD booking.
- [ ] Commit: feat(hotel-booking): hoàn thiện webhook và vận hành backend.

### Task 8: Verification backend

- [ ] PHP lint toàn plugin, unit/contract test, git diff --check.
- [ ] WordPress sạch prefix abc_: activate hai lần/deactivate và data còn nguyên.
- [ ] Fake KiotViet integration: branch, Room Class, product, Pricebook, quote, nhiều Room Class, addon, conflict, idempotency, webhook create/update/cancel.
- [ ] Quét zero-rename với field phần 3; kết quả bắt buộc KiotViet rename count = 0.
- [ ] Không chạy/không thêm HTML, CSS, JS, calendar, form, popup, responsive hay giao diện menu.

## 10. Nghiệm thu

| Tình huống | Kết quả |
| --- | --- |
| Frontend gọi catalog | nhận branch, Room Class, product/menu, ảnh, giá, availability và promotion DTO |
| Frontend tự cộng | quote trả đủ roomSubtotal, addonSubtotal, promotionDiscount, total và từng line |
| selected | chỉ frontend quản lý, không có database write |
| Booking nhiều phòng | một Order, nhiều roomClasses[] cùng context |
| customerName/phone thiếu | HTTP 400 |
| Client gửi money giả | backend bỏ qua và quote lại KiotViet |
| Hết phòng/giá đổi | HTTP 409, không partial Order |
| Retry | một Order duy nhất trên một Idempotency-Key/body |
| Webhook | event hợp lệ làm dữ liệu mới; event sai/trùng không gây sync sai |
| Addon | catalog/quote/selection extension hoạt động; không khẳng định addon đã vào KiotViet Order khi thiếu endpoint chính thức |
| UI | không có HTML/CSS/JS mới trong phase này |

## 11. Đối chiếu bắt buộc với tài liệu KiotViet

Phần này là checklist bắt buộc khi triển khai. Nếu tài liệu KiotViet và yêu cầu plugin khác nhau, chỉ thêm quy tắc ở lớp REST Homestay; không đổi tên field hoặc tự mở rộng payload KiotViet.

| Nội dung | Quy tắc triển khai đã chốt |
| --- | --- |
| Xác thực API | Mọi request KiotViet dùng `PublicApiKey` và `Accept: application/json`; key/secret không xuất hiện trong REST response, log hoặc error message. |
| Endpoint KiotViet | Chỉ gọi endpoint tài liệu đã công bố: Branch, Room Class, Product, Pricebook, Order, Order list và Sale Channel. Không cho frontend truyền URL KiotViet. |
| Tạo Order | `POST /public/order` chỉ nhận field công bố: `phone`, `customerName`, `email`, `checkInTime`, `checkOutTime`, `counterType`, `branchId`, `adultQuantity`, `childQuantity`, `note`, `roomClasses`, `payment`. |
| customerName | KiotViet ghi optional, nhưng REST Homestay bắt buộc cùng `phone`; backend luôn gửi `customerName` hợp lệ sang KiotViet. |
| Tiền và version | Frontend không có quyền quyết định `price`, `total`, `discount`, `status`, `version`; Quote/Booking phải đọc lại KiotViet trước khi tính hoặc tạo Order. |
| Menu/addon | Chỉ đọc Product/Pricebook để catalog và quote. Không gửi `addonItems`, `products` hay `orderDetails` vào `POST /public/order` khi KiotViet chưa công bố contract tạo dòng sản phẩm. |
| Addon response | Khi Order phòng tạo thành công, lưu addon trong extension table và trả `addonSyncState: pending_contract`; không được báo addon đã nằm trong Order KiotViet. |
| Nhiều phòng | Một Order có thể có nhiều phần tử `roomClasses[]`, nhưng chỉ một `branchId`, `counterType`, `checkInTime`, `checkOutTime`; `roomId` do KiotViet gán sau khi tạo. |
| Trạng thái frontend | Chỉ trả `available`, `booked`, `unavailable`; `selected` là state phía frontend, không ghi database. Promotion là object giá, không phải Order status. |
| Idempotency | `Idempotency-Key` là bắt buộc. Claim bằng unique key; body hash khác trả HTTP 409, request thành công cùng key/body trả response cũ, request đang xử lý trả HTTP 409. |
| Webhook | Xác thực raw body bằng `x-signature`/`x-timestamp`, HMAC-SHA256 theo `data + timestamp + retailerCode + secretKey`; dedupe theo `requestId`; xử lý `ORDER_CREATED`, `ORDER_UPDATED`, `ORDER_CANCELLED`. |
| Webhook performance | Handler chỉ validate, dedupe, lưu/enqueue rồi trả HTTP 200 trong dưới 3 giây. Worker đồng bộ lại Order và invalid cache availability. |
| Field mirror | KiotViet rename count = 0: giữ nguyên camelCase/capitalization cho Order, Order Detail, Product và Sale Channel. Extension table mới được phép dùng schema plugin riêng. |
| counterType | Cho tạo booking với 1 (giờ), 2 (ngày), 3 (đêm). Giá trị 4 chỉ mirror/read-only nếu KiotViet trả về. |
| Cập nhật/hủy | WordPress không gọi update/cancel Order trong phase này vì tài liệu được cung cấp chưa có API phù hợp; trạng thái chỉ cập nhật qua read API và webhook/sync. |
