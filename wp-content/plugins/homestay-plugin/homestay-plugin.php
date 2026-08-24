<?php
/**
 * Plugin Name: Homestay Plugin
 * Description: Đặt phòng đồng bộ KiotViet Hotel.
 * Version: 1.1.0
 * Text Domain: homestay-plugin
 */
defined('ABSPATH') || exit;

define('HOTEL_BOOKING_VERSION', '1.1.0');
define('HOTEL_BOOKING_DB_VERSION', '1.0.0');
define('HOTEL_BOOKING_FILE', __FILE__);
define('HOTEL_BOOKING_DIR', plugin_dir_path(__FILE__));

foreach ([
    'class-hotel-booking-cart.php', 'class-hotel-booking-booking-request.php', 'class-hotel-booking-order-builder.php',
    'class-hotel-booking-webhook.php', 'class-hotel-booking-api.php', 'class-hotel-booking-catalog.php',
    'class-hotel-booking-quote-service.php', 'class-hotel-booking-repository.php', 'class-hotel-booking-sync.php',
    'class-hotel-booking-plugin.php',
] as $file) require_once HOTEL_BOOKING_DIR . 'includes/' . $file;

register_activation_hook(__FILE__, ['Hotel_Booking_Plugin', 'activate']);
Hotel_Booking_Plugin::instance();
