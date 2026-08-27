<?php
/**
 * Đọc danh mục của website: cơ sở, phòng, ca, quy tắc combo, và các ô đã bị chiếm.
 *
 * Chỉ đọc. Ghi danh mục là việc của màn quản trị, ghi booking là việc của
 * Hotel_Booking_Site_Booking_Repository.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Site_Catalog_Repository extends Hotel_Booking_Repository_Base {
    /** @return array<int,array<string,mixed>> */
    public function branches(): array {
        $table = $this->table('hotel_site_branches');
        $rows = $this->db->get_results(
            "SELECT id, name, slug, kiotvietBranchId, sortOrder FROM `{$table}` WHERE active = 1 ORDER BY sortOrder ASC, id ASC",
            ARRAY_A
        );
        if (!is_array($rows)) {
            return [];
        }
        return array_map(static fn(array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'slug' => (string) $row['slug'],
            'kiotvietBranchId' => (int) $row['kiotvietBranchId'],
            'sortOrder' => (int) $row['sortOrder'],
        ], $rows);
    }

    /** @return array<int,array<string,mixed>> phòng đang bán của một cơ sở, kèm slots */
    public function rooms(int $branchId): array {
        $table = $this->table('hotel_site_rooms');
        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT id, branchId, name, accentColor, kiotvietRoomClassId FROM `{$table}`
                 WHERE branchId = %d AND active = 1 ORDER BY sortOrder ASC, id ASC",
                $branchId
            ),
            ARRAY_A
        );
        if (!is_array($rows) || $rows === []) {
            return [];
        }
        $slots = $this->slots(array_map(static fn(array $row): int => (int) $row['id'], $rows));

        return array_map(static fn(array $row): array => [
            'id' => (int) $row['id'],
            'branchId' => (int) $row['branchId'],
            'name' => (string) $row['name'],
            'accentColor' => (string) $row['accentColor'],
            'kiotvietRoomClassId' => (int) $row['kiotvietRoomClassId'],
            'slots' => $slots[(int) $row['id']] ?? [],
        ], $rows);
    }

    /**
     * Một phòng bất kể active, dùng cho màn quản trị và luồng đặt.
     *
     * JOIN sang bảng cơ sở để lấy kèm kiotvietBranchId: payload gửi KiotViet cần cả mã
     * cơ sở lẫn mã hạng phòng, và để service tự tra lần nữa là thêm một truy vấn thừa.
     *
     * @return array<string,mixed>|null
     */
    public function room(int $roomId): ?array {
        $rooms = $this->table('hotel_site_rooms');
        $branches = $this->table('hotel_site_branches');
        $row = $this->db->get_row(
            $this->db->prepare(
                "SELECT r.id, r.branchId, r.name, r.slug, r.accentColor, r.kiotvietRoomClassId,
                        r.sortOrder, r.active, b.kiotvietBranchId
                 FROM `{$rooms}` r LEFT JOIN `{$branches}` b ON b.id = r.branchId
                 WHERE r.id = %d",
                $roomId
            ),
            ARRAY_A
        );
        if (!is_array($row)) {
            return null;
        }
        $slots = $this->slots([$roomId]);
        $row['id'] = (int) $row['id'];
        $row['branchId'] = (int) $row['branchId'];
        $row['kiotvietRoomClassId'] = (int) $row['kiotvietRoomClassId'];
        $row['kiotvietBranchId'] = (int) $row['kiotvietBranchId'];
        $row['sortOrder'] = (int) $row['sortOrder'];
        $row['active'] = (int) $row['active'];
        $row['slots'] = $slots[$roomId] ?? [];
        return $row;
    }

    /**
     * Ca của nhiều phòng trong một truy vấn — tránh N+1 khi lưới có chín phòng.
     *
     * @param array<int,int> $roomIds
     * @return array<int,array<int,array<string,mixed>>> roomId => danh sách ca
     */
    public function slots(array $roomIds): array {
        $ids = array_values(array_unique(array_map('intval', $roomIds)));
        if ($ids === []) {
            return [];
        }
        $table = $this->table('hotel_site_slots');
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT id, roomId, label, startMinute, endMinute, crossesMidnight, isOvernight, price, sortOrder
                 FROM `{$table}` WHERE roomId IN ({$placeholders}) AND active = 1
                 ORDER BY roomId ASC, sortOrder ASC, id ASC",
                ...$ids
            ),
            ARRAY_A
        );
        if (!is_array($rows)) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['roomId']][] = [
                'id' => (int) $row['id'],
                'label' => (string) $row['label'],
                'startMinute' => (int) $row['startMinute'],
                'endMinute' => (int) $row['endMinute'],
                'crossesMidnight' => (int) $row['crossesMidnight'],
                'isOvernight' => (int) $row['isOvernight'],
                'price' => (string) $row['price'],
                'sortOrder' => (int) $row['sortOrder'],
            ];
        }
        return $out;
    }

    /**
     * Ô đã bị chiếm trong khoảng ngày. Chỉ trả khoá, không trả thông tin khách.
     *
     * @param array<int,int> $roomIds
     * @return array<int,array<string,mixed>>
     */
    public function occupied(array $roomIds, string $from, string $to): array {
        $ids = array_values(array_unique(array_map('intval', $roomIds)));
        if ($ids === []) {
            return [];
        }
        $table = $this->table('hotel_site_booking_slots');
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT roomId, slotId, slotDate FROM `{$table}`
                 WHERE roomId IN ({$placeholders}) AND slotDate BETWEEN %s AND %s",
                ...array_merge($ids, [$from, $to])
            ),
            ARRAY_A
        );
        if (!is_array($rows)) {
            return [];
        }
        return array_map(static fn(array $row): array => [
            'roomId' => (int) $row['roomId'],
            'slotId' => (int) $row['slotId'],
            'slotDate' => (string) $row['slotDate'],
        ], $rows);
    }

    /** @return array<int,array<string,mixed>> */
    public function combo_rules(): array {
        $table = $this->table('hotel_site_combo_rules');
        $rows = $this->db->get_results(
            "SELECT scope, refId, slotCount, discountPercent FROM `{$table}` ORDER BY slotCount ASC",
            ARRAY_A
        );
        if (!is_array($rows)) {
            return [];
        }
        return array_map(static fn(array $row): array => [
            'scope' => (string) $row['scope'],
            'refId' => (int) $row['refId'],
            'slotCount' => (int) $row['slotCount'],
            'discountPercent' => (string) $row['discountPercent'],
        ], $rows);
    }
}
