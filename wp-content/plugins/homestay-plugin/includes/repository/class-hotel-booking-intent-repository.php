<?php
/**
 * Idempotency intent (PLUGIN EXTENSION — document.md §4).
 *
 * Trạng thái:
 *   processing  đang gọi KiotViet          -> HTTP 409 IDEMPOTENCY_IN_PROGRESS
 *   succeeded   đã có Order                -> phát lại response cũ, không gọi KiotViet lần hai
 *   failed      lỗi validate, chắc chắn chưa tạo Order -> cho phép gửi lại cùng key
 *   unknown     timeout/đứt mạng SAU khi đã POST      -> 409 + reconciler dò lại
 *
 * `unknown` không có trong document.md nhưng bắt buộc: nếu gộp vào `failed` thì mạng chập
 * chờn sẽ tạo Order trùng, còn gộp vào `processing` thì booking kẹt vĩnh viễn.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Intent_Repository extends Hotel_Booking_Repository_Base {
    public const STATE_PROCESSING = 'processing';
    public const STATE_SUCCEEDED = 'succeeded';
    public const STATE_FAILED = 'failed';
    public const STATE_UNKNOWN = 'unknown';

    private const MAX_KEY_LENGTH = 191;

    /**
     * Giành quyền xử lý cho một Idempotency-Key.
     *
     * @return array{state:string,response?:array<string,mixed>|null,orderUuid?:string}
     */
    public function claim(string $key, string $hash): array {
        $key = trim($key);
        if ($key === '' || strlen($key) > self::MAX_KEY_LENGTH) {
            throw new InvalidArgumentException('Idempotency-Key không hợp lệ.');
        }
        $table = $this->table('hotel_booking_intents');
        $now = Hotel_Booking_DateTime::utc_now();

        // UNIQUE(idempotencyKey) là thứ thực sự chống race, không phải kiểm tra trước.
        $inserted = $this->db->query($this->db->prepare(
            "INSERT IGNORE INTO `{$table}` (idempotencyKey, requestHash, state, attempts, createdAt, updatedAt)
VALUES (%s, %s, %s, 1, %s, %s)",
            $key,
            $hash,
            self::STATE_PROCESSING,
            $now,
            $now
        ));
        if ($inserted === 1) {
            return ['state' => 'claimed'];
        }

        $row = $this->db->get_row($this->db->prepare(
            "SELECT requestHash, state, response, orderUuid FROM `{$table}` WHERE idempotencyKey = %s",
            $key
        ), ARRAY_A);
        if (!is_array($row)) {
            return ['state' => self::STATE_PROCESSING];
        }
        if (!hash_equals((string) $row['requestHash'], $hash)) {
            return ['state' => 'conflict'];
        }
        if ($row['state'] === self::STATE_SUCCEEDED) {
            $response = json_decode((string) $row['response'], true);
            return ['state' => 'replay', 'response' => is_array($response) ? $response : null];
        }
        if ($row['state'] === self::STATE_FAILED) {
            // Lần trước fail ở bước validate nên chắc chắn chưa có Order -> cho làm lại.
            $reclaimed = $this->db->query($this->db->prepare(
                "UPDATE `{$table}` SET state = %s, attempts = attempts + 1, updatedAt = %s
WHERE idempotencyKey = %s AND state = %s",
                self::STATE_PROCESSING,
                $now,
                $key,
                self::STATE_FAILED
            ));
            return ['state' => $reclaimed === 1 ? 'claimed' : self::STATE_PROCESSING];
        }
        if ($row['state'] === self::STATE_UNKNOWN) {
            return ['state' => self::STATE_UNKNOWN, 'orderUuid' => (string) ($row['orderUuid'] ?? '')];
        }
        return ['state' => self::STATE_PROCESSING];
    }

    /** @param array<string,mixed> $response */
    public function succeed(string $key, string $orderUuid, array $response): void {
        $this->set_state($key, self::STATE_SUCCEEDED, [
            'orderUuid' => $orderUuid,
            'response' => (string) wp_json_encode($response),
            'lastError' => null,
        ]);
    }

    public function fail(string $key, string $reason = ''): void {
        $this->set_state($key, self::STATE_FAILED, ['lastError' => $reason === '' ? null : $reason]);
    }

    /**
     * Đánh dấu không xác định được KiotViet đã tạo Order hay chưa.
     *
     * `$hint` được lưu vào cột `response` dưới khoá `reconcileHint` để reconciler biết
     * nên dò ở chi nhánh và khoảng thời gian nào. An toàn vì đường replay chỉ đọc cột
     * `response` khi state là `succeeded`.
     *
     * @param array<string,mixed> $hint
     */
    public function mark_unknown(string $key, string $reason = '', array $hint = []): void {
        $this->set_state($key, self::STATE_UNKNOWN, [
            'lastError' => $reason === '' ? null : $reason,
            'response' => $hint === [] ? null : (string) wp_json_encode(['reconcileHint' => $hint]),
        ]);
    }

    /**
     * Các intent đang treo ở `unknown` để reconciler xử lý.
     *
     * @return array<int,array<string,mixed>>
     */
    public function pending_unknown(int $limit = 20): array {
        $table = $this->table('hotel_booking_intents');
        $rows = $this->db->get_results($this->db->prepare(
            "SELECT idempotencyKey, requestHash, attempts, createdAt FROM `{$table}`
WHERE state = %s ORDER BY updatedAt ASC LIMIT %d",
            self::STATE_UNKNOWN,
            $limit
        ), ARRAY_A);
        return is_array($rows) ? $rows : [];
    }

    /** @return array<string,mixed>|null */
    public function find(string $key): ?array {
        $table = $this->table('hotel_booking_intents');
        $row = $this->db->get_row($this->db->prepare(
            "SELECT idempotencyKey, requestHash, state, orderUuid, response, attempts, lastError, createdAt, updatedAt
FROM `{$table}` WHERE idempotencyKey = %s",
            $key
        ), ARRAY_A);
        return is_array($row) ? $row : null;
    }

    /**
     * Hash chuẩn hoá của request.
     *
     * CỐ Ý loại bỏ price/total/discount/status/version do frontend gửi: document.md §11 quy
     * định frontend không có quyền quyết định các giá trị đó, nên chúng cũng không được
     * tham gia vào định danh của request.
     *
     * @param array<string,mixed> $input
     */
    public static function request_hash(array $input): string {
        $rooms = is_array($input['roomClasses'] ?? null) ? $input['roomClasses'] : [];
        $addons = is_array($input['addonItems'] ?? null) ? $input['addonItems'] : [];
        $payment = is_array($input['payment'] ?? null) ? $input['payment'] : null;
        $canonical = [
            'customerName' => self::scalar($input['customerName'] ?? null),
            'phone' => self::scalar($input['phone'] ?? null),
            'email' => self::scalar($input['email'] ?? null),
            'branchId' => self::scalar($input['branchId'] ?? null),
            'counterType' => self::scalar($input['counterType'] ?? null),
            'checkInTime' => self::scalar($input['checkInTime'] ?? null),
            'checkOutTime' => self::scalar($input['checkOutTime'] ?? null),
            'adultQuantity' => self::scalar($input['adultQuantity'] ?? null),
            'childQuantity' => self::scalar($input['childQuantity'] ?? null),
            'note' => self::scalar($input['note'] ?? null),
            'roomClasses' => array_map(static fn($room): array => [
                'id' => self::scalar(is_array($room) ? ($room['id'] ?? null) : null),
                'quantity' => self::scalar(is_array($room) ? ($room['quantity'] ?? null) : null),
                'note' => self::scalar(is_array($room) ? ($room['note'] ?? null) : null),
            ], array_values($rooms)),
            'addonItems' => array_map(static fn($item): array => [
                'productId' => self::scalar(is_array($item) ? ($item['productId'] ?? null) : null),
                'quantity' => self::scalar(is_array($item) ? ($item['quantity'] ?? null) : null),
            ], array_values($addons)),
            'payment' => $payment === null ? null : [
                'method' => self::scalar($payment['method'] ?? null),
                'amount' => self::scalar($payment['amount'] ?? null),
            ],
        ];
        return hash('sha256', (string) wp_json_encode($canonical));
    }

    private static function scalar(mixed $value): string|null {
        return $value === null ? null : (is_scalar($value) ? (string) $value : '');
    }

    /** @param array<string,string|null> $extra */
    private function set_state(string $key, string $state, array $extra = []): void {
        $table = $this->table('hotel_booking_intents');
        $assignments = ['state = %s', 'updatedAt = %s'];
        $values = [$state, Hotel_Booking_DateTime::utc_now()];
        foreach ($extra as $column => $value) {
            if ($value === null) {
                $assignments[] = "`{$column}` = NULL";
                continue;
            }
            $assignments[] = "`{$column}` = %s";
            $values[] = $value;
        }
        $values[] = $key;
        $this->db->query($this->db->prepare(
            "UPDATE `{$table}` SET " . implode(', ', $assignments) . ' WHERE idempotencyKey = %s',
            ...$values
        ));
    }
}
