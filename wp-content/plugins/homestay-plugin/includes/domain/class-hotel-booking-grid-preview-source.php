<?php
/**
 * Nguồn dữ liệu XEM THỬ cho bảng lịch.
 *
 * Vì sao tồn tại: giao diện lịch cố ý không bịa dữ liệu, nên khi chưa cắm backend thì
 * bảng trống trơn và không ai kiểm tra được bố cục, sticky, cuộn hay tương tác. Lớp này
 * sinh ra một bộ dữ liệu bằng thuật toán để dựng thử giao diện.
 *
 * BA ĐIỀU PHẢI NHỚ:
 *   1. Chỉ chạy khi người dùng ghi rõ preview="1" trong shortcode.
 *   2. Không phải dữ liệu thật, không lấy từ KiotViet, không lưu vào đâu cả.
 *   3. Nhãn đều là chuỗi đánh số chung chung, không phải nội dung của một cơ sở cụ thể.
 *
 * Số ngẫu nhiên dùng LCG có seed nên cùng seed sẽ ra cùng bảng — tránh việc mỗi lần tải
 * trang lại thấy một bảng khác, và giữ cache trang nhất quán.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Grid_Preview_Source {
    private const BRANCH_COUNT = 3;
    private const BASE_PRICE = 120000;
    private const PRICE_STEP = 30000;

    /** @var array<string,int> */
    private static array $options = [];
    private static bool $attached = false;

    /** @param array<string,int> $options rooms, slots, seed */
    public static function attach(array $options = []): void {
        self::$options = [
            'rooms' => max(1, min(12, (int) ($options['rooms'] ?? 4))),
            'slots' => max(1, min(8, (int) ($options['slots'] ?? 3))),
            'seed' => max(1, (int) ($options['seed'] ?? 1)),
        ];

        if (self::$attached) {
            return;
        }
        self::$attached = true;

        add_filter('hotel_booking_grid_branches', [self::class, 'branches'], 5);
        add_filter('hotel_booking_grid_rooms', [self::class, 'rooms'], 5);
        add_filter('hotel_booking_grid_cells', [self::class, 'cells'], 5, 2);
        add_filter('hotel_booking_grid_promotions', [self::class, 'promotions'], 5, 2);
    }

    public static function detach(): void {
        if (!self::$attached) {
            return;
        }
        self::$attached = false;

        remove_filter('hotel_booking_grid_branches', [self::class, 'branches'], 5);
        remove_filter('hotel_booking_grid_rooms', [self::class, 'rooms'], 5);
        remove_filter('hotel_booking_grid_cells', [self::class, 'cells'], 5);
        remove_filter('hotel_booking_grid_promotions', [self::class, 'promotions'], 5);
    }

    /**
     * @param mixed $items
     * @return array<int,array<string,mixed>>
     */
    public static function branches(mixed $items): array {
        if (is_array($items) && $items !== []) {
            return $items;
        }
        $out = [];
        for ($index = 1; $index <= self::BRANCH_COUNT; $index++) {
            $out[] = [
                'id' => 'b' . $index,
                /* translators: %d là số thứ tự chi nhánh trong dữ liệu xem thử. */
                'name' => sprintf(__('Chi nhánh %d', 'homestay-plugin'), $index),
                'subtitle' => '',
                'badge' => '',
                'disabled' => false,
            ];
        }
        return $out;
    }

    /**
     * @param mixed $items
     * @return array<int,array<string,mixed>>
     */
    public static function rooms(mixed $items): array {
        if (is_array($items) && $items !== []) {
            return $items;
        }
        $rooms = (int) (self::$options['rooms'] ?? 4);
        $palette = ['#1f5f8b', '#17694a', '#7a4b8b', '#8b5a2b', '#2b6f8b', '#8b2b4b'];

        $out = [];
        for ($index = 1; $index <= $rooms; $index++) {
            // Số khung giờ lệch nhau giữa các phòng, để kiểm tra đúng yêu cầu "không cố định".
            $slotCount = (int) (self::$options['slots'] ?? 3) + ($index % 2);
            $out[] = [
                'id' => 'r' . $index,
                /* translators: %d là số thứ tự phòng trong dữ liệu xem thử. */
                'name' => sprintf(__('Phòng %d', 'homestay-plugin'), $index),
                'subtitle' => '',
                'colors' => ['accent' => $palette[($index - 1) % count($palette)]],
                'slots' => self::slots($index, $slotCount),
            ];
        }
        return $out;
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

        $days = self::days($context);
        $rooms = self::rooms([]);
        $random = self::random();

        $out = [];
        foreach ($rooms as $room) {
            foreach ($room['slots'] as $slot) {
                foreach ($days as $date) {
                    $roll = $random();
                    $status = 'available';
                    $promotionId = '';
                    if ($roll < 22) {
                        $status = 'booked';
                    } elseif ($roll < 32) {
                        $status = 'promotion';
                        $promotionId = 'p1';
                    } elseif ($roll < 36) {
                        $status = 'disabled';
                    }
                    $out[Hotel_Booking_Grid_Schema::cell_key($room['id'], $slot['id'], $date)] = [
                        'status' => $status,
                        'price' => $slot['price'],
                        'promotionId' => $promotionId,
                    ];
                }
            }
        }
        return $out;
    }

    /**
     * @param mixed $items
     * @param array<string,mixed> $context
     * @return array<int,array<string,mixed>>
     */
    public static function promotions(mixed $items, array $context): array {
        if (is_array($items) && $items !== []) {
            return $items;
        }
        $days = self::days($context);
        $first = (string) ($days[0] ?? '');
        $last = (string) ($days[count($days) - 1] ?? $first);

        return [
            [
                'id' => 'p1',
                'title' => __('Ưu đãi cho khung giờ khuyến mãi', 'homestay-plugin'),
                'description' => __('Dữ liệu xem thử: giảm giá cho các ô đang mang trạng thái khuyến mãi.', 'homestay-plugin'),
                'conditions' => [__('Áp dụng cho ô có gắn khuyến mãi', 'homestay-plugin')],
                'percent' => 15,
                'bonusMinutes' => 30,
                'startsAt' => $first,
                'endsAt' => $last,
                'status' => 'active',
                'highlight' => true,
                'appliesTo' => ['minSlots' => 1],
            ],
            [
                'id' => 'p2',
                'title' => __('Ưu đãi khi đặt nhiều khung giờ', 'homestay-plugin'),
                'description' => __('Dữ liệu xem thử: giảm thêm khi chọn từ 3 khung giờ trở lên.', 'homestay-plugin'),
                'conditions' => [__('Chọn tối thiểu 3 khung giờ', 'homestay-plugin')],
                'percent' => 5,
                'startsAt' => $first,
                'endsAt' => $last,
                'status' => 'active',
                'appliesTo' => ['minSlots' => 3],
            ],
        ];
    }

    /* ------------------------------------------------------------ nội bộ */

    /**
     * Khung giờ chia đều trong ngày; ca cuối của phòng chẵn là ca qua đêm.
     *
     * @return array<int,array<string,mixed>>
     */
    private static function slots(int $roomIndex, int $count): array {
        $out = [];
        $startHour = 8;
        $length = max(2, (int) floor(14 / max(1, $count)));

        for ($index = 0; $index < $count; $index++) {
            $from = $startHour + ($index * $length);
            $to = $from + $length;
            $overnight = ($index === $count - 1) && ($roomIndex % 2 === 0);
            if ($overnight) {
                $to = 30; // 06:00 hôm sau
            }
            $out[] = [
                'id' => 's' . ($index + 1),
                'start' => sprintf('%02d:00', $from % 24),
                'end' => sprintf('%02d:00', $to % 24),
                /* translators: %d là số giờ của khung giờ. */
                'duration' => sprintf(__('%d giờ', 'homestay-plugin'), $to - $from),
                'durationMinutes' => ($to - $from) * 60,
                'overnight' => $overnight,
                'icon' => $overnight ? 'moon' : '',
                'price' => self::BASE_PRICE + ($index * self::PRICE_STEP) + (($roomIndex - 1) * self::PRICE_STEP),
            ];
        }
        return $out;
    }

    /**
     * Lặp lại đúng khoảng ngày mà provider đã sinh, để khoá ô khớp nhau.
     *
     * @param array<string,mixed> $context
     * @return array<int,string>
     */
    private static function days(array $context): array {
        $from = (string) ($context['from'] ?? '');
        $count = (int) ($context['days'] ?? 7);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) !== 1) {
            $from = (string) wp_date('Y-m-d');
        }

        try {
            $cursor = new DateTimeImmutable($from . ' 00:00:00', wp_timezone());
        } catch (Exception $error) {
            return [];
        }

        $out = [];
        for ($index = 0; $index < max(1, $count); $index++) {
            $date = $cursor->modify('+' . $index . ' day');
            if ($date instanceof DateTimeImmutable) {
                $out[] = $date->format('Y-m-d');
            }
        }
        return $out;
    }

    /**
     * LCG có seed: trả về hàm sinh số 0..99, lặp lại được.
     *
     * @return callable():int
     */
    private static function random(): callable {
        $state = (int) (self::$options['seed'] ?? 1);
        return static function () use (&$state): int {
            $state = ($state * 1103515245 + 12345) % 2147483648;
            return (int) floor($state / 21474836);
        };
    }
}
