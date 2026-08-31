<?php
/**
 * Vô hiệu hoá plugin (db.md §25).
 *
 * Ràng buộc tuyệt đối: không DROP TABLE, không xoá dữ liệu nghiệp vụ. Dữ liệu phải còn
 * nguyên sau khi deactivate. Chỉ dọn thứ mang tính runtime: job đang xếp hàng và khoá
 * migration còn treo.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Deactivator {
    public static function deactivate(): void {
        foreach ([
            Hotel_Booking_Scheduler::HOOK_SYNC_ORDER,
            Hotel_Booking_Scheduler::HOOK_PROCESS_WEBHOOK,
            Hotel_Booking_Scheduler::HOOK_RECONCILE_INTENT,
            Hotel_Booking_Scheduler::HOOK_RECONCILE_SITE,
            Hotel_Booking_Scheduler::HOOK_SWEEP_SITE,
        ] as $hook) {
            wp_clear_scheduled_hook($hook);
            if (function_exists('as_unschedule_all_actions')) {
                as_unschedule_all_actions($hook);
            }
        }
        delete_transient('hotel_booking_migration_lock');
    }
}
