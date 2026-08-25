<?php
/**
 * Logger có che secret.
 *
 * document.md §1 và §11: PublicApiKey/secretKey không được xuất hiện trong REST response,
 * log hoặc error message. Mọi log của plugin phải đi qua đây.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Logger {
    private const LAST_ERROR_OPTION = 'hotel_booking_last_error';
    private const MASK = '***REDACTED***';

    /** Các key nhạy cảm bị thay giá trị trước khi ghi log. */
    private const SECRET_KEYS = [
        'publicapikey', 'secretkey', 'authorization', 'x-signature',
        'apikey', 'api_key', 'token', 'password', 'retailercode',
    ];

    public static function error(string $message, array $context = []): void {
        self::write('ERROR', $message, $context);
        update_option(self::LAST_ERROR_OPTION, [
            'message' => self::redact_text($message),
            'at' => gmdate('c'),
        ], false);
    }

    public static function warning(string $message, array $context = []): void {
        self::write('WARNING', $message, $context);
    }

    public static function debug(string $message, array $context = []): void {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            self::write('DEBUG', $message, $context);
        }
    }

    /** @return array{message:string,at:string}|null */
    public static function last_error(): ?array {
        $value = get_option(self::LAST_ERROR_OPTION, null);
        return is_array($value) && isset($value['message'], $value['at']) ? $value : null;
    }

    public static function clear_last_error(): void {
        delete_option(self::LAST_ERROR_OPTION);
    }

    private static function write(string $level, string $message, array $context): void {
        $line = '[homestay-plugin][' . $level . '] ' . self::redact_text($message);
        if ($context !== []) {
            $line .= ' ' . wp_json_encode(self::redact($context));
        }
        error_log($line);
    }

    /**
     * Thay giá trị của mọi key nhạy cảm ở mọi độ sâu.
     *
     * @param mixed $value
     * @return mixed
     */
    public static function redact(mixed $value): mixed {
        if (!is_array($value)) {
            return is_string($value) ? self::redact_text($value) : $value;
        }
        $out = [];
        foreach ($value as $key => $item) {
            $out[$key] = in_array(strtolower((string) $key), self::SECRET_KEYS, true)
                ? self::MASK
                : self::redact($item);
        }
        return $out;
    }

    /**
     * Che secret đã biết nếu nó lỡ bị nhúng thẳng vào chuỗi (ví dụ URL hoặc message
     * do bên thứ ba trả về).
     */
    public static function redact_text(string $text): string {
        $secrets = array_filter([
            Hotel_Booking_Settings::public_api_key(),
            Hotel_Booking_Settings::webhook_secret(),
        ], static fn(string $secret): bool => strlen($secret) >= 6);
        foreach ($secrets as $secret) {
            $text = str_replace($secret, self::MASK, $text);
        }
        return $text;
    }
}
