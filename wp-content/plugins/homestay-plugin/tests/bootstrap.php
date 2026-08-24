<?php
declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');

function wp_json_encode(mixed $value): string {
    return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}

function hotel_booking_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function hotel_booking_assert_throws(callable $callback, string $exception, string $message): void {
    try {
        $callback();
    } catch (Throwable $error) {
        hotel_booking_assert($error instanceof $exception, $message . ': wrong exception');
        return;
    }
    throw new RuntimeException($message . ': exception was not thrown');
}

require_once dirname(__DIR__) . '/includes/class-hotel-booking-cart.php';
require_once dirname(__DIR__) . '/includes/class-hotel-booking-booking-request.php';
require_once dirname(__DIR__) . '/includes/class-hotel-booking-order-builder.php';
require_once dirname(__DIR__) . '/includes/class-hotel-booking-webhook.php';
require_once dirname(__DIR__) . '/includes/class-hotel-booking-quote-service.php';
require_once dirname(__DIR__) . '/includes/class-hotel-booking-repository.php';
require_once dirname(__DIR__) . '/includes/class-hotel-booking-api.php';
require_once dirname(__DIR__) . '/includes/class-hotel-booking-catalog.php';
