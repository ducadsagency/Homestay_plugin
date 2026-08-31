<?php
/**
 * Xếp hàng công việc nền: ưu tiên Action Scheduler, fallback WP-Cron (document.md §7).
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Scheduler {
    public const HOOK_SYNC_ORDER = 'hotel_booking_sync_order';
    public const HOOK_PROCESS_WEBHOOK = 'hotel_booking_process_webhook';
    public const HOOK_RECONCILE_INTENT = 'hotel_booking_reconcile_intent';
    public const HOOK_RECONCILE_SITE = 'hotel_booking_reconcile_site_booking';
    public const HOOK_SWEEP_SITE = 'hotel_booking_sweep_site_bookings';
    private const GROUP = 'hotel-booking';
    /** Chu kỳ quét đơn website còn treo `unknown`. */
    private const SWEEP_SCHEDULE = 'hotel_booking_five_minutes';
    private const SWEEP_INTERVAL = 300;

    public static function register(): void {
        add_action(self::HOOK_SYNC_ORDER, static function ($uuid): void {
            Hotel_Booking_Order_Sync::create()->sync_order(self::first_string($uuid));
        });
        add_action(self::HOOK_PROCESS_WEBHOOK, static function ($eventId): void {
            Hotel_Booking_Order_Sync::create()->process_webhook(self::first_string($eventId));
        });
        add_action(self::HOOK_RECONCILE_INTENT, static function ($key): void {
            Hotel_Booking_Intent_Reconciler::create()->reconcile(self::first_string($key));
        });
        add_action(self::HOOK_RECONCILE_SITE, static function ($uuid): void {
            Hotel_Booking_Site_Booking_Reconciler::create()->reconcile(self::first_string($uuid));
        });
        add_action(self::HOOK_SWEEP_SITE, static function (): void {
            Hotel_Booking_Site_Booking_Reconciler::create()->sweep();
        });

        /*
         * Quét định kỳ chạy trên WP-Cron thuần, KHÔNG qua Action Scheduler: AS chỉ có khi
         * WooCommerce (hoặc plugin chứa nó) đang bật, mà lưới an toàn cuối cùng cho ô bị
         * giữ thì không được phép phụ thuộc plugin khác. Job một-lần vẫn ưu tiên AS như cũ.
         *
         * Đăng ký ở init thay vì chỉ ở activation: deploy bằng git pull/FTP không chạy
         * activation hook (cùng lý do Migrator chạy ở plugins_loaded).
         */
        add_filter('cron_schedules', [self::class, 'add_sweep_schedule']);
        add_action('init', [self::class, 'ensure_sweep_scheduled']);
    }

    /**
     * @param array<string,array{interval:int,display:string}> $schedules
     * @return array<string,array{interval:int,display:string}>
     */
    public static function add_sweep_schedule(array $schedules): array {
        $schedules[self::SWEEP_SCHEDULE] = [
            'interval' => self::SWEEP_INTERVAL,
            'display' => __('Homestay Plugin: mỗi 5 phút', 'homestay-plugin'),
        ];
        return $schedules;
    }

    public static function ensure_sweep_scheduled(): void {
        if (!wp_next_scheduled(self::HOOK_SWEEP_SITE)) {
            wp_schedule_event(time() + self::SWEEP_INTERVAL, self::SWEEP_SCHEDULE, self::HOOK_SWEEP_SITE);
        }
    }

    public static function enqueue_order(string $uuid): void {
        self::enqueue(self::HOOK_SYNC_ORDER, $uuid);
    }

    public static function enqueue_webhook(string $eventId): void {
        self::enqueue(self::HOOK_PROCESS_WEBHOOK, $eventId);
    }

    public static function enqueue_reconcile(string $idempotencyKey): void {
        self::enqueue(self::HOOK_RECONCILE_INTENT, $idempotencyKey, 30);
    }

    /**
     * Hẹn dò lại một đơn website `unknown`. Delay 120s: nếu POST /order chỉ chậm chứ
     * không chết, cho KiotViet đủ thời gian ghi xong Order trước khi mình đi tìm nó.
     */
    public static function enqueue_site_reconcile(string $uuid): void {
        self::enqueue(self::HOOK_RECONCILE_SITE, $uuid, 120);
    }

    private static function enqueue(string $hook, string $argument, int $delay = 0): void {
        if ($argument === '') {
            return;
        }
        $args = [$argument];
        if (function_exists('as_enqueue_async_action') && $delay === 0) {
            as_enqueue_async_action($hook, $args, self::GROUP);
            return;
        }
        if (function_exists('as_schedule_single_action')) {
            as_schedule_single_action(time() + $delay, $hook, $args, self::GROUP);
            return;
        }
        if (!wp_next_scheduled($hook, $args)) {
            wp_schedule_single_event(time() + max(1, $delay), $hook, $args);
        }
    }

    /** Action Scheduler truyền mảng đối số, WP-Cron truyền từng đối số rời. */
    private static function first_string(mixed $value): string {
        if (is_array($value)) {
            $first = reset($value);
            return is_scalar($first) ? (string) $first : '';
        }
        return is_scalar($value) ? (string) $value : '';
    }
}
