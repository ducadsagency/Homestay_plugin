<?php
/**
 * Autoloader theo quy ước đặt tên file của WordPress.
 *
 *   Hotel_Booking_Order_Repository -> class-hotel-booking-order-repository.php
 *   Hotel_Booking_Transport        -> interface-hotel-booking-transport.php
 *
 * Dùng autoloader thay cho danh sách require_once thủ công để thêm file mới không phải
 * sửa bootstrap, và để plugin chạy được mà không cần `composer install` trên server.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Autoloader {
    private const PREFIX = 'Hotel_Booking_';

    /** Thư mục quét, xếp theo tần suất truy cập. */
    private const DIRECTORIES = [
        'includes/',
        'includes/support/',
        'includes/database/',
        'includes/repository/',
        'includes/kiotviet/',
        'includes/domain/',
        'includes/dto/',
        'includes/rest/',
        'includes/sync/',
        'admin/',
        'public/',
    ];

    public static function register(): void {
        spl_autoload_register([self::class, 'load']);
    }

    public static function load(string $class): void {
        if (!str_starts_with($class, self::PREFIX)) {
            return;
        }
        $slug = str_replace('_', '-', strtolower($class));
        foreach (self::DIRECTORIES as $directory) {
            foreach (['class-', 'interface-'] as $type) {
                $path = HOTEL_BOOKING_DIR . $directory . $type . $slug . '.php';
                if (is_readable($path)) {
                    require_once $path;
                    return;
                }
            }
        }
    }
}
