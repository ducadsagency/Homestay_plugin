<?php
/**
 * Kích hoạt plugin (db.md §24).
 *
 * Chỉ: kiểm tra DB version -> tạo/cập nhật bảng -> lưu version.
 * KHÔNG tạo dữ liệu demo (không demo room, booking, customer hay payment).
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Activator {
    public static function activate(): void {
        Hotel_Booking_Admin_Capabilities::ensure_administrator_caps();
        if (!Hotel_Booking_Migrator::run()) {
            Hotel_Booking_Logger::error('Không hoàn tất migration khi kích hoạt plugin.');
        }
    }
}
