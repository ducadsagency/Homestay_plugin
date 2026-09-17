<?php
/**
 * Dựng lịch slot từ lịch vận hành đã cấu hình và availability thật của KiotViet.
 *
 * Giá, tên, ID và trạng thái luôn lấy từ catalog KiotViet. Cấu hình bên dưới chỉ mô tả
 * giờ mở bán để frontend không tự bịa slot. Site có thể thay toàn bộ cấu hình qua filter
 * `hotel_booking_calendar_schedules` khi đã có mapping ID ổn định.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Availability_Grid {
    public const MAX_DAYS = 14;

    private Hotel_Booking_Calendar_Schedule $schedule;

    public function __construct(private readonly Hotel_Booking_Catalog_Source $catalog, ?array $schedules = null) {
        $this->schedule = new Hotel_Booking_Calendar_Schedule($schedules);
    }

    /**
     * @return array{branch:array{id:int,name:string},from:string,days:int,rooms:array<int,array<string,mixed>>}
     */
    public function for_branch(int $branchId, DateTimeImmutable $from, int $days): array {
        if ($branchId <= 0 || $days < 1 || $days > self::MAX_DAYS) {
            throw new InvalidArgumentException('Khoảng lịch không hợp lệ.');
        }

        $branch = $this->branch($branchId);
        $result = [
            'branch' => ['id' => $branchId, 'name' => (string) ($branch['branchName'] ?? $branch['name'] ?? '')],
            'from' => $from->format('Y-m-d'),
            'days' => $days,
            'rooms' => [],
        ];
        $branchName = (string) $result['branch']['name'];
        $scheduledRooms = $this->schedule->rooms_for_branch($branchName);
        if ($scheduledRooms === []) {
            return $result;
        }

        foreach ($scheduledRooms as $roomSchedule) {
            if (!is_array($roomSchedule) || !is_string($roomSchedule['name'] ?? null)) {
                continue;
            }
            $room = ['roomClassId' => 0, 'name' => $roomSchedule['name'], 'slots' => []];
            foreach ($this->schedule->slots_for_room($branchName, $roomSchedule['name'], $from, $days) as $slot) {
                $checkIn = $slot['checkInTime'];
                $checkOut = $slot['checkOutTime'];
                $available = Hotel_Booking_Catalog_Dto::availability(
                    $this->catalog->availability($branchId, $checkIn, $checkOut),
                    [],
                    1
                );
                $item = $this->room_item($available, $roomSchedule['name']);
                if ($item === null) {
                    continue;
                }
                if ($room['roomClassId'] === 0) {
                    $room['roomClassId'] = (int) $item['roomClassId'];
                    $room['name'] = (string) $item['name'];
                }
                $room['slots'][] = [
                    'serviceDate' => $slot['serviceDate'],
                    'checkInTime' => $checkIn->format(DATE_ATOM),
                    'checkOutTime' => $checkOut->format(DATE_ATOM),
                    'displayTime' => $slot['displayTime'],
                    'price' => $item['price'],
                    'status' => $checkOut <= Hotel_Booking_DateTime::now() ? 'past' : $item['status'],
                    'promotion' => null,
                ];
            }
            if ($room['roomClassId'] > 0) {
                $result['rooms'][] = $room;
            }
        }
        return $result;
    }

    /** @return array<string,mixed> */
    private function branch(int $branchId): array {
        foreach ($this->catalog->branches() as $branch) {
            if (is_array($branch) && (int) ($branch['id'] ?? 0) === $branchId) {
                return $branch;
            }
        }
        throw new InvalidArgumentException('Chi nhánh không tồn tại.');
    }

    /** @param array<int,array<string,mixed>> $items */
    private function room_item(array $items, string $roomName): ?array {
        foreach ($items as $item) {
            if (self::same_name((string) ($item['name'] ?? ''), $roomName)) {
                return $item;
            }
        }
        return null;
    }

    private static function same_name(string $left, string $right): bool {
        $normalize = static function (string $value): string {
            $value = trim($value);
            return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
        };
        return $normalize($left) !== '' && $normalize($left) === $normalize($right);
    }

}
