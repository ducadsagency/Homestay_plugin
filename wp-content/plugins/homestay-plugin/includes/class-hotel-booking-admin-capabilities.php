<?php
/**
 * Quyền riêng cho dashboard đặt phòng chỉ đọc.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Admin_Capabilities {
    public const VIEW_BOOKINGS = 'view_hotel_bookings';
    public const EXPORT_BOOKINGS = 'export_hotel_bookings';

    public static function ensure_administrator_caps(): void {
        $role = get_role('administrator');
        if ($role instanceof WP_Role) {
            $role->add_cap(self::VIEW_BOOKINGS);
            $role->add_cap(self::EXPORT_BOOKINGS);
        }
    }

    public static function can_view(): bool {
        return current_user_can(self::VIEW_BOOKINGS);
    }

    public static function can_export(): bool {
        return self::can_view() && current_user_can(self::EXPORT_BOOKINGS);
    }
}
