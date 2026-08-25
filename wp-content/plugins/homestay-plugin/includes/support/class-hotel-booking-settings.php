<?php
/**
 * Truy cập cấu hình plugin.
 *
 * Secret ưu tiên đọc từ constant trong wp-config.php để không phải lưu plaintext
 * trong wp_options; fallback về option cho môi trường không đặt constant.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Settings {
    public const OPTION_API_KEY = 'hotel_booking_public_api_key';
    public const OPTION_WEBHOOK = 'hotel_booking_webhook';
    public const OPTION_CORS = 'hotel_booking_cors_origins';
    public const OPTION_TIMEZONE = 'hotel_booking_kiotviet_timezone';

    public static function public_api_key(): string {
        if (defined('HOTEL_BOOKING_PUBLIC_API_KEY') && is_string(HOTEL_BOOKING_PUBLIC_API_KEY)) {
            return trim(HOTEL_BOOKING_PUBLIC_API_KEY);
        }
        return trim((string) get_option(self::OPTION_API_KEY, ''));
    }

    public static function webhook_secret(): string {
        if (defined('HOTEL_BOOKING_WEBHOOK_SECRET') && is_string(HOTEL_BOOKING_WEBHOOK_SECRET)) {
            return trim(HOTEL_BOOKING_WEBHOOK_SECRET);
        }
        return trim((string) (self::webhook()['secretKey'] ?? ''));
    }

    public static function retailer_code(): string {
        if (defined('HOTEL_BOOKING_RETAILER_CODE') && is_string(HOTEL_BOOKING_RETAILER_CODE)) {
            return trim(HOTEL_BOOKING_RETAILER_CODE);
        }
        return trim((string) (self::webhook()['retailerCode'] ?? ''));
    }

    /** @return array<string,string> */
    public static function webhook(): array {
        $value = get_option(self::OPTION_WEBHOOK, []);
        return is_array($value) ? $value : [];
    }

    /**
     * Danh sách origin được phép gọi REST API. Mặc định rỗng = chặn hết
     * (kế hoạch mục E, Q7 — chủ dự án nhập domain trong trang settings).
     *
     * @return string[]
     */
    public static function allowed_origins(): array {
        $raw = get_option(self::OPTION_CORS, '');
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $origins = preg_split('/[\s,]+/', trim($raw)) ?: [];
        return array_values(array_filter(array_map(
            static fn(string $origin): string => rtrim(trim($origin), '/'),
            $origins
        )));
    }

    /**
     * Timezone dùng khi gửi/nhận thời gian với KiotViet.
     *
     * CHƯA XÁC MINH ĐƯỢC (docs/missing-kiotviet-docs.md §4, câu hỏi Q8): mặc định lấy
     * timezone của WordPress để tránh nhập nhằng UTC/GMT+7, cho phép override.
     */
    public static function kiotviet_timezone(): DateTimeZone {
        $name = (string) get_option(self::OPTION_TIMEZONE, '');
        if ($name !== '') {
            try {
                return new DateTimeZone($name);
            } catch (Exception $error) {
                Hotel_Booking_Logger::warning('Timezone cấu hình không hợp lệ: ' . $name);
            }
        }
        return wp_timezone();
    }

    public static function is_configured(): bool {
        return self::public_api_key() !== '';
    }
}
