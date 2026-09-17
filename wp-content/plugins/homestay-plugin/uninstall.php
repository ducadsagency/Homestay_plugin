<?php
/**
 * Gỡ cài đặt plugin.
 *
 * db.md §26: MẶC ĐỊNH GIỮ DỮ LIỆU. Không tự xoá khi chưa có xác nhận rõ ràng.
 *
 * Chỉ khi quản trị viên chủ động bật option `hotel_booking_delete_data_on_uninstall`
 * thì bảng và option mới bị xoá. Không có UI nào bật cờ này — phải đặt bằng WP-CLI
 * hoặc code, để không ai xoá nhầm dữ liệu booking thật.
 */
defined('WP_UNINSTALL_PLUGIN') || exit;

if (!get_option('hotel_booking_delete_data_on_uninstall', false)) {
    // Giữ nguyên toàn bộ bảng mirror, cấu hình và lịch sử đồng bộ.
    return;
}

global $wpdb;

// Giữ đồng bộ với Hotel_Booking_Schema::TABLES. Cố ý liệt kê tường minh ở đây vì
// uninstall.php không nạp autoloader của plugin.
$tables = [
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
];
foreach ($tables as $suffix) {
    $table = $wpdb->prefix . $suffix;
    $wpdb->query("DROP TABLE IF EXISTS `{$table}`");
}

foreach ([
    'hotel_booking_db_version',
    'hotel_booking_public_api_key',
    'hotel_booking_webhook',
    'hotel_booking_cors_origins',
    'hotel_booking_kiotviet_timezone',
    'hotel_booking_promotion_rules',
    'hotel_booking_last_error',
    'hotel_booking_cache_epoch',
    'hotel_booking_delete_data_on_uninstall',
] as $option) {
    delete_option($option);
}
