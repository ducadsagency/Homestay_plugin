<?php
/**
 * Nạp dữ liệu khởi tạo: 6 cơ sở, 9 phòng, toàn bộ ca và giá, 12 dòng quy tắc combo.
 *
 * Chạy đúng một lần, có cờ trong wp_options. Không ghi đè nếu đã có dữ liệu — db.md §24
 * cấm tạo dữ liệu demo, còn đây là dữ liệu vận hành thật do chủ nhà cung cấp.
 *
 * kiotvietBranchId và kiotvietRoomClassId để trống: chủ nhà phải tự điền trong màn quản
 * trị. Phòng chưa có kiotvietRoomClassId sẽ không xuất hiện trên lưới.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Site_Seeder {
    public const OPTION = 'hotel_booking_site_seeded';

    /**
     * Bảng giá thật. Mỗi ca: [nhãn, giờ bắt đầu, giờ kết thúc, giá, qua đêm].
     * Giờ kết thúc nhỏ hơn hoặc bằng giờ bắt đầu nghĩa là ca vắt qua nửa đêm.
     */
    private const CATALOG = [
        ['HOM 1', 'hom-1', [
            ['MÂY', 'may', '#7a4b8b', [
                ['Khung 1', 9, 15, '370000', false],
                ['Khung 2', 16, 19, '270000', false],
                ['Qua đêm', 20, 8, '420000', true],
            ]],
        ]],
        ['HOM 2', 'hom-2', [
            ['XANH', 'xanh', '#1f5f8b', [
                ['Khung 1', 9, 12, '240000', false],
                ['Khung 2', 13, 16, '240000', false],
                ['Khung 3', 17, 20, '240000', false],
                ['Qua đêm', 21, 8, '400000', true],
            ]],
            ['HỒNG', 'hong', '#8b2b4b', [
                ['Khung 1', 10, 14, '290000', false],
                ['Khung 2', 15, 17, '200000', false],
                ['Khung 3', 18, 20, '200000', false],
                ['Qua đêm', 21, 9, '400000', true],
            ]],
            ['CAM', 'cam', '#8b5a2b', [
                ['Khung 1', 8, 12, '290000', false],
                ['Khung 2', 13, 17, '290000', false],
                ['Khung 3', 18, 21, '240000', false],
                ['Qua đêm', 22, 7, '350000', true],
            ]],
        ]],
        ['HOME 3', 'home-3', [
            ['BLACKPINK', 'blackpink', '#8b2b6f', [
                ['Khung 1', 9, 12, '270000', false],
                ['Khung 2', 13, 19, '370000', false],
                ['Qua đêm', 20, 8, '420000', true],
            ]],
        ]],
        ['HOME 4', 'home-4', [
            ['BLUE', 'blue', '#2b6f8b', [
                ['Khung 1', 8, 16, '520000', false],
                ['Khung 2', 17, 20, '320000', false],
                ['Qua đêm', 21, 7, '520000', true],
            ]],
        ]],
        ['HOME 5', 'home-5', [
            ['RUBY', 'ruby', '#a01f3c', [
                ['Khung 1', 12, 20, '520000', false],
                ['Qua đêm', 22, 10, '520000', true],
            ]],
        ]],
        ['BẾN TRE', 'ben-tre', [
            ['OLIVE', 'olive', '#17694a', [
                ['Khung 1', 8, 12, '299000', false],
                ['Khung 2', 13, 17, '299000', false],
                ['Khung 3', 18, 21, '249000', false],
                ['Qua đêm', 22, 7, '449000', true],
            ]],
            ['RED', 'red', '#a3232b', [
                ['Khung 1', 9, 17, '399000', false],
                ['Khung 2', 18, 21, '249000', false],
                ['Qua đêm', 22, 8, '499000', true],
            ]],
        ]],
    ];

    /** Mặc định toàn hệ thống: slotCount => phần trăm giảm. */
    private const DEFAULT_COMBO = [2 => '25', 3 => '30', 4 => '40'];

    /**
     * Override theo phòng, khoá là slug phòng. Chỉ ghi những mức KHÁC mặc định:
     * XANH và HỒNG trùng mặc định hoàn toàn nên không có mặt ở đây.
     */
    private const ROOM_COMBO = [
        'cam' => [4 => '42'],
        'may' => [3 => '35'],
        'blackpink' => [3 => '35'],
        'blue' => [3 => '47'],
        'ruby' => [2 => '30'],
        'olive' => [3 => '40', 4 => '53'],
        'red' => [2 => '20', 3 => '47'],
    ];

    public static function maybe_seed(): void {
        if (!self::claim()) {
            return;
        }
        global $wpdb;
        $branches = Hotel_Booking_Schema::table('hotel_site_branches');
        if (!Hotel_Booking_Migrator::table_exists($branches)) {
            // Nhánh này CHƯA ghi dòng nào — không giống abort giữa chừng insert ở dưới
            // (nơi đã có dữ liệu dở dang nên PHẢI giữ cờ 'running' để không tự chạy lại).
            // Ở đây chưa chạm bảng nào cả nên thả cờ là an toàn, để request sau (khi
            // migrator đã tạo xong bảng) tự giành lại và seed bình thường.
            delete_option(self::OPTION);
            Hotel_Booking_Logger::error('Seeder bỏ qua: bảng hotel_site_branches chưa tồn tại lúc plugins_loaded chạy.');
            return;
        }
        // Đã có dữ liệu (chủ nhà tự nhập trước khi seeder kịp chạy) thì chỉ đánh dấu.
        if ((int) $wpdb->get_var("SELECT COUNT(*) FROM `{$branches}`") > 0) {
            update_option(self::OPTION, '1', false);
            return;
        }

        $roomIds = self::insert_catalog($wpdb, $branches);
        if ($roomIds === null || !self::insert_combo_rules($wpdb, $roomIds)) {
            // Cờ giữ nguyên 'running': không đánh dấu xong khi seeding bị bỏ dở giữa chừng.
            return;
        }
        update_option(self::OPTION, '1', false);
    }

    /**
     * Giành quyền chạy seeder bằng add_option(). Đúng một request thắng, các request còn
     * lại nhận false và thoát ngay, không chạm bảng nào — nhưng CƠ CHẾ không phải là
     * "UNIQUE KEY chặn câu INSERT thứ hai". Câu lệnh thật trong core là
     * `INSERT ... ON DUPLICATE KEY UPDATE` (wp-includes/option.php:1140), nó KHÔNG bao giờ
     * báo lỗi trùng khoá. Kẻ thua nhận false vì UPDATE ghi đè đúng giá trị cũ nên MySQL
     * báo 0 hàng bị ảnh hưởng, `$wpdb->query()` trả 0, và add_option() coi 0 là thất bại.
     *
     * HỆ QUẢ PHẢI NHỚ KHI SỬA: an toàn ở đây phụ thuộc việc claim() luôn ghi CÙNG MỘT
     * chuỗi hằng 'running'. Đổi sang giá trị biến thiên (timestamp, PID... để dễ debug —
     * một việc rất tự nhiên) thì UPDATE thật sự đổi giá trị, MySQL báo có hàng bị ảnh
     * hưởng cho CẢ HAI request, cả hai cùng thắng, và seeder chạy hai lần trong im lặng.
     *
     * Nếu tiến trình chết giữa chừng (mất kết nối, PHP timeout, insert lỗi...), cờ sẽ kẹt
     * ở 'running' và seeder sẽ KHÔNG tự chạy lại. Đây là đánh đổi có chủ đích: cờ kẹt để
     * quản trị viên tự kiểm tra còn hơn để danh mục bị seed nửa vời rồi tự lặp lại làm
     * hỏng thêm (VD: gắn nhầm phòng vào branchId cũ vì insert trước đó thất bại).
     */
    private static function claim(): bool {
        return add_option(self::OPTION, 'running', '', false);
    }

    /**
     * @return array<string,int>|null slug phòng => id; null nếu một insert thất bại giữa
     *     chừng — dừng ngay, không gắn phòng/ca tiếp theo vào branchId/roomId đã cũ hoặc sai.
     */
    private static function insert_catalog(wpdb $db, string $branches): ?array {
        $roomsTable = Hotel_Booking_Schema::table('hotel_site_rooms');
        $slotsTable = Hotel_Booking_Schema::table('hotel_site_slots');
        $roomIds = [];
        $branchOrder = 0;

        foreach (self::CATALOG as [$branchName, $branchSlug, $rooms]) {
            $branchOrder++;
            $result = $db->query($db->prepare(
                "INSERT INTO `{$branches}` (name, slug, kiotvietBranchId, sortOrder, active) VALUES (%s, %s, NULL, %d, 1)",
                $branchName,
                $branchSlug,
                $branchOrder
            ));
            $branchId = (int) $db->insert_id;
            if ($result === false || $branchId <= 0) {
                Hotel_Booking_Logger::error("Seed cơ sở thất bại, dừng seeding: slug={$branchSlug}");
                return null;
            }
            $roomOrder = 0;

            foreach ($rooms as [$roomName, $roomSlug, $accent, $slots]) {
                $roomOrder++;
                $result = $db->query($db->prepare(
                    "INSERT INTO `{$roomsTable}` (branchId, name, slug, kiotvietRoomClassId, accentColor, sortOrder, active)
                     VALUES (%d, %s, %s, NULL, %s, %d, 1)",
                    $branchId,
                    $roomName,
                    $roomSlug,
                    $accent,
                    $roomOrder
                ));
                $roomId = (int) $db->insert_id;
                if ($result === false || $roomId <= 0) {
                    Hotel_Booking_Logger::error("Seed phòng thất bại, dừng seeding: slug={$roomSlug} branchId={$branchId}");
                    return null;
                }
                $roomIds[$roomSlug] = $roomId;
                $slotOrder = 0;

                foreach ($slots as [$label, $startHour, $endHour, $price, $overnight]) {
                    $slotOrder++;
                    $start = $startHour * 60;
                    $end = $endHour * 60;
                    $result = $db->query($db->prepare(
                        "INSERT INTO `{$slotsTable}`
                         (roomId, label, startMinute, endMinute, crossesMidnight, isOvernight, price, sortOrder, active)
                         VALUES (%d, %s, %d, %d, %d, %d, %s, %d, 1)",
                        $roomId,
                        $label,
                        $start,
                        $end,
                        $end <= $start ? 1 : 0,
                        $overnight ? 1 : 0,
                        $price,
                        $slotOrder
                    ));
                    if ($result === false) {
                        Hotel_Booking_Logger::error("Seed ca thất bại, dừng seeding: roomId={$roomId} label={$label}");
                        return null;
                    }
                }
            }
        }
        return $roomIds;
    }

    /**
     * @param array<string,int> $roomIds
     * @return bool false nếu một insert thất bại giữa chừng — dừng ngay, không thử các
     *     dòng còn lại, để maybe_seed() giữ nguyên cờ 'running' thay vì báo xong sai sự thật.
     */
    private static function insert_combo_rules(wpdb $db, array $roomIds): bool {
        $table = Hotel_Booking_Schema::table('hotel_site_combo_rules');
        $insert = static function (string $scope, int $refId, int $count, string $percent) use ($db, $table): bool {
            $result = $db->query($db->prepare(
                "INSERT INTO `{$table}` (scope, refId, slotCount, discountPercent) VALUES (%s, %d, %d, %s)",
                $scope,
                $refId,
                $count,
                $percent
            ));
            if ($result === false) {
                Hotel_Booking_Logger::error("Seed quy tắc combo thất bại, dừng seeding: scope={$scope} refId={$refId} slotCount={$count}");
                return false;
            }
            return true;
        };

        foreach (self::DEFAULT_COMBO as $count => $percent) {
            if (!$insert(Hotel_Booking_Combo_Pricer::SCOPE_GLOBAL, 0, $count, $percent)) {
                return false;
            }
        }
        foreach (self::ROOM_COMBO as $slug => $tiers) {
            if (!isset($roomIds[$slug])) {
                continue;
            }
            foreach ($tiers as $count => $percent) {
                if (!$insert(Hotel_Booking_Combo_Pricer::SCOPE_ROOM, $roomIds[$slug], $count, $percent)) {
                    return false;
                }
            }
        }
        return true;
    }
}
