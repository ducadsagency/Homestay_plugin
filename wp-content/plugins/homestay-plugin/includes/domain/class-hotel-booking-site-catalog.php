<?php
/**
 * Đổ dữ liệu thật vào bảng lịch.
 *
 * Hotel_Booking_Grid_Provider cố ý không biết dữ liệu nằm ở đâu; nó mở bốn filter rồi
 * chờ. Trước đây không có nguồn dữ liệu THẬT nào hook vào nên bảng luôn trống — chỉ có
 * nguồn xem thử, và nó chỉ chạy khi bật preview="1". Lớp này là nguồn thật.
 *
 * Không sửa Grid_Provider, không sửa Grid_Schema, không sửa CSS.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Site_Catalog {
    private static bool $registered = false;

    public static function register(): void {
        if (self::$registered) {
            return;
        }
        self::$registered = true;

        add_filter('hotel_booking_grid_branches', [self::class, 'branches'], 10, 2);
        add_filter('hotel_booking_grid_rooms', [self::class, 'rooms'], 10, 2);
        add_filter('hotel_booking_grid_cells', [self::class, 'cells'], 10, 2);
        add_filter('hotel_booking_grid_promotions', [self::class, 'promotions'], 10, 2);
    }

    /**
     * @param mixed $items
     * @param array<string,mixed> $context
     * @return array<int,array<string,mixed>>
     */
    public static function branches(mixed $items, array $context): array {
        // Nguồn xem thử chạy ở priority 5 và đã điền sẵn; không giẫm lên nó.
        if (is_array($items) && $items !== []) {
            return $items;
        }
        $out = [];
        foreach (self::repository()->branches() as $branch) {
            $out[] = [
                'id' => (string) $branch['id'],
                'name' => $branch['name'],
                'subtitle' => '',
                'badge' => '',
                'disabled' => false,
            ];
        }
        return $out;
    }

    /**
     * @param mixed $items
     * @param array<string,mixed> $context
     * @return array<int,array<string,mixed>>
     */
    public static function rooms(mixed $items, array $context): array {
        if (is_array($items) && $items !== []) {
            return $items;
        }
        $out = [];
        foreach (self::rooms_of($context) as $room) {
            $out[] = self::map_room($room);
        }
        return $out;
    }

    /**
     * Đổi một dòng phòng của database sang hình dạng mà Grid_Schema chấp nhận.
     *
     * Public và thuần (không $wpdb) để PHPUnit kiểm được hợp đồng dữ liệu này mà không
     * cần dựng WordPress — đây là chỗ dễ lệch nhất khi schema đổi.
     *
     * @param array<string,mixed> $room
     * @return array<string,mixed>
     */
    public static function map_room(array $room): array {
        $slots = [];
        foreach ($room['slots'] as $slot) {
            $slots[] = self::map_slot($slot);
        }
        return [
            'id' => (string) $room['id'],
            'name' => (string) $room['name'],
            'subtitle' => '',
            'colors' => ['accent' => (string) $room['accentColor']],
            'slots' => $slots,
        ];
    }

    /**
     * @param array<string,mixed> $slot
     * @return array<string,mixed>
     */
    public static function map_slot(array $slot): array {
        $overnight = (int) $slot['isOvernight'] === 1;
        return [
            'id' => (string) $slot['id'],
            // Trình duyệt cần con số này để biết hai ca có liền kề không. Không gửi thì JS
            // phải đoán bằng vị trí mảng, và đoán sai ngay khi có ca bị tắt bán.
            'sortOrder' => (int) $slot['sortOrder'],
            'start' => self::clock((int) $slot['startMinute']),
            'end' => self::clock((int) $slot['endMinute']),
            'duration' => self::duration_text($slot),
            'durationMinutes' => self::duration_minutes($slot),
            'overnight' => $overnight,
            'icon' => $overnight ? 'moon' : '',
            'price' => (float) $slot['price'],
        ];
    }

    /**
     * @param mixed $cells
     * @param array<string,mixed> $context
     * @return array<string,array<string,mixed>>
     */
    public static function cells(mixed $cells, array $context): array {
        if (is_array($cells) && $cells !== []) {
            return $cells;
        }
        $rooms = self::rooms_of($context);
        if ($rooms === []) {
            return [];
        }
        $range = self::range($context);
        $roomIds = array_map(static fn(array $room): int => $room['id'], $rooms);

        $out = [];
        foreach (self::repository()->occupied($roomIds, $range['from'], $range['to']) as $row) {
            $key = Hotel_Booking_Grid_Schema::cell_key(
                (string) $row['roomId'],
                (string) $row['slotId'],
                $row['slotDate']
            );
            $out[$key] = ['status' => 'booked'];
        }
        return $out;
    }

    /**
     * Bảng combo hiện dưới lưới. Đây là thông tin cho khách đọc; số tiền thật do
     * Hotel_Booking_Combo_Pricer tính ở phía máy chủ.
     *
     * @param mixed $items
     * @param array<string,mixed> $context
     * @return array<int,array<string,mixed>>
     */
    public static function promotions(mixed $items, array $context): array {
        if (is_array($items) && $items !== []) {
            return $items;
        }
        $rooms = self::rooms_of($context);
        if ($rooms === []) {
            return [];
        }
        $rules = self::repository()->combo_rules();

        $out = [];
        foreach ($rooms as $room) {
            $tiers = self::tiers_for($room, $rules, count($room['slots']));
            if ($tiers === []) {
                continue;
            }
            $conditions = [];
            foreach ($tiers as $count => $percent) {
                $conditions[] = sprintf(
                    /* translators: 1: số khung giờ liền kề, 2: phần trăm giảm. */
                    __('%1$d khung giờ liền kề giảm %2$s%%', 'homestay-plugin'),
                    $count,
                    self::trim_percent($percent)
                );
            }
            $out[] = [
                'id' => 'combo-' . $room['id'],
                'title' => sprintf(
                    /* translators: %s là tên phòng. */
                    __('Ưu đãi combo phòng %s', 'homestay-plugin'),
                    $room['name']
                ),
                'description' => __('Chọn các khung giờ liền kề trong cùng một ngày để được giảm giá.', 'homestay-plugin'),
                'conditions' => $conditions,
                // $conditions chỉ là CHỮ cho người đọc. $tiers là SỐ cho JS tính tiền.
                // Thiếu nó thì Grid_Schema mặc định percent = 0, khối "Tổng cộng" hiện giá
                // đầy đủ trong khi banner ngay bên cạnh nói đang giảm giá — và máy chủ vẫn
                // tính đúng giá đã giảm, nên số khách nhìn thấy khác số thật sự bị tính.
                'tiers' => $tiers,
                'status' => 'active',
                'appliesTo' => ['rooms' => [(string) $room['id']], 'minSlots' => 2],
            ];
        }
        return $out;
    }

    /* ------------------------------------------------------------ nội bộ */

    /**
     * Phòng của cơ sở đang mở. Phòng chưa map KiotViet bị loại — thà không bán còn hơn
     * bán rồi không đẩy được đơn.
     *
     * @param array<string,mixed> $context
     * @return array<int,array<string,mixed>>
     */
    private static function rooms_of(array $context): array {
        $repository = self::repository();
        $branchId = (int) ($context['branchId'] ?? 0);
        if ($branchId <= 0) {
            $branches = $repository->branches();
            $branchId = $branches === [] ? 0 : (int) $branches[0]['id'];
        }
        if ($branchId <= 0) {
            return [];
        }
        return array_values(array_filter(
            $repository->rooms($branchId),
            static fn(array $room): bool => $room['kiotvietRoomClassId'] > 0 && $room['slots'] !== []
        ));
    }

    /**
     * Mức combo áp cho một phòng, đã giải quyết theo tầng phòng rồi cơ sở rồi mặc định.
     * Dùng chính Combo_Pricer để hiển thị không bao giờ lệch với số tiền thật.
     *
     * @param array<string,mixed> $room
     * @param array<int,array<string,mixed>> $rules
     * @return array<int,string> slotCount => phần trăm
     */
    private static function tiers_for(array $room, array $rules, int $slotCount): array {
        $out = [];
        for ($count = 2; $count <= $slotCount; $count++) {
            $lines = [];
            for ($position = 0; $position < $count; $position++) {
                $lines[] = [
                    'roomId' => $room['id'],
                    'branchId' => $room['branchId'],
                    'slotId' => $position + 1,
                    'slotDate' => '1970-01-01',
                    'sortOrder' => $position + 1,
                    'price' => '0',
                ];
            }
            $priced = Hotel_Booking_Combo_Pricer::price($lines, $rules);
            $percent = (string) ($priced['runs'][0]['percent'] ?? '0');
            if ($percent !== '0') {
                $out[$count] = $percent;
            }
        }
        return $out;
    }

    /** "25.0000" -> "25", "42.5000" -> "42.5" */
    private static function trim_percent(string $percent): string {
        return str_contains($percent, '.') ? rtrim(rtrim($percent, '0'), '.') : $percent;
    }

    /**
     * @param array<string,mixed> $context
     * @return array{from:string,to:string}
     */
    private static function range(array $context): array {
        $range = Hotel_Booking_Grid_Provider::normalize_range(
            (string) ($context['from'] ?? ''),
            (int) ($context['days'] ?? Hotel_Booking_Grid_Provider::DEFAULT_DAYS)
        );
        try {
            $from = new DateTimeImmutable($range['from'] . ' 00:00:00', wp_timezone());
        } catch (Exception $error) {
            return ['from' => $range['from'], 'to' => $range['from']];
        }
        $to = $from->modify('+' . ($range['days'] - 1) . ' day');
        return [
            'from' => $range['from'],
            'to' => $to instanceof DateTimeImmutable ? $to->format('Y-m-d') : $range['from'],
        ];
    }

    private static function clock(int $minute): string {
        return sprintf('%02d:%02d', intdiv($minute, 60) % 24, $minute % 60);
    }

    /** @param array<string,mixed> $slot */
    private static function duration_minutes(array $slot): int {
        $start = (int) $slot['startMinute'];
        $end = (int) $slot['endMinute'];
        return $end > $start ? $end - $start : (1440 - $start) + $end;
    }

    /** @param array<string,mixed> $slot */
    private static function duration_text(array $slot): string {
        $minutes = self::duration_minutes($slot);
        $hours = intdiv($minutes, 60);
        if ($minutes % 60 === 0) {
            /* translators: %d là số giờ của khung giờ. */
            return sprintf(__('%d giờ', 'homestay-plugin'), $hours);
        }
        /* translators: 1: số giờ, 2: số phút lẻ. */
        return sprintf(__('%1$d giờ %2$d phút', 'homestay-plugin'), $hours, $minutes % 60);
    }

    private static function repository(): Hotel_Booking_Site_Catalog_Repository {
        return Hotel_Booking_Site_Catalog_Repository::make();
    }
}
