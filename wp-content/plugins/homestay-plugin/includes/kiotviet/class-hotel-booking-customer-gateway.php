<?php
/** Cổng chỉ-đọc khách hàng KiotViet, dùng để lấy tên hiển thị cho booking mirror. */
defined('ABSPATH') || exit;

final class Hotel_Booking_Customer_Gateway {
    public function __construct(private readonly Hotel_Booking_Client $client) {}

    public static function create(): self {
        return new self(Hotel_Booking_Client::create());
    }

    /** @return array<string,mixed> */
    public function customer(int $id): array {
        if ($id <= 0) {
            return [];
        }
        return Hotel_Booking_Client::object($this->client->get('customer/' . $id));
    }
}
