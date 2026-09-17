# Báo cáo kết quả Database & Migration

> Output cuối bắt buộc theo `db.md §31`. Chi tiết mapping từng field: `kiotviet-field-mapping.md`.
> Phần chưa dựng được vì thiếu tài liệu: `missing-kiotviet-docs.md`.

## 1. Danh sách table đã tạo

Tất cả dùng prefix động `$wpdb->prefix` (db.md §2), không hard-code `wp_`.

| # | Table | Loại | Nguồn |
| --- | --- | --- | --- |
| 1 | `{prefix}hotel_orders` | Mirror KiotViet | db.md §3 |
| 2 | `{prefix}hotel_order_details` | Mirror KiotViet | db.md §7 |
| 3 | `{prefix}hotel_order_attachments` | Mirror KiotViet | db.md §13 |
| 4 | `{prefix}hotel_sale_channels` | Mirror KiotViet | db.md §14 |
| 5 | `{prefix}hotel_product_cache` | PLUGIN EXTENSION | document.md §4 |
| 6 | `{prefix}hotel_room_class_cache` | PLUGIN EXTENSION | document.md §4 |
| 7 | `{prefix}hotel_booking_intents` | PLUGIN EXTENSION | document.md §4 |
| 8 | `{prefix}hotel_webhook_events` | PLUGIN EXTENSION | document.md §4 |
| 9 | `{prefix}hotel_sync_state` | PLUGIN EXTENSION | document.md §4 |
| 10 | `{prefix}hotel_booking_addons` | PLUGIN EXTENSION | document.md §4 |
| 11 | `{prefix}hotel_plugin_order_discounts` | PLUGIN EXTENSION | document.md §4 |

Định nghĩa: `includes/database/class-hotel-booking-schema.php`.

## 2 & 3. Column của từng table và mapping với field KiotViet

Xem bảng 7 cột đầy đủ ở `kiotviet-field-mapping.md`. Tóm tắt:

| Table | Column từ tài liệu | Column PLUGIN EXTENSION |
| --- | --- | --- |
| `hotel_orders` | 26 | `customerName`, `rawPayload`, `syncedAt` |
| `hotel_order_details` | 25 | `rawPayload`, `syncedAt` |
| `hotel_order_attachments` | 4 | `orderUuid`, `rawPayload` |
| `hotel_sale_channels` | 6 | `rawPayload`, `syncedAt` |
| 7 bảng extension còn lại | 0 | toàn bộ (41 column) |

## 4. Field nào là PLUGIN EXTENSION

Trong bảng mirror có đúng 9 column do plugin thêm:

| Column | Ở bảng | Lý do |
| --- | --- | --- |
| `rawPayload` | orders, order_details, order_attachments, sale_channels | Giữ nguyên JSON gốc để không mất field mới khi KiotViet bổ sung, và để đối soát khi debug |
| `syncedAt` | orders, order_details, sale_channels | Thời điểm plugin ghi mirror, phục vụ vận hành |
| `customerName` | orders | Tên hiển thị được xác minh từ Customer API theo `customerId`; không lưu thêm số điện thoại, email hay địa chỉ |
| `orderUuid` | order_attachments | `db.md §13` yêu cầu ghi rõ đây là PLUGIN EXTENSION vì object attachment trong tài liệu không có field này |

Không có column nào trong nhóm trên được tuyên bố là field của KiotViet.

## 5. DB version

| Mục | Giá trị |
| --- | --- |
| Hằng số | `HOTEL_BOOKING_DB_VERSION` |
| Giá trị hiện tại | `1.1.0` |
| Option lưu trữ | `hotel_booking_db_version` |

## 6. Migration

`includes/database/class-hotel-booking-migrator.php`, đúng luồng `db.md §23`:

```
plugins_loaded / activate
  -> đọc version đã cài
  -> so với version đích
  -> dbDelta toàn bộ schema (idempotent)
  -> chạy fixup còn thiếu theo từng version
  -> CHỈ khi thành công mới update_option
```

| Yêu cầu db.md §23 | Cách đáp ứng |
| --- | --- |
| Không mất dữ liệu | Fixup 1.1.0 sao chép `payload` sang `rawPayload` **trước** khi nới ràng buộc NOT NULL; không bỏ column nào |
| Không drop table khi update | Chỉ dùng `dbDelta` và `ALTER TABLE ... MODIFY` |
| Không chạy lại vô hạn | `version_compare` chặn, thêm transient lock 120 giây chống chạy song song |
| Không tạo duplicate column | `dbDelta` đối chiếu schema hiện có |
| Không tạo dữ liệu demo | Activator chỉ gọi migration |
| Deactivate giữ nguyên data | `Hotel_Booking_Deactivator` chỉ huỷ job đang xếp hàng |

Uninstall: mặc định **giữ nguyên dữ liệu** theo `db.md §26`; chỉ dọn khi option xác nhận
riêng được bật rõ ràng — không có nút UI nào bật cờ đó.

## 7. Index

| Table | Index |
| --- | --- |
| `hotel_orders` | PRIMARY `uuid`; KEY `code`, `customerId`, `customerName`, `branchId`, `status`, `purchaseDate`, `createdDate`, `saleChannelId` |
| `hotel_order_details` | PRIMARY `uuid`; KEY `id`, `orderId`, `orderUuid`, `productId`, `productType`, `counterType`, `branchId`, `parentUuid`, `extraFeeId`, `checkInTime`, `checkOutTime`; KEY `overlap` (`roomId`,`status`,`checkInTime`,`checkOutTime`) |
| `hotel_order_attachments` | PRIMARY `id`; KEY `orderUuid` |
| `hotel_sale_channels` | PRIMARY `id`; KEY `name`, `isActive` |
| `hotel_booking_intents` | PRIMARY `id`; UNIQUE `idempotencyKey`; KEY `state`, `orderUuid` |
| `hotel_webhook_events` | PRIMARY `eventId`; KEY `processedAt`, `receivedAt` |
| `hotel_booking_addons` | PRIMARY `id`; UNIQUE (`orderUuid`,`productId`); KEY `syncState` |
| `hotel_product_cache` / `hotel_room_class_cache` | PRIMARY tổ hợp; KEY `expiresAt` |
| `hotel_sync_state` | PRIMARY `resource` |
| `hotel_plugin_order_discounts` | PRIMARY `id`; KEY `orderUuid`, `ruleCode` |

**Về UNIQUE:** chỉ áp dụng cho `uuid` (orders, order_details) và `id` (sale_channels,
attachments). `db.md §19` cho phép "xem xét unique cho `code`" nhưng cũng yêu cầu nêu rõ
nếu tài liệu không đảm bảo tính duy nhất — tài liệu **không** khẳng định điều đó, nên
`code` chỉ là KEY thường. Index `overlap` phục vụ kiểm tra double-booking của `db.md §20`.

## 8. Những phần chưa thể dựng vì thiếu tài liệu

Xem `missing-kiotviet-docs.md`. Tóm tắt: 9 bảng bị `db.md §21` cấm dựng
(`hotel_branches`, `hotel_rooms`, `hotel_room_classes`, `hotel_prices`, `hotel_time_slots`,
`hotel_promotions`, `hotel_customers`, `hotel_services`, `hotel_extra_fees`) đều **không**
được tạo. Nhóm endpoint catalog (Branch, Room Class, Product, Pricebook) vẫn đang chạy
trên giả định và cần đối chiếu khi có tài liệu.

## 9. Kết quả zero-rename verification

Chạy: `php bin/verify-zero-rename.php`

```
Field KiotViet kiểm tra : 61
Rename count            : 0
Lỗi schema              : 0
KẾT QUẢ: ĐẠT — KiotViet rename count = 0
```

## Xác nhận cuối

| Câu hỏi bắt buộc của db.md §31 | Trả lời |
| --- | --- |
| Có bao nhiêu field lấy trực tiếp từ tài liệu? | **61** (Order 26, Order Detail 25, Sale Channel 6, Attachment 4) |
| Có bao nhiêu field plugin tự bổ sung? | **50** — 9 trong bảng mirror (đã đánh dấu PLUGIN EXTENSION) và 41 trong 7 bảng extension thuần |
| Có field nào bị rename không? | **Không. Rename count = 0.** |

Capitalization đã giữ nguyên: `Description` (chữ D hoa, db.md §14/§29) và toàn bộ camelCase
như `branchId`, `checkInTime`, `parentUuid`, `extraFeeId`, `subTotal`, `totalPayment`,
`discountRatio`, `saleChannelId`, `originVersion`, `isCompletedPayment`.
