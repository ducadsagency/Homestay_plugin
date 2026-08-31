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
    // Nhóm hotel_site_*: dữ liệu CỦA WEBSITE (nguồn sự thật của luồng đặt phòng mới).
    // Cờ delete_data đã bật nghĩa là chủ site chấp nhận mất cả dữ liệu này.
    'hotel_site_branches',
    'hotel_site_rooms',
    'hotel_site_slots',
    'hotel_site_combo_rules',
    'hotel_site_bookings',
    'hotel_site_booking_slots',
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
    'hotel_booking_site_seeded',
    'hotel_booking_delete_data_on_uninstall',
] as $option) {
    delete_option($option);
}

// Bộ đếm rate limit (hb_rl_<md5>_<cửa sổ>) tên sinh động nên không liệt kê được từng cái.
// Bình thường chúng tự dọn theo cửa sổ; ở đây quét nốt phần còn treo của cửa sổ hiện tại.
$wpdb->query($wpdb->prepare(
    "DELETE FROM `{$wpdb->options}` WHERE option_name LIKE %s",
    $wpdb->esc_like('hb_rl_') . '%'
));
delete_transient('hotel_booking_migration_lock');
