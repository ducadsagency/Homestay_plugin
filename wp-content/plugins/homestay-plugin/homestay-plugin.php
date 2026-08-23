<?php
/**
 * Plugin Name: Homestay Plugin
 * Description: Đặt phòng đồng bộ KiotViet Hotel.
 * Version: 1.0.1
 * Text Domain: homestay-plugin
 */
defined('ABSPATH') || exit;
define('HOTEL_BOOKING_VERSION', '1.0.1');
define('HOTEL_BOOKING_FILE', __FILE__);
define('HOTEL_BOOKING_DIR', plugin_dir_path(__FILE__));
require_once HOTEL_BOOKING_DIR . 'includes/class-hotel-booking-cart.php';
require_once HOTEL_BOOKING_DIR . 'includes/class-hotel-booking-order-builder.php';
require_once HOTEL_BOOKING_DIR . 'includes/class-hotel-booking-booking-request.php';
require_once HOTEL_BOOKING_DIR . 'includes/class-hotel-booking-webhook.php';
require_once HOTEL_BOOKING_DIR . 'includes/class-hotel-booking-api.php';
require_once HOTEL_BOOKING_DIR . 'includes/class-hotel-booking-plugin.php';
register_activation_hook(__FILE__, ['Hotel_Booking_Plugin', 'activate']);
Hotel_Booking_Plugin::instance();
