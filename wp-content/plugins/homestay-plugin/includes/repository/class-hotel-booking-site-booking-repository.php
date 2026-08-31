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

            // affected 0/false không tự nó nói lên điều gì: phải đọc CHỦ SỞ HỮU thật sự của ô
            // để phân biệt ba khả năng còn lại (xem docblock slot_owner()).
            $owner = $this->slot_owner($table, $roomId, $slotId, $slotDate);
            if ($owner === $uuid) {
                // Hàng đang giữ ô chính là uuid đang gọi claim_slots() lần này: ô đã được
                // CHIẾM THÀNH CÔNG từ một lần ghi trước đó (ví dụ luồng retry gọi lại với cùng
                // uuid), INSERT IGNORE vừa rồi chỉ đụng UNIQUE KEY với chính hàng của mình.
                // Đây không phải mất ô — đưa vào $lost sẽ khiến đơn tự báo mất ô của chính nó.
                continue;
            }

            $reason = $owner === null ? 'write_failed' : 'already_booked';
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
     * bookingUuid của hàng đang giữ đúng (roomId, slotId, slotDate) này, hoặc null nếu không
     * có hàng nào khớp.
     *
     * Trả về chủ sở hữu thay vì bool vì affected === 0/false từ INSERT IGNORE có BA nguyên
     * nhân khác nhau cần phân biệt, không phải hai: (1) không có hàng nào — ghi thất bại thật
     * sự (write_failed); (2) có hàng, chủ sở hữu là uuid KHÁC — ô đã bị người khác chiếm
     * (already_booked); (3) có hàng, chủ sở hữu là CHÍNH uuid đang gọi — ô đã được chính đơn
     * này chiếm từ trước, không phải lỗi. Một hàm trả bool (như slot_taken() bản cũ) chỉ tách
     * được "có hàng hay không", không tách được ca (2) khỏi ca (3), nên phải đọc thẳng
     * bookingUuid ra để claim_slots() tự so sánh.
     *
     * Không còn lọc "AND bookingUuid <> %s": chính vì cần thấy được cả chủ sở hữu trùng uuid
     * để nhận diện ca (3), lọc nó ra sẽ xoá mất tín hiệu cần thiết.
     */
    private function slot_owner(string $table, int $roomId, int $slotId, string $slotDate): ?string {
        $owner = $this->db->get_var($this->db->prepare(
            "SELECT bookingUuid FROM `{$table}` WHERE roomId = %d AND slotId = %d AND slotDate = %s LIMIT 1",
            $roomId,
            $slotId,
            $slotDate
        ));
        return $owner === null ? null : (string) $owner;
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

    /**
     * Ghi nhận một lần dò lại KiotViet chưa đi tới kết luận.
     *
     * Cũng đẩy updatedAt lên: unknown_to_reconcile() lọc theo updatedAt, nên mỗi lần bump
     * tự động đẩy đơn ra khỏi lượt quét kế tiếp — nhịp thử lại chính là chu kỳ quét, không
     * cần bộ đếm thời gian riêng.
     */
    public function bump_reconcile_attempts(string $uuid): void {
        $table = $this->table('hotel_site_bookings');
        $this->db->query($this->db->prepare(
            "UPDATE `{$table}` SET reconcileAttempts = reconcileAttempts + 1, updatedAt = %s WHERE uuid = %s",
            Hotel_Booking_DateTime::utc_now(),
            $uuid
        ));
    }

    /**
     * Các đơn `unknown` tới lượt dò lại: đủ già (không đụng đơn mà push() có khi còn đang
     * chạy dở) và chưa vượt trần số lần dò. Đơn vượt trần KHÔNG bị đổi trạng thái — nó vẫn
     * là unknown, hiện trong bộ lọc "Chờ đối soát" của trang quản trị, chỉ là máy thôi
     * tự dò và chờ người bấm nút Đối soát.
     *
     * @return array<int,array<string,mixed>>
     */
    public function unknown_to_reconcile(int $olderThanSeconds, int $maxAttempts, int $limit): array {
        $table = $this->table('hotel_site_bookings');
        $cutoff = gmdate('Y-m-d H:i:s', time() - max(0, $olderThanSeconds));
        $rows = $this->db->get_results($this->db->prepare(
            "SELECT * FROM `{$table}`
             WHERE status = %s AND reconcileAttempts < %d AND updatedAt <= %s
             ORDER BY updatedAt ASC LIMIT %d",
            self::STATUS_UNKNOWN,
            max(1, $maxAttempts),
            $cutoff,
            max(1, min(50, $limit))
        ), ARRAY_A);
        return is_array($rows) ? $rows : [];
    }
}
