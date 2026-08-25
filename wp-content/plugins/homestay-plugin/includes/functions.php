<?php
/**
 * Helper thủ tục theo convention `includes/functions.php` mà document.md yêu cầu.
 *
 * Cố ý giữ mỏng: mọi logic thật nằm ở class trong includes/domain, includes/rest...
 * Đây chỉ là các lối tắt tiện dụng cho code bên ngoài plugin.
 */
defined('ABSPATH') || exit;

if (!function_exists('hotel_booking_table')) {
    /** Tên bảng đầy đủ kèm prefix động của WordPress. */
    function hotel_booking_table(string $suffix): string {
        return Hotel_Booking_Schema::table($suffix);
    }
}

if (!function_exists('hotel_booking_db_version')) {
    /** DB version đang cài trên site. */
    function hotel_booking_db_version(): string {
        return Hotel_Booking_Migrator::installed_version();
    }
}

if (!function_exists('hotel_booking_rest_url')) {
    /** URL gốc của REST API để dán vào cấu hình frontend. */
    function hotel_booking_rest_url(string $route = ''): string {
        return rest_url(Hotel_Booking_Rest_Controller::REST_NAMESPACE . '/' . ltrim($route, '/'));
    }
}

if (!function_exists('hotel_booking_sync_order')) {
    /** Đẩy một Order vào hàng đợi đồng bộ lại từ KiotViet. */
    function hotel_booking_sync_order(string $uuid): void {
        Hotel_Booking_Scheduler::enqueue_order($uuid);
    }
}
