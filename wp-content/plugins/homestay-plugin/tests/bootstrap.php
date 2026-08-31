<?php
/**
 * Bootstrap cho unit test.
 *
 * Stub tối thiểu các hàm WordPress mà domain layer dùng, để test chạy được mà không cần
 * dựng cả WordPress. Test nào cần $wpdb thật thì thuộc nhóm integration, không chạy ở đây.
 */
declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');
define('HOTEL_BOOKING_DIR', dirname(__DIR__) . '/');
define('HOTEL_BOOKING_VERSION', '1.1.0');
define('HOTEL_BOOKING_DB_VERSION', '1.1.0');
define('DAY_IN_SECONDS', 86400);

/** Kho option/transient trong bộ nhớ, reset giữa các test bằng hotel_booking_test_reset(). */
$GLOBALS['hb_test_options'] = [];
$GLOBALS['hb_test_transients'] = [];

function hotel_booking_test_reset(): void {
    $GLOBALS['hb_test_options'] = [];
    $GLOBALS['hb_test_transients'] = [];
}

function get_option(string $name, mixed $default = false): mixed {
    return $GLOBALS['hb_test_options'][$name] ?? $default;
}

function update_option(string $name, mixed $value, mixed $autoload = null): bool {
    $GLOBALS['hb_test_options'][$name] = $value;
    return true;
}

function delete_option(string $name): bool {
    unset($GLOBALS['hb_test_options'][$name]);
    return true;
}

function get_transient(string $key): mixed {
    $entry = $GLOBALS['hb_test_transients'][$key] ?? null;
    if ($entry === null || $entry['expires'] < time()) {
        return false;
    }
    return $entry['value'];
}

function set_transient(string $key, mixed $value, int $ttl = 0): bool {
    $GLOBALS['hb_test_transients'][$key] = ['value' => $value, 'expires' => time() + max(1, $ttl)];
    return true;
}

function delete_transient(string $key): bool {
    unset($GLOBALS['hb_test_transients'][$key]);
    return true;
}

function wp_json_encode(mixed $value, int $flags = 0): string|false {
    return json_encode($value, $flags | JSON_UNESCAPED_UNICODE);
}

function wp_timezone(): DateTimeZone {
    return new DateTimeZone('Asia/Ho_Chi_Minh');
}

function is_email(string $email): string|false {
    return filter_var($email, FILTER_VALIDATE_EMAIL) === false ? false : $email;
}

function apply_filters(string $hook, mixed $value, mixed ...$args): mixed {
    return $value;
}

function trailingslashit(string $value): string {
    return rtrim($value, '/\\') . '/';
}

function absint(mixed $value): int {
    return abs((int) $value);
}

function sanitize_text_field(mixed $value): string {
    return trim(strip_tags((string) $value));
}

function __(string $text, string $domain = ''): string {
    return $text;
}

function esc_html__(string $text, string $domain = ''): string {
    return $text;
}

require_once HOTEL_BOOKING_DIR . 'includes/class-hotel-booking-autoloader.php';
Hotel_Booking_Autoloader::register();

require_once __DIR__ . '/fakes/class-hotel-booking-fake-transport.php';
require_once __DIR__ . '/fakes/class-hotel-booking-fake-catalog.php';
