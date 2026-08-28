<?php
/**
 * Đọc danh mục cho MÀN QUẢN TRỊ: cơ sở, phòng, ca — KHÔNG lọc active.
 *
 * Khác với Hotel_Booking_Site_Catalog_Repository (mô hình đọc của mặt tiền website), vốn
 * lọc `active = 1` ở hầu hết truy vấn để khách không thấy phòng/ca đã tắt. Dùng repository
 * đó cho màn quản trị tạo ra cửa sập một chiều: tắt một ca/phòng/cơ sở là nó biến mất khỏi
 * form sửa và không còn đường bật lại qua giao diện (task-12-addendum.md mục A11).
 *
 * Vì vậy repository này luôn trả đủ bản ghi kể cả đã tắt, và luôn SELECT cột `active` — kể
 * cả slots(), nơi repository của khách cố tình KHÔNG select cột đó vì mặt tiền không cần.
 * Thiếu cột `active` ở đây là hỏng ngay: checked($slot['active'], 1) ở catalog-room.php sẽ
 * đọc khoá không tồn tại, mọi ô "Đang bán" hiện ra không tích, và bấm Lưu một cái là tắt
 * sạch toàn bộ ca của phòng.
 *
 * Chỉ đọc. Ghi danh mục là việc của Hotel_Booking_Catalog_Page (đã chốt trong docblock của
 * repository mặt tiền — "Ghi danh mục là việc của màn quản trị").
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Site_Catalog_Admin_Repository extends Hotel_Booking_Repository_Base {
    /** @return array<int,array<string,mixed>> mọi cơ sở kể cả đã tắt, kèm active */
    public function branches(): array {
        $table = $this->table('hotel_site_branches');
        $rows = $this->db->get_results(
            "SELECT id, name, slug, kiotvietBranchId, sortOrder, active FROM `{$table}` ORDER BY sortOrder ASC, id ASC",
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
            'active' => (int) $row['active'],
        ], $rows);
    }

    /** @return array<int,array<string,mixed>> mọi phòng của một cơ sở kể cả đã tắt, kèm slots và active */
    public function rooms(int $branchId): array {
        $table = $this->table('hotel_site_rooms');
        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT id, branchId, name, accentColor, kiotvietRoomClassId, active FROM `{$table}`
                 WHERE branchId = %d ORDER BY sortOrder ASC, id ASC",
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
            'active' => (int) $row['active'],
            'slots' => $slots[(int) $row['id']] ?? [],
        ], $rows);
    }

    /**
     * Một phòng bất kể active, kèm active và toàn bộ ca của nó (kể cả ca đã tắt) — màn
     * quản trị cần thấy ca đã tắt để bật lại được, không chỉ để hiển thị.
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
     * Ca của nhiều phòng trong một truy vấn, KỂ CẢ đã tắt, và CÓ cột active.
     *
     * @param array<int,int> $roomIds
     * @return array<int,array<int,array<string,mixed>>> roomId => danh sách ca, sắp theo
     *   sortOrder rồi id — đúng thứ tự "liền kề" mà Combo_Pricer/Site_Booking_Service đọc.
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
                "SELECT id, roomId, label, startMinute, endMinute, crossesMidnight, isOvernight, price, sortOrder, active
                 FROM `{$table}` WHERE roomId IN ({$placeholders})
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
                'active' => (int) $row['active'],
            ];
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> kèm id — cần để màn quản trị xoá từng quy tắc */
    public function combo_rules(): array {
        $table = $this->table('hotel_site_combo_rules');
        $rows = $this->db->get_results(
            "SELECT id, scope, refId, slotCount, discountPercent FROM `{$table}` ORDER BY slotCount ASC",
            ARRAY_A
        );
        if (!is_array($rows)) {
            return [];
        }
        return array_map(static fn(array $row): array => [
            'id' => (int) $row['id'],
            'scope' => (string) $row['scope'],
            'refId' => (int) $row['refId'],
            'slotCount' => (int) $row['slotCount'],
            'discountPercent' => (string) $row['discountPercent'],
        ], $rows);
    }
}
