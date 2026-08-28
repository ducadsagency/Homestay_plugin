<?php
/**
 * Ghi và đọc booking của website.
 *
 * claim_slots() là trái tim của cơ chế chống đặt trùng: nó dựa hoàn toàn vào
 * UNIQUE KEY (roomId, slotId, slotDate). Không có khoá ứng dụng nào ở tầng PHP —
 * hai request đồng thời do MySQL phân xử, và bên thua nhận về danh sách ô đã mất.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Site_Booking_Repository extends Hotel_Booking_Repository_Base {
    public const STATUS_PENDING = 'pending';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_FAILED = 'failed';
    public const STATUS_UNKNOWN = 'unknown';

    /** Cột được phép ghi qua tham số $extra của mark(), danh sách trắng cứng trong code. */
    private const MARK_EXTRA_COLUMNS = ['kiotvietOrderUuid', 'syncError'];

    /** @return array<string,mixed>|null */
    public function find_by_idempotency(string $key): ?array {
        $table = $this->table('hotel_site_bookings');
        $row = $this->db->get_row(
            $this->db->prepare("SELECT * FROM `{$table}` WHERE idempotencyKey = %s", $key),
            ARRAY_A
        );
        return is_array($row) ? $row : null;
    }

    /** @return array<string,mixed>|null */
    public function find(string $uuid): ?array {
        $table = $this->table('hotel_site_bookings');
        $row = $this->db->get_row(
            $this->db->prepare("SELECT * FROM `{$table}` WHERE uuid = %s", $uuid),
            ARRAY_A
        );
        return is_array($row) ? $row : null;
    }

    /**
     * Tạo booking mới. Trùng khoá (uuid/code/idempotencyKey) PHẢI là lỗi thật, không được
     * âm thầm ghi đè đơn cũ.
     *
     * Truyền array_keys($row) làm $keepOnDuplicate: mọi cột đều "giữ nguyên khi trùng" nên
     * $updates trong upsert() rỗng và câu lệnh KHÔNG sinh ON DUPLICATE KEY UPDATE — thành
     * INSERT thuần. Nếu để upsert() sinh ON DUPLICATE KEY UPDATE như upsert thông thường,
     * hai request đồng thời cùng idempotencyKey mà cả hai đều trượt find_by_idempotency()
     * (TOCTOU) sẽ khiến request sau UPDATE đè lên hàng cũ và đặt uuid = VALUES(uuid) — đổi
     * khoá chính của một đơn đang tồn tại. Mọi hàng trong hotel_site_booking_slots trỏ
     * bookingUuid cũ trở thành mồ côi: ô vẫn bị chiếm nhưng không còn đơn nào nhận.
     *
     * @param array<string,mixed> $row
     */
    public function insert_booking(array $row): bool {
        $row['createdAt'] = Hotel_Booking_DateTime::utc_now();
        $row['updatedAt'] = $row['createdAt'];
        return $this->upsert(
            $this->table('hotel_site_bookings'),
            $row,
            ['branchId', 'adultQuantity', 'childQuantity'],
            array_keys($row)
        );
    }

    /**
     * Chiếm chỗ. Mỗi ô là một INSERT riêng để biết đích danh ô nào bị mất.
     *
     * Dùng INSERT IGNORE để hai request đồng thời không cần khoá ứng dụng: MySQL tự phân
     * xử qua UNIQUE KEY (roomId, slotId, slotDate). NHƯNG INSERT IGNORE hạ MỌI lỗi khôi
     * phục được (tràn số, cắt chuỗi, chuỗi DECIMAL sai định dạng...) xuống thành warning và
     * cũng trả về 0 hàng — giống hệt tín hiệu của trùng khoá. Vì vậy affected === 0 KHÔNG
     * được coi thẳng là "đã bị chiếm": phải SELECT xác nhận, nếu không khách sẽ bị báo nhầm
     * ô đã mất trong khi ô còn trống và lỗi thật (ghi hỏng) bị nuốt im lặng.
     *
     * @param array<int,array<string,mixed>> $slots
     * @return array<int,array<string,mixed>> ô KHÔNG chiếm được; rỗng nghĩa là thành công
     */
    public function claim_slots(string $uuid, array $slots): array {
        $table = $this->table('hotel_site_booking_slots');
        $lost = [];
        foreach ($slots as $slot) {
            $roomId = (int) $slot['roomId'];
            $slotId = (int) $slot['slotId'];
            $slotDate = (string) $slot['slotDate'];

            $affected = $this->db->query($this->db->prepare(
                "INSERT IGNORE INTO `{$table}` (bookingUuid, roomId, slotId, slotDate, price)
                 VALUES (%s, %d, %d, %s, %s)",
                $uuid,
                $roomId,
                $slotId,
                $slotDate,
                (string) $slot['price']
            ));

            if ($affected !== false && (int) $affected > 0) {
                continue;
            }

            $reason = $this->slot_taken($table, $roomId, $slotId, $slotDate, $uuid) ? 'already_booked' : 'write_failed';
            $lost[] = [
                'type' => 'slot',
                'roomId' => $roomId,
                'slotId' => $slotId,
                'slotDate' => $slotDate,
                'reason' => $reason,
            ];
        }
        return $lost;
    }

    /**
     * Có hàng nào đang thật sự chiếm đúng (roomId, slotId, slotDate) này hay không.
     *
     * Loại trừ bookingUuid của chính lời gọi hiện tại: hàm này chỉ được gọi khi INSERT IGNORE
     * báo 0 hàng, và nếu chính uuid đang gọi đã từng ghi được ô này ở một lần chạy trước
     * (ví dụ một luồng retry claim_slots() lại với cùng uuid), hàng đó KHÔNG phải bằng chứng
     * "bị người khác chiếm" — không loại trừ sẽ khiến đơn tự báo mất ô của chính mình.
     */
    private function slot_taken(string $table, int $roomId, int $slotId, string $slotDate, string $uuid): bool {
        $exists = $this->db->get_var($this->db->prepare(
            "SELECT 1 FROM `{$table}` WHERE roomId = %d AND slotId = %d AND slotDate = %s AND bookingUuid <> %s LIMIT 1",
            $roomId,
            $slotId,
            $slotDate,
            $uuid
        ));
        return $exists !== null;
    }

    public function delete_slots(string $uuid): void {
        $table = $this->table('hotel_site_booking_slots');
        $this->db->query($this->db->prepare("DELETE FROM `{$table}` WHERE bookingUuid = %s", $uuid));
    }

    public function delete_booking(string $uuid): void {
        $table = $this->table('hotel_site_bookings');
        $this->db->query($this->db->prepare("DELETE FROM `{$table}` WHERE uuid = %s", $uuid));
    }

    /**
     * Đổi trạng thái đơn.
     *
     * Dựng SET động, chỉ gồm những cột thực sự có mặt trong $extra, cộng với status và
     * updatedAt luôn ghi. Không dùng SET cố định luôn ghi cả kiotvietOrderUuid lẫn
     * syncError: một lời gọi mark() không mang theo hai khoá đó (ví dụ retry đối soát gọi
     * mark($uuid, STATUS_UNKNOWN) sau khi đã có mark($uuid, STATUS_CONFIRMED,
     * ['kiotvietOrderUuid' => ...]) trước đó) sẽ ghi đè chúng thành chuỗi rỗng, xoá mất
     * đường lần ra đơn KiotViet thật — và '' còn sai kiểu với cột char(36) NULL.
     *
     * Tên cột luôn lấy từ hằng số MARK_EXTRA_COLUMNS (danh sách trắng cứng), không bao giờ
     * lấy từ khoá của $extra — $extra chỉ được dùng để lấy giá trị.
     *
     * @param array<string,mixed> $extra kiotvietOrderUuid, syncError; cột không truyền thì
     *                                     giữ nguyên giá trị cũ, không bị xoá trắng
     */
    public function mark(string $uuid, string $status, array $extra = []): void {
        $table = $this->table('hotel_site_bookings');
        $assignments = ['status = %s', 'updatedAt = %s'];
        $values = [$status, Hotel_Booking_DateTime::utc_now()];

        foreach (self::MARK_EXTRA_COLUMNS as $column) {
            if (!array_key_exists($column, $extra)) {
                continue;
            }
            $value = $extra[$column];
            if ($value === null) {
                $assignments[] = "`{$column}` = NULL";
                continue;
            }
            $assignments[] = "`{$column}` = %s";
            $values[] = (string) $value;
        }

        $values[] = $uuid;
        $this->db->query($this->db->prepare(
            'UPDATE `' . $table . '` SET ' . implode(', ', $assignments) . ' WHERE uuid = %s',
            ...$values
        ));
    }

    /**
     * Danh sách đơn cho màn quản trị.
     *
     * @param array<string,mixed> $filters status, limit
     * @return array<int,array<string,mixed>>
     */
    public function recent(array $filters = []): array {
        $table = $this->table('hotel_site_bookings');
        $limit = max(1, min(200, (int) ($filters['limit'] ?? 50)));
        $status = (string) ($filters['status'] ?? '');
        $allowed = [self::STATUS_PENDING, self::STATUS_CONFIRMED, self::STATUS_FAILED, self::STATUS_UNKNOWN];

        if (in_array($status, $allowed, true)) {
            $sql = $this->db->prepare(
                "SELECT * FROM `{$table}` WHERE status = %s ORDER BY createdAt DESC LIMIT %d",
                $status,
                $limit
            );
        } else {
            $sql = $this->db->prepare("SELECT * FROM `{$table}` ORDER BY createdAt DESC LIMIT %d", $limit);
        }
        $rows = $this->db->get_results($sql, ARRAY_A);
        return is_array($rows) ? $rows : [];
    }
}
