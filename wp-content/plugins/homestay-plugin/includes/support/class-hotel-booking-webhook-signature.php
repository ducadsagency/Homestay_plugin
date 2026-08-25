<?php
/**
 * Xác thực chữ ký webhook (document.md §7).
 *
 *   signature = HMAC_SHA256(data + timestamp + retailerCode + secretKey, secretKey)
 *
 * So sánh bằng hash_equals để không rò rỉ thông tin qua thời gian so sánh.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Webhook_Signature {
    private const SUPPORTED_EVENTS = ['ORDER_CREATED', 'ORDER_UPDATED', 'ORDER_CANCELLED'];

    public static function is_valid(
        string $data,
        string $timestamp,
        string $retailerCode,
        string $secretKey,
        string $signature
    ): bool {
        if ($data === '' || $timestamp === '' || $retailerCode === '' || $secretKey === '' || $signature === '') {
            return false;
        }
        $expected = hash_hmac('sha256', $data . $timestamp . $retailerCode . $secretKey, $secretKey);
        return hash_equals($expected, $signature);
    }

    /** Cửa sổ tươi 5 phút, chấp nhận lệch cả hai chiều để chịu được lệch đồng hồ. */
    public static function is_fresh(string $timestamp, int $now, int $maxAge): bool {
        if ($maxAge <= 0 || $timestamp === '') {
            return false;
        }
        $sentAt = ctype_digit($timestamp) ? (int) $timestamp : strtotime($timestamp);
        return $sentAt !== false && abs($now - $sentAt) <= $maxAge;
    }

    public static function supports_event(string $eventName): bool {
        return in_array($eventName, self::SUPPORTED_EVENTS, true);
    }
}
