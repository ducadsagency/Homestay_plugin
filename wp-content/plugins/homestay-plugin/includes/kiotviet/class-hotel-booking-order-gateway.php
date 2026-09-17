<?php
/**
 * Cổng thao tác Order với KiotViet — phần nằm trong scope tài liệu
 * (9.1 tạo, 9.2 chi tiết, 9.3 danh sách).
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Order_Gateway {
    private const ORDER_LIST_PAGE_SIZE = 50;
    // KiotViet yêu cầu hai mốc tạo; cửa sổ ngắn tránh HTTP 400 với range lịch sử quá lớn.
    // Webhook vẫn cập nhật các Order cũ khi chúng thay đổi.
    private const ORDER_LIST_LOOKBACK_DAYS = 90;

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
        $query = array_merge(['pageIndex' => 0, 'pageSize' => self::ORDER_LIST_PAGE_SIZE], $filters);
        $query['pageSize'] = min(self::ORDER_LIST_PAGE_SIZE, max(1, (int) $query['pageSize']));
        return Hotel_Booking_Client::rows($this->client->get('order/list', $query));
    }

    /**
     * Tải toàn bộ UUID từ danh sách phân trang của KiotViet.
     *
     * Chỉ trả UUID hợp lệ và loại trùng để worker luôn lấy chi tiết qua endpoint
     * `order/{uuid}`, thay vì ghi trực tiếp row tóm tắt của `order/list`.
     *
     * @return array<int,string>
     */
    public function all_order_uuids(?DateTimeImmutable $now = null): array {
        $uuids = [];
        $pageIndex = 0;

        // KiotViet bắt buộc createdDateFrom/createdDateTo và ví dụ response dùng pageIndex 0.
        // Không dùng mốc 2000: thực tế KiotViet trả HTTP 400 cho range quá dài.
        $to = ($now ?? new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone('UTC'));
        $from = $to->modify('-' . self::ORDER_LIST_LOOKBACK_DAYS . ' days');
        $listFilters = [
            'createdDateFrom' => $from->format('Y-m-d\TH:i:s\Z'),
            'createdDateTo' => $to->format('Y-m-d\TH:i:s\Z'),
        ];

        do {
            $orders = $this->orders(array_merge($listFilters, [
                'pageIndex' => $pageIndex,
                'pageSize' => self::ORDER_LIST_PAGE_SIZE,
            ]));

            foreach ($orders as $order) {
                $uuid = $order['uuid'] ?? null;
                if (is_scalar($uuid) && self::is_uuid((string) $uuid)) {
                    $uuids[(string) $uuid] = true;
                }
            }

            $pageIndex++;
        } while (count($orders) === self::ORDER_LIST_PAGE_SIZE);

        return array_keys($uuids);
    }

    private static function is_uuid(string $value): bool {
        return (bool) preg_match(
            '/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/',
            $value
        );
    }
}
