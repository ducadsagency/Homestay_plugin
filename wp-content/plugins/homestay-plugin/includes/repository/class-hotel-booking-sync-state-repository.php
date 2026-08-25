<?php
/**
 * Checkpoint đồng bộ (PLUGIN EXTENSION — document.md §4).
 *
 * Column `cursorValue` thay cho tên `cursor` trong tài liệu vì CURSOR là reserved word
 * của MySQL 8. Bảng là extension nên đổi tên ở đây không vi phạm zero-rename.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Sync_State_Repository extends Hotel_Booking_Repository_Base {
    public function touch(string $resource, ?string $cursorValue = null): void {
        $this->upsert($this->table('hotel_sync_state'), [
            'resource' => $resource,
            'cursorValue' => $cursorValue,
            'lastSyncedAt' => Hotel_Booking_DateTime::utc_now(),
            'lastError' => null,
        ]);
    }

    public function record_error(string $resource, string $error): void {
        $this->upsert($this->table('hotel_sync_state'), [
            'resource' => $resource,
            'lastError' => substr($error, 0, 1000),
        ], [], ['cursorValue', 'lastSyncedAt']);
    }

    /** @return array<int,array<string,mixed>> */
    public function all(): array {
        $rows = $this->db->get_results(
            "SELECT resource, cursorValue, lastSyncedAt, lastError FROM `{$this->table('hotel_sync_state')}` ORDER BY resource ASC",
            ARRAY_A
        );
        return is_array($rows) ? $rows : [];
    }
}
