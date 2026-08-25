<?php
/**
 * Cổng thao tác Order với KiotViet — phần nằm trong scope tài liệu
 * (9.1 tạo, 9.2 chi tiết, 9.3 danh sách).
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Order_Gateway {
    public function __construct(private readonly Hotel_Booking_Client $client) {}

    public static function create(): self {
        return new self(Hotel_Booking_Client::create());
    }

    /**
     * 9.1 Tạo đặt phòng.
     *
     * KHÔNG retry: nếu kết nối đứt sau khi gửi, KiotViet có thể đã tạo Order. Việc xử lý
     * tình huống đó thuộc về trạng thái `unknown` của intent, không phải retry mù.
     *
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public function create_order(array $payload): array {
        return Hotel_Booking_Client::object($this->client->post('order', $payload));
    }

    /**
     * 9.2 Lấy chi tiết đặt phòng.
     *
     * @return array<string,mixed>
     */
    public function order(string $uuid): array {
        if ($uuid === '') {
            throw new InvalidArgumentException('Order uuid không hợp lệ.');
        }
        return Hotel_Booking_Client::object($this->client->get('order', ['uuid' => $uuid]));
    }

    /**
     * 9.3 Lấy danh sách đặt phòng.
     *
     * Giữ nguyên tên tham số theo db.md §15: createdDateFrom, createdDateTo, statuses,
     * pageIndex, pageSize. pageSize tối đa 50 theo tài liệu.
     *
     * @param array<string,mixed> $filters
     * @return array<int,array<string,mixed>>
     */
    public function orders(array $filters = []): array {
        $query = array_merge(['pageIndex' => 1, 'pageSize' => 50], $filters);
        $query['pageSize'] = min(50, max(1, (int) $query['pageSize']));
        return Hotel_Booking_Client::rows($this->client->get('order/list', $query));
    }
}
