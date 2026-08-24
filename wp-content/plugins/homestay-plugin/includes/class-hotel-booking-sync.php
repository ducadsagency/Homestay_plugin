<?php
defined('ABSPATH') || exit;

final class Hotel_Booking_Sync {
    public static function enqueue(string $uuid): void {
        if ($uuid === '') return;
        if (function_exists('as_enqueue_async_action')) {
            as_enqueue_async_action('hotel_booking_sync_order', ['uuid' => $uuid], 'hotel-booking');
            return;
        }
        if (!wp_next_scheduled('hotel_booking_sync_order', ['uuid' => $uuid])) {
            wp_schedule_single_event(time() + 1, 'hotel_booking_sync_order', ['uuid' => $uuid]);
        }
    }

    public static function sync_order(string $uuid): void {
        try {
            $data = (new Hotel_Booking_Api())->order($uuid);
            $order = is_array($data['data'] ?? null) ? $data['data'] : $data;
            if (is_array($order)) (new Hotel_Booking_Repository($GLOBALS['wpdb']))->upsert_order($order);
        } catch (Throwable $error) {
            // Webhook handlers must not retry synchronously or expose integration errors.
        }
    }
}
