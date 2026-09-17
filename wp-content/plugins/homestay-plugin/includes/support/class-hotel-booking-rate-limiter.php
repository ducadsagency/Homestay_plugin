<?php
/**
 * Rate limit dạng fixed-window bằng transient.
 *
 * Lý do bắt buộc: toàn bộ route REST đều public (permission_callback = __return_true)
 * và mỗi request lại gọi thẳng sang KiotViet. Không giới hạn thì bot có thể vắt cạn
 * quota API và tạo Order rác.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Rate_Limiter {
    private const PREFIX = 'hb_rl_';

    /**
     * Tăng bộ đếm và trả về true nếu request còn trong hạn mức.
     *
     * @param string $bucket Khoá phân nhóm, ví dụ "quote:1.2.3.4".
     */
    public static function check(string $bucket, int $limit, int $window): bool {
        if ($limit <= 0 || $window <= 0) {
            return true;
        }
        $key = self::PREFIX . md5($bucket);
        $current = get_transient($key);
        $count = is_numeric($current) ? (int) $current + 1 : 1;
        if ($count === 1) {
            set_transient($key, 1, $window);
            return true;
        }
        set_transient($key, $count, $window);
        return $count <= $limit;
    }

    /**
     * IP của client.
     *
     * Chỉ tin REMOTE_ADDR. Header X-Forwarded-For do client tự đặt được nên không dùng
     * mặc định; site chạy sau proxy/CDN có thể bật qua filter dưới đây.
     */
    public static function client_ip(): string {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        /**
         * Cho phép site sau reverse proxy chỉ định IP thật.
         *
         * @param string $ip IP suy ra từ REMOTE_ADDR.
         */
        $ip = (string) apply_filters('hotel_booking_client_ip', $ip);
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
    }
}
