<?php
/**
 * Plugin Name: Homestay Plugin
 * Plugin URI:  https://example.com/homestay-plugin
 * Description: Backend đặt phòng đồng bộ KiotViet Hotel. Chỉ cung cấp REST API cho frontend độc lập, không tạo giao diện.
 * Version:     1.2.0
 * Requires at least: 6.0
 * Requires PHP: 8.1
 * Text Domain: homestay-plugin
 * License:     GPL-2.0-or-later
 */
defined('ABSPATH') || exit;

define('HOTEL_BOOKING_VERSION', '1.2.0');
define('HOTEL_BOOKING_DB_VERSION', '1.2.1');
define('HOTEL_BOOKING_FILE', __FILE__);
define('HOTEL_BOOKING_DIR', plugin_dir_path(__FILE__));

/**
 * Chặn sớm trên PHP quá cũ.
 *
 * Code dùng readonly property và constructor promotion (PHP 8.1+). Không có guard này
 * thì site chạy PHP thấp hơn sẽ fatal error trắng trang thay vì báo lỗi rõ ràng.
 */
if (version_compare(PHP_VERSION, '8.1', '<')) {
    add_action('admin_notices', static function (): void {
        echo '<div class="notice notice-error"><p>'
            . esc_html__('Homestay Plugin yêu cầu PHP 8.1 trở lên.', 'homestay-plugin')
            . '</p></div>';
    });
    return;
}

require_once HOTEL_BOOKING_DIR . 'includes/class-hotel-booking-autoloader.php';
Hotel_Booking_Autoloader::register();
require_once HOTEL_BOOKING_DIR . 'includes/functions.php';

register_activation_hook(__FILE__, ['Hotel_Booking_Activator', 'activate']);
register_deactivation_hook(__FILE__, ['Hotel_Booking_Deactivator', 'deactivate']);

Hotel_Booking_Plugin::instance();
