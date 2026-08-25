<?php
/**
 * Mirror Sale Channel (db.md §14).
 *
 * `Description` giữ nguyên chữ D hoa theo db.md §14/§29 — không đổi thành `description`.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Sale_Channel_Repository extends Hotel_Booking_Repository_Base {
    /** 6 field theo tài liệu, đúng thứ tự. */
    public const FIELDS = ['id', 'name', 'isActive', 'createdBy', 'createdDate', 'Description'];

    /** @param array<string,mixed> $channel */
    public function upsert_channel(array $channel): bool {
        $id = self::int_or_null($channel['id'] ?? null);
        if ($id === null) {
            return false;
        }
        return $this->upsert($this->table('hotel_sale_channels'), [
            'id' => $id,
            'name' => self::text_or_null($channel['name'] ?? null),
            'isActive' => self::bool_or_null($channel['isActive'] ?? null),
            'createdBy' => self::int_or_null($channel['createdBy'] ?? null),
            'createdDate' => Hotel_Booking_DateTime::for_storage($channel['createdDate'] ?? null),
            'Description' => self::text_or_null($channel['Description'] ?? null),
            'rawPayload' => (string) wp_json_encode($channel),
            'syncedAt' => Hotel_Booking_DateTime::utc_now(),
        ], ['id', 'createdBy', 'isActive']);
    }

    /** @return array<int,array<string,mixed>> */
    public function all(bool $activeOnly = false): array {
        $columns = '`' . implode('`,`', self::FIELDS) . '`';
        $table = $this->table('hotel_sale_channels');
        $sql = "SELECT {$columns} FROM `{$table}`" . ($activeOnly ? ' WHERE isActive = 1' : '') . ' ORDER BY id ASC';
        $rows = $this->db->get_results($sql, ARRAY_A);
        return is_array($rows) ? $rows : [];
    }
}
