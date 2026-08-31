<?php
/**
 * Định nghĩa schema DB.
 *
 * Nguyên tắc bắt buộc (db.md §1, §28): mọi column lấy từ tài liệu KiotViet phải giữ
 * nguyên 100% tên gốc, kể cả camelCase và capitalization. Mọi column do plugin thêm
 * đều được ghi chú PLUGIN EXTENSION ngay tại dòng khai báo.
 *
 * Bảng mapping đầy đủ: docs/kiotviet-field-mapping.md
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Schema {
    /** Kiểu tiền: db.md §17 cấm tuyệt đối FLOAT. */
    private const MONEY = 'decimal(19,4)';
    private const RATIO = 'decimal(9,4)';

    /** Hậu tố bảng (chưa có prefix WordPress). */
    public const TABLES = [
        'hotel_orders',
        'hotel_order_details',
        'hotel_order_attachments',
        'hotel_sale_channels',
        'hotel_product_cache',
        'hotel_room_class_cache',
        'hotel_booking_intents',
        'hotel_webhook_events',
        'hotel_sync_state',
        'hotel_booking_addons',
        'hotel_plugin_order_discounts',
        // Nhóm hotel_site_*: dữ liệu CỦA WEBSITE, không phải mirror KiotViet.
        'hotel_site_branches',
        'hotel_site_rooms',
        'hotel_site_slots',
        'hotel_site_combo_rules',
        'hotel_site_bookings',
        'hotel_site_booking_slots',
    ];

    /** Tên bảng đầy đủ, luôn dùng prefix động (db.md §2). */
    public static function table(string $suffix): string {
        global $wpdb;
        return $wpdb->prefix . $suffix;
    }

    /** @return array<string,string> suffix => câu CREATE TABLE cho dbDelta. */
    public static function statements(): array {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        $money = self::MONEY;
        $ratio = self::RATIO;
        $out = [];

        // ---- Mirror Order (db.md §3): 26 field KiotViet + 2 PLUGIN EXTENSION ----
        $out['hotel_orders'] = "CREATE TABLE " . self::table('hotel_orders') . " (
uuid char(36) NOT NULL,
customerId bigint unsigned NULL,
purchaseDate datetime NULL,
code varchar(64) NULL,
branchId bigint unsigned NULL,
status int NULL,
modifiedDate datetime NULL,
retailerId bigint unsigned NULL,
discount {$money} NULL,
soldById bigint unsigned NULL,
createdDate datetime NULL,
createdBy bigint unsigned NULL,
createdByName varchar(255) NULL,
modifiedBy bigint unsigned NULL,
discountRatio {$ratio} NULL,
total {$money} NULL,
totalPayment {$money} NULL,
surcharge {$money} NULL,
saleChannelId bigint unsigned NULL,
originVersion varchar(64) NULL,
historyNote text NULL,
isCompletedPayment tinyint(1) NULL,
adultQuantity int NULL,
childQuantity int NULL,
subTotal {$money} NULL,
discountValue {$money} NULL,
rawPayload longtext NULL,
syncedAt datetime NULL,
PRIMARY KEY  (uuid),
KEY code (code),
KEY customerId (customerId),
KEY branchId (branchId),
KEY status (status),
KEY purchaseDate (purchaseDate),
KEY createdDate (createdDate),
KEY saleChannelId (saleChannelId)
) {$charset};";

        // ---- Mirror Order Detail (db.md §7): 25 field KiotViet + 2 PLUGIN EXTENSION ----
        // `id` là id do KiotViet cấp, KHÔNG dùng AUTO_INCREMENT.
        $out['hotel_order_details'] = "CREATE TABLE " . self::table('hotel_order_details') . " (
uuid char(36) NOT NULL,
id bigint unsigned NULL,
orderId bigint unsigned NULL,
productId bigint unsigned NULL,
quantity decimal(19,4) NULL,
price {$money} NULL,
discount {$money} NULL,
createdDate datetime NULL,
discountRatio {$ratio} NULL,
modifiedDate datetime NULL,
orderUuid char(36) NULL,
isDeleted tinyint(1) NULL,
roomId bigint unsigned NULL,
roomName varchar(255) NULL,
checkInTime datetime NULL,
checkOutTime datetime NULL,
status int NULL,
productType int NULL,
counterType int NULL,
retailerId bigint unsigned NULL,
branchId bigint unsigned NULL,
basePrice {$money} NULL,
subTotal {$money} NULL,
parentUuid char(36) NULL,
extraFeeId bigint unsigned NULL,
rawPayload longtext NULL,
syncedAt datetime NULL,
PRIMARY KEY  (uuid),
KEY id (id),
KEY orderId (orderId),
KEY orderUuid (orderUuid),
KEY productId (productId),
KEY productType (productType),
KEY counterType (counterType),
KEY branchId (branchId),
KEY parentUuid (parentUuid),
KEY extraFeeId (extraFeeId),
KEY checkInTime (checkInTime),
KEY checkOutTime (checkOutTime),
KEY overlap (roomId,status,checkInTime,checkOutTime)
) {$charset};";

        // ---- Attachments (db.md §13): 4 field KiotViet + 2 PLUGIN EXTENSION ----
        // orderUuid = PLUGIN EXTENSION: object attachment trong tài liệu KHÔNG có field này.
        $out['hotel_order_attachments'] = "CREATE TABLE " . self::table('hotel_order_attachments') . " (
id bigint unsigned NOT NULL,
attachmentUrl text NULL,
fileName varchar(255) NULL,
createdDate datetime NULL,
orderUuid char(36) NULL,
rawPayload longtext NULL,
PRIMARY KEY  (id),
KEY orderUuid (orderUuid)
) {$charset};";

        // ---- Sale Channel (db.md §14): 6 field KiotViet + 2 PLUGIN EXTENSION ----
        // `Description` giữ nguyên chữ D hoa theo db.md §14/§29.
        $out['hotel_sale_channels'] = "CREATE TABLE " . self::table('hotel_sale_channels') . " (
id bigint unsigned NOT NULL,
name varchar(191) NULL,
isActive tinyint(1) NULL,
createdBy bigint unsigned NULL,
createdDate datetime NULL,
Description text NULL,
rawPayload longtext NULL,
syncedAt datetime NULL,
PRIMARY KEY  (id),
KEY name (name),
KEY isActive (isActive)
) {$charset};";

        return $out + self::extension_statements($charset, $money) + self::site_statements($charset, $money, $ratio);
    }

    /**
     * Bảng PLUGIN EXTENSION (document.md §4). Toàn bộ column ở đây do plugin định nghĩa,
     * không có column nào được coi là field KiotViet.
     *
     * @return array<string,string>
     */
    private static function extension_statements(string $charset, string $money): array {
        $out = [];

        $out['hotel_product_cache'] = "CREATE TABLE " . self::table('hotel_product_cache') . " (
productId bigint unsigned NOT NULL,
branchId bigint unsigned NOT NULL,
payload longtext NOT NULL,
cachedAt datetime NOT NULL,
expiresAt datetime NOT NULL,
PRIMARY KEY  (productId,branchId),
KEY expiresAt (expiresAt)
) {$charset};";

        $out['hotel_room_class_cache'] = "CREATE TABLE " . self::table('hotel_room_class_cache') . " (
roomClassId bigint unsigned NOT NULL,
branchId bigint unsigned NOT NULL,
payload longtext NOT NULL,
cachedAt datetime NOT NULL,
expiresAt datetime NOT NULL,
PRIMARY KEY  (roomClassId,branchId),
KEY expiresAt (expiresAt)
) {$charset};";

        $out['hotel_booking_intents'] = "CREATE TABLE " . self::table('hotel_booking_intents') . " (
id bigint unsigned NOT NULL AUTO_INCREMENT,
idempotencyKey varchar(191) NOT NULL,
requestHash char(64) NOT NULL,
state varchar(16) NOT NULL,
orderUuid char(36) NULL,
response longtext NULL,
attempts int NOT NULL DEFAULT 0,
lastError text NULL,
createdAt datetime NOT NULL,
updatedAt datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY idempotencyKey (idempotencyKey),
KEY state (state),
KEY orderUuid (orderUuid)
) {$charset};";

        // eventId nhận giá trị từ `requestId` của webhook (document.md §11).
        $out['hotel_webhook_events'] = "CREATE TABLE " . self::table('hotel_webhook_events') . " (
eventId varchar(191) NOT NULL,
eventType varchar(64) NOT NULL,
payloadHash char(64) NOT NULL,
payload longtext NOT NULL,
receivedAt datetime NOT NULL,
processedAt datetime NULL,
processError text NULL,
PRIMARY KEY  (eventId),
KEY processedAt (processedAt),
KEY receivedAt (receivedAt)
) {$charset};";

        // cursorValue: document.md §4 gọi là `cursor`, nhưng CURSOR là reserved word MySQL 8.
        $out['hotel_sync_state'] = "CREATE TABLE " . self::table('hotel_sync_state') . " (
resource varchar(64) NOT NULL,
cursorValue varchar(191) NULL,
lastSyncedAt datetime NULL,
lastError text NULL,
PRIMARY KEY  (resource)
) {$charset};";

        $out['hotel_booking_addons'] = "CREATE TABLE " . self::table('hotel_booking_addons') . " (
id bigint unsigned NOT NULL AUTO_INCREMENT,
orderUuid char(36) NOT NULL,
productId bigint unsigned NOT NULL,
quantity int NOT NULL,
unitPrice {$money} NOT NULL,
lineTotal {$money} NOT NULL,
syncState varchar(32) NOT NULL,
createdAt datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY order_product (orderUuid,productId),
KEY syncState (syncState)
) {$charset};";

        $out['hotel_plugin_order_discounts'] = "CREATE TABLE " . self::table('hotel_plugin_order_discounts') . " (
id bigint unsigned NOT NULL AUTO_INCREMENT,
orderUuid char(36) NOT NULL,
ruleCode varchar(64) NOT NULL,
amount {$money} NOT NULL,
meta longtext NULL,
createdAt datetime NOT NULL,
PRIMARY KEY  (id),
KEY orderUuid (orderUuid),
KEY ruleCode (ruleCode)
) {$charset};";

        return $out;
    }

    /**
     * Danh mục và booking của chính website (spec 2026-08-27 §4).
     *
     * Khác hẳn nhóm mirror phía trên: không column nào ở đây đến từ tài liệu KiotViet,
     * nên đặt tên theo quy ước của plugin và được phép đổi khi nghiệp vụ đổi.
     *
     * @return array<string,string>
     */
    private static function site_statements(string $charset, string $money, string $ratio): array {
        /*
         * ENGINE=InnoDB được ép TƯỜNG MINH cho cả sáu bảng dưới đây, không phó mặc cho
         * mặc định của máy chủ.
         *
         * Lý do: màn quản trị danh mục ghi nhiều dòng trong một transaction
         * (START TRANSACTION / COMMIT / ROLLBACK) để giữ bất biến sortOrder là dãy 1..N
         * liên tục — thủng hoặc trùng một số là hỏng luôn định nghĩa "ca liền kề" mà
         * Hotel_Booking_Combo_Pricer và Hotel_Booking_Site_Booking_Service dựa vào.
         *
         * MyISAM KHÔNG báo lỗi khi gặp ba lệnh đó — nó nuốt im lặng rồi chẳng làm gì.
         * Nghĩa là trên một máy chủ đặt default_storage_engine=MyISAM, transaction vẫn
         * "chạy" nhưng ROLLBACK không hoàn lại gì cả: hỏng âm thầm, và tệ hơn không có
         * transaction vì nó tạo cảm giác an toàn giả.
         *
         * Phải đặt NGAY BÂY GIỜ: dbDelta chỉ so cột và chỉ mục, nó KHÔNG bao giờ đổi
         * storage engine của một bảng đã tồn tại. Sáu bảng này chưa từng được tạo ở đâu
         * (nhánh master không có dòng hotel_site nào), nên đây là lần duy nhất đặt được.
         *
         * Mười một bảng gương KiotViet phía trên cố ý KHÔNG đụng tới: chúng đã tồn tại
         * trên các bản cài thật, mà dbDelta không sửa engine của bảng có sẵn — thêm vào
         * đó chỉ tạo ảo giác đã xử lý xong.
         */
        $out = [];

        $out['hotel_site_branches'] = "CREATE TABLE " . self::table('hotel_site_branches') . " (
id bigint unsigned NOT NULL AUTO_INCREMENT,
name varchar(190) NOT NULL,
slug varchar(190) NOT NULL,
kiotvietBranchId bigint unsigned NULL,
sortOrder int NOT NULL DEFAULT 0,
active tinyint(1) NOT NULL DEFAULT 1,
PRIMARY KEY  (id),
UNIQUE KEY slug (slug),
KEY sortOrder (sortOrder)
) ENGINE=InnoDB {$charset};";

        $out['hotel_site_rooms'] = "CREATE TABLE " . self::table('hotel_site_rooms') . " (
id bigint unsigned NOT NULL AUTO_INCREMENT,
branchId bigint unsigned NOT NULL,
name varchar(190) NOT NULL,
slug varchar(190) NOT NULL,
kiotvietRoomClassId bigint unsigned NULL,
accentColor varchar(32) NULL,
sortOrder int NOT NULL DEFAULT 0,
active tinyint(1) NOT NULL DEFAULT 1,
PRIMARY KEY  (id),
UNIQUE KEY branch_slug (branchId,slug),
KEY branchId (branchId),
KEY sortOrder (sortOrder)
) ENGINE=InnoDB {$charset};";

        // startMinute/endMinute là phút tính từ 00:00. Ca qua đêm có endMinute <= startMinute
        // và crossesMidnight = 1, nên không phải phân tích chuỗi giờ lúc tính toán.
        $out['hotel_site_slots'] = "CREATE TABLE " . self::table('hotel_site_slots') . " (
id bigint unsigned NOT NULL AUTO_INCREMENT,
roomId bigint unsigned NOT NULL,
label varchar(190) NOT NULL,
startMinute smallint unsigned NOT NULL,
endMinute smallint unsigned NOT NULL,
crossesMidnight tinyint(1) NOT NULL DEFAULT 0,
isOvernight tinyint(1) NOT NULL DEFAULT 0,
price {$money} NOT NULL,
sortOrder int NOT NULL DEFAULT 0,
active tinyint(1) NOT NULL DEFAULT 1,
PRIMARY KEY  (id),
KEY roomId (roomId),
KEY room_order (roomId,sortOrder)
) ENGINE=InnoDB {$charset};";

        $out['hotel_site_combo_rules'] = "CREATE TABLE " . self::table('hotel_site_combo_rules') . " (
id bigint unsigned NOT NULL AUTO_INCREMENT,
scope varchar(16) NOT NULL,
refId bigint unsigned NOT NULL DEFAULT 0,
slotCount tinyint unsigned NOT NULL,
discountPercent {$ratio} NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY scope_ref_count (scope,refId,slotCount)
) ENGINE=InnoDB {$charset};";

        $out['hotel_site_bookings'] = "CREATE TABLE " . self::table('hotel_site_bookings') . " (
uuid char(36) NOT NULL,
code varchar(32) NOT NULL,
branchId bigint unsigned NOT NULL,
customerName varchar(190) NOT NULL,
phone varchar(32) NOT NULL,
email varchar(190) NULL,
note text NULL,
adultQuantity smallint unsigned NOT NULL DEFAULT 1,
childQuantity smallint unsigned NOT NULL DEFAULT 0,
checkInTime datetime NOT NULL,
checkOutTime datetime NOT NULL,
subtotal {$money} NOT NULL,
discount {$money} NOT NULL,
total {$money} NOT NULL,
status varchar(16) NOT NULL,
linesSnapshot longtext NULL,
kiotvietOrderUuid char(36) NULL,
syncError text NULL,
idempotencyKey varchar(64) NOT NULL,
requestHash char(64) NOT NULL DEFAULT '',
reconcileAttempts smallint unsigned NOT NULL DEFAULT 0,
createdAt datetime NOT NULL,
updatedAt datetime NOT NULL,
PRIMARY KEY  (uuid),
UNIQUE KEY code (code),
UNIQUE KEY idempotencyKey (idempotencyKey),
KEY status (status),
KEY branchId (branchId),
KEY checkInTime (checkInTime),
KEY phone (phone)
) ENGINE=InnoDB {$charset};";

        // UNIQUE (roomId, slotId, slotDate) là cơ chế chống đặt trùng DUY NHẤT.
        // Không có khoá ứng dụng nào ở tầng PHP; hai request đồng thời do MySQL phân xử.
        $out['hotel_site_booking_slots'] = "CREATE TABLE " . self::table('hotel_site_booking_slots') . " (
id bigint unsigned NOT NULL AUTO_INCREMENT,
bookingUuid char(36) NOT NULL,
roomId bigint unsigned NOT NULL,
slotId bigint unsigned NOT NULL,
slotDate date NOT NULL,
price {$money} NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY room_slot_date (roomId,slotId,slotDate),
KEY bookingUuid (bookingUuid),
KEY slotDate (slotDate)
) ENGINE=InnoDB {$charset};";

        return $out;
    }
}
