<?php
defined('ABSPATH') || exit;

final class Hotel_Booking_Webhook {
    public static function is_valid(string $data, string $timestamp, string $retailerCode, string $secretKey, string $signature): bool {
        if ($data === '' || $timestamp === '' || $retailerCode === '' || $secretKey === '' || $signature === '') return false;
        return hash_equals(hash_hmac('sha256', $data . $timestamp . $retailerCode . $secretKey, $secretKey), $signature);
    }

    public static function is_fresh(string $timestamp, int $now, int $maxAge): bool {
        if ($maxAge <= 0) return false;
        $sentAt = ctype_digit($timestamp) ? (int) $timestamp : strtotime($timestamp);
        return $sentAt !== false && abs($now - $sentAt) <= $maxAge;
    }

    public static function supports_event(string $eventName): bool {
        return in_array($eventName, ['ORDER_CREATED', 'ORDER_UPDATED', 'ORDER_CANCELLED'], true);
    }
}
