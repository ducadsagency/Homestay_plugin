<?php
/**
 * Kiểm tra bắt buộc theo db.md §28 và §31.9.
 *
 * Mục tiêu: KiotViet field rename count = 0. Script fail (exit 1) nếu:
 *   1. thiếu bất kỳ field nào tài liệu đã công bố;
 *   2. xuất hiện biến thể snake_case của một field KiotViet trong schema.
 *
 * Chạy được độc lập, không cần WordPress: chỉ đọc file schema dưới dạng văn bản.
 *
 * Dùng: php bin/verify-zero-rename.php
 */

$root = dirname(__DIR__);
$schemaFile = $root . '/includes/database/class-hotel-booking-schema.php';
if (!is_readable($schemaFile)) {
    fwrite(STDERR, "Không đọc được file schema: {$schemaFile}\n");
    exit(1);
}
$schema = (string) file_get_contents($schemaFile);

/** Field theo tài liệu — db.md §3, §7, §13, §14. */
$expected = [
    'hotel_orders' => [
        'uuid', 'customerId', 'purchaseDate', 'code', 'branchId', 'status', 'modifiedDate',
        'retailerId', 'discount', 'soldById', 'createdDate', 'createdBy', 'createdByName',
        'modifiedBy', 'discountRatio', 'total', 'totalPayment', 'surcharge', 'saleChannelId',
        'originVersion', 'historyNote', 'isCompletedPayment', 'adultQuantity', 'childQuantity',
        'subTotal', 'discountValue',
    ],
    'hotel_order_details' => [
        'id', 'orderId', 'uuid', 'productId', 'quantity', 'price', 'discount', 'createdDate',
        'discountRatio', 'modifiedDate', 'orderUuid', 'isDeleted', 'roomId', 'roomName',
        'checkInTime', 'checkOutTime', 'status', 'productType', 'counterType', 'retailerId',
        'branchId', 'basePrice', 'subTotal', 'parentUuid', 'extraFeeId',
    ],
    'hotel_order_attachments' => ['id', 'attachmentUrl', 'fileName', 'createdDate'],
    'hotel_sale_channels' => ['id', 'name', 'isActive', 'createdBy', 'createdDate', 'Description'],
];

/** Biến thể bị cấm — chép đúng danh sách db.md §28. */
$forbidden = [
    'branch_id', 'customer_id', 'purchase_date', 'created_at', 'updated_at',
    'check_in_time', 'check_out_time', 'room_id', 'product_id', 'product_type',
    'counter_type', 'base_price', 'sub_total', 'total_payment', 'discount_ratio',
    'sale_channel_id', 'parent_uuid', 'extra_fee_id', 'created_date', 'modified_date',
    'retailer_id', 'sold_by_id', 'created_by', 'modified_by', 'created_by_name',
    'is_deleted', 'is_active', 'is_completed_payment', 'adult_quantity', 'child_quantity',
    'discount_value', 'order_uuid', 'order_id', 'room_name', 'attachment_url', 'file_name',
    'origin_version', 'history_note', 'sale_channel', 'description',
];

$errors = [];
$fieldCount = 0;

foreach ($expected as $table => $fields) {
    if (!preg_match('/CREATE TABLE " \. self::table\(\'' . preg_quote($table, '/') . '\'\) \. " \((.*?)\n\) /s', $schema, $match)) {
        $errors[] = "Không tìm thấy định nghĩa bảng {$table}.";
        continue;
    }
    $body = $match[1];
    foreach ($fields as $field) {
        $fieldCount++;
        // Column phải xuất hiện đúng tên, ở đầu dòng, khớp phân biệt hoa thường.
        if (!preg_match('/^' . preg_quote($field, '/') . '\s+/m', $body)) {
            $errors[] = "Bảng {$table}: thiếu column `{$field}` hoặc bị đổi tên.";
        }
    }
}

// Quét toàn bộ schema tìm biến thể snake_case của field KiotViet.
$renames = [];
foreach ($forbidden as $variant) {
    // Phân biệt hoa thường: `Description` (đúng tài liệu) khác `description` (rename).
    if (preg_match('/^' . preg_quote($variant, '/') . '\s+/m', $schema)) {
        $renames[] = $variant;
    }
}

echo "== Kiểm tra zero-rename (db.md §28) ==\n";
echo 'Field KiotViet kiểm tra: ' . $fieldCount . "\n";
echo 'Rename count: ' . count($renames) . "\n";

if ($renames !== []) {
    echo "Phát hiện column bị đổi tên:\n";
    foreach ($renames as $variant) {
        echo '  - ' . $variant . "\n";
    }
}
if ($errors !== []) {
    echo "Lỗi schema:\n";
    foreach ($errors as $error) {
        echo '  - ' . $error . "\n";
    }
}

if ($renames !== [] || $errors !== []) {
    echo "KẾT QUẢ: THẤT BẠI — task chưa hoàn thành (db.md §28).\n";
    exit(1);
}

echo "KẾT QUẢ: ĐẠT — KiotViet rename count = 0.\n";
exit(0);
