<?php
/**
 * Cache catalog KiotViet (PLUGIN EXTENSION — document.md §4).
 *
 * Hai bảng `hotel_product_cache` và `hotel_room_class_cache` chỉ chứa payload thô + TTL.
 * Cố ý KHÔNG tách thành cột: db.md §21 cấm dựng schema cho Product/Room Class khi tài
 * liệu chưa mô tả các entity đó.
 *
 * Availability KHÔNG cache ở đây vì nó phụ thuộc khoảng thời gian check-in/check-out;
 * phần đó dùng transient TTL ngắn, xem Hotel_Booking_Catalog_Gateway.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Cache_Repository extends Hotel_Booking_Repository_Base {
    public const RESOURCE_PRODUCT = 'product';
    public const RESOURCE_ROOM_CLASS = 'room_class';

    private const CONFIG = [
        self::RESOURCE_PRODUCT => ['table' => 'hotel_product_cache', 'key' => 'productId'],
        self::RESOURCE_ROOM_CLASS => ['table' => 'hotel_room_class_cache', 'key' => 'roomClassId'],
    ];

    /**
     * Ghi danh sách item vào cache của một chi nhánh.
     *
     * @param array<int,array<string,mixed>> $items
     */
    public function put_many(string $resource, int $branchId, array $items, int $ttl): void {
        $config = self::CONFIG[$resource] ?? null;
        if ($config === null) {
            return;
        }
        $now = Hotel_Booking_DateTime::utc_now();
        $expires = gmdate('Y-m-d H:i:s', time() + max(1, $ttl));
        foreach ($items as $item) {
            $id = self::int_or_null($item['id'] ?? $item['productId'] ?? null);
            if ($id === null) {
                continue;
            }
            $this->upsert($this->table($config['table']), [
                $config['key'] => $id,
                'branchId' => $branchId,
                'payload' => (string) wp_json_encode($item),
                'cachedAt' => $now,
                'expiresAt' => $expires,
            ], [$config['key'], 'branchId']);
        }
    }

    /**
     * Đọc cache còn hạn của một chi nhánh.
     *
     * @return array<int,array<string,mixed>>
     */
    public function get_fresh(string $resource, int $branchId): array {
        $config = self::CONFIG[$resource] ?? null;
        if ($config === null) {
            return [];
        }
        $rows = $this->db->get_col($this->db->prepare(
            "SELECT payload FROM `{$this->table($config['table'])}`
WHERE branchId = %d AND expiresAt > %s ORDER BY `{$config['key']}` ASC",
            $branchId,
            Hotel_Booking_DateTime::utc_now()
        ));
        if (!is_array($rows)) {
            return [];
        }
        $items = [];
        foreach ($rows as $payload) {
            $decoded = json_decode((string) $payload, true);
            if (is_array($decoded)) {
                $items[] = $decoded;
            }
        }
        return $items;
    }

    /** Xoá cache của một chi nhánh (gọi sau event Order — document.md §7). */
    public function invalidate(?int $branchId = null): void {
        foreach (self::CONFIG as $config) {
            $table = $this->table($config['table']);
            if ($branchId === null) {
                $this->db->query("DELETE FROM `{$table}`");
                continue;
            }
            $this->db->query($this->db->prepare("DELETE FROM `{$table}` WHERE branchId = %d", $branchId));
        }
    }

    /** Dọn bản ghi hết hạn, gọi định kỳ để bảng cache không phình. */
    public function purge_expired(): void {
        foreach (self::CONFIG as $config) {
            $table = $this->table($config['table']);
            $this->db->query($this->db->prepare(
                "DELETE FROM `{$table}` WHERE expiresAt <= %s",
                Hotel_Booking_DateTime::utc_now()
            ));
        }
    }
}
