<?php
/**
 * Xếp hàng công việc nền: ưu tiên Action Scheduler, fallback WP-Cron (document.md §7).
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Scheduler {
    public const HOOK_SYNC_ORDER = 'hotel_booking_sync_order';
    public const HOOK_PROCESS_WEBHOOK = 'hotel_booking_process_webhook';
    public const HOOK_RECONCILE_INTENT = 'hotel_booking_reconcile_intent';
    private const GROUP = 'hotel-booking';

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
