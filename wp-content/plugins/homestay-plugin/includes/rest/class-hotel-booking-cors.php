<?php
/**
 * CORS cho frontend độc lập.
 *
 * document.md nêu rõ frontend chạy tách khỏi WordPress và gọi REST API, tức là khác
 * origin. Thêm nữa `Idempotency-Key` là custom header nên trình duyệt luôn gửi preflight
 * OPTIONS. Không xử lý ở đây thì mọi request create booking sẽ fail 100%.
 *
 * Chỉ mở cho origin nằm trong allow-list ở trang settings; mặc định rỗng = chặn hết.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Cors {
    private const ALLOWED_HEADERS = 'Content-Type, Accept, Idempotency-Key, X-Requested-With';
    private const ALLOWED_METHODS = 'GET, POST, OPTIONS';

    public static function register(): void {
        add_action('rest_api_init', [self::class, 'hook'], 15);
    }

    public static function hook(): void {
        remove_filter('rest_pre_serve_request', 'rest_send_cors_headers');
        add_filter('rest_pre_serve_request', [self::class, 'send_headers']);
    }

    /**
     * @param bool $served
     */
    public static function send_headers(mixed $served): mixed {
        $origin = self::request_origin();
        if ($origin !== null) {
            header('Access-Control-Allow-Origin: ' . $origin);
            header('Access-Control-Allow-Credentials: false');
            header('Access-Control-Allow-Methods: ' . self::ALLOWED_METHODS);
            header('Access-Control-Allow-Headers: ' . self::ALLOWED_HEADERS);
            header('Access-Control-Max-Age: 600');
        }
        // Origin khác nhau cho response khác nhau nên bắt buộc phải khai báo Vary.
        header('Vary: Origin', false);
        return $served;
    }

    /** Origin hợp lệ của request hiện tại, null nếu không được phép. */
    private static function request_origin(): ?string {
        $origin = rtrim((string) get_http_origin(), '/');
        if ($origin === '') {
            return null;
        }
        return in_array($origin, Hotel_Booking_Settings::allowed_origins(), true) ? $origin : null;
    }
}
