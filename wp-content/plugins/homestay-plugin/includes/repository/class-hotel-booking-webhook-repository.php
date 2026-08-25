<?php
/**
 * Lưu và dedupe webhook event (PLUGIN EXTENSION — document.md §4).
 *
 * Column tên `eventId` theo document.md §4, nhưng giá trị lấy từ `requestId` của body
 * theo document.md §11. Hai tài liệu gọi khác tên cho cùng một thứ — đã báo ở
 * docs/missing-kiotviet-docs.md §3. Bảng này là extension nên không tính zero-rename.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Webhook_Repository extends Hotel_Booking_Repository_Base {
    /**
     * @param array<string,mixed> $event
     * @return bool true nếu là event mới (chưa từng nhận).
     */
    public function store(array $event, string $raw): bool {
        $payloadHash = hash('sha256', $raw);
        $eventType = (string) ($event['eventName'] ?? $event['eventType'] ?? '');
        $eventId = self::event_id($event, $eventType, $payloadHash);
        $inserted = $this->db->query($this->db->prepare(
            "INSERT IGNORE INTO `{$this->table('hotel_webhook_events')}`
(eventId, eventType, payloadHash, payload, receivedAt) VALUES (%s, %s, %s, %s, %s)",
            $eventId,
            $eventType,
            $payloadHash,
            $raw,
            Hotel_Booking_DateTime::utc_now()
        ));
        return $inserted === 1;
    }

    /** Payload thô đã lưu của một event, null nếu không có. */
    public function find_payload(string $eventId): ?string {
        $payload = $this->db->get_var($this->db->prepare(
            "SELECT payload FROM `{$this->table('hotel_webhook_events')}` WHERE eventId = %s",
            $eventId
        ));
        return is_string($payload) ? $payload : null;
    }

    public function mark_processed(string $eventId, ?string $error = null): void {
        $table = $this->table('hotel_webhook_events');
        if ($error === null) {
            $this->db->query($this->db->prepare(
                "UPDATE `{$table}` SET processedAt = %s, processError = NULL WHERE eventId = %s",
                Hotel_Booking_DateTime::utc_now(),
                $eventId
            ));
            return;
        }
        $this->db->query($this->db->prepare(
            "UPDATE `{$table}` SET processedAt = %s, processError = %s WHERE eventId = %s",
            Hotel_Booking_DateTime::utc_now(),
            $error,
            $eventId
        ));
    }

    /**
     * Định danh dedupe: ưu tiên `requestId` (document.md §11), thiếu thì rơi về
     * `eventType + payloadHash` (document.md §7).
     *
     * @param array<string,mixed> $event
     */
    public static function event_id(array $event, string $eventType, string $payloadHash): string {
        foreach (['requestId', 'eventId', 'id'] as $field) {
            $value = $event[$field] ?? null;
            if (is_scalar($value) && (string) $value !== '') {
                return substr((string) $value, 0, 191);
            }
        }
        return substr($eventType . ':' . $payloadHash, 0, 191);
    }
}
