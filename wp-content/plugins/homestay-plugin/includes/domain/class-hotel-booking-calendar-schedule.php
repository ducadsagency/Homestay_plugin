<?php
/**
 * Nguồn duy nhất cho thứ tự ô lịch và xác minh selection của booking.
 *
 * Khoảng nghỉ vận hành giữa hai ô không làm đứt chuỗi: thứ tự khai báo trong
 * schedule là authority. Điều này phải dùng chung giữa grid và quote để client
 * không thể tự khai số khung giờ hưởng khuyến mãi.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Calendar_Schedule {
    private const MAX_DAYS = 32;

    /** @var array<int,array<string,mixed>> */
    private array $schedules;

    /** @param array<int,array<string,mixed>>|null $schedules */
    public function __construct(?array $schedules = null) {
        $this->schedules = $schedules ?? self::defaults();
    }

    /** @return array<int,array<string,mixed>> */
    public function rooms_for_branch(string $branchName): array {
        foreach ($this->schedules as $schedule) {
            if (is_array($schedule) && self::same_name((string) ($schedule['branchName'] ?? ''), $branchName)) {
                $rooms = $schedule['rooms'] ?? [];
                return is_array($rooms) ? array_values(array_filter($rooms, 'is_array')) : [];
            }
        }
        return [];
    }

    /**
     * @return array<int,array{serviceDate:string,checkInTime:DateTimeImmutable,checkOutTime:DateTimeImmutable,displayTime:string}>
     */
    public function slots_for_room(string $branchName, string $roomName, DateTimeImmutable $from, int $days): array {
        if ($days < 1 || $days > self::MAX_DAYS || $roomName === '') {
            return [];
        }
        $room = $this->room_for($branchName, $roomName);
        if ($room === null) {
            return [];
        }
        $slots = [];
        $firstDay = $from->setTimezone(Hotel_Booking_Settings::kiotviet_timezone())->setTime(0, 0);
        for ($offset = 0; $offset < $days; $offset++) {
            $day = $firstDay->modify('+' . $offset . ' days');
            foreach (($room['slots'] ?? []) as $slot) {
                if (!is_array($slot) || !is_string($slot['start'] ?? null) || !is_string($slot['end'] ?? null)) {
                    continue;
                }
                [$checkIn, $checkOut] = self::slot_times($day, $slot['start'], $slot['end']);
                $slots[] = [
                    'serviceDate' => $day->format('Y-m-d'),
                    'checkInTime' => $checkIn,
                    'checkOutTime' => $checkOut,
                    'displayTime' => $slot['start'] . '–' . $slot['end'],
                ];
            }
        }
        return $slots;
    }

    /**
     * @param array<int,array{checkInTime:DateTimeImmutable,checkOutTime:DateTimeImmutable}> $slots
     * @return array{slotCount:int,checkInTime:DateTimeImmutable,checkOutTime:DateTimeImmutable}|null
     */
    public function selected_range(string $branchName, string $roomName, array $slots): ?array {
        if ($slots === [] || count($slots) > 100) {
            return null;
        }
        $first = $slots[0] ?? null;
        $last = $slots[array_key_last($slots)] ?? null;
        if (!is_array($first) || !is_array($last)
            || !($first['checkInTime'] ?? null) instanceof DateTimeImmutable
            || !($last['checkOutTime'] ?? null) instanceof DateTimeImmutable) {
            return null;
        }
        $timezone = Hotel_Booking_Settings::kiotviet_timezone();
        $from = $first['checkInTime']->setTimezone($timezone)->setTime(0, 0);
        $lastDay = $last['checkOutTime']->setTimezone($timezone)->setTime(0, 0);
        $days = (int) $from->diff($lastDay)->format('%a') + 2;
        if ($days < 1 || $days > self::MAX_DAYS) {
            return null;
        }
        $configured = $this->slots_for_room($branchName, $roomName, $from, $days);
        $length = count($slots);
        for ($start = 0, $max = count($configured) - $length; $start <= $max; $start++) {
            $matches = true;
            foreach ($slots as $offset => $selected) {
                if (!is_array($selected)
                    || !($selected['checkInTime'] ?? null) instanceof DateTimeImmutable
                    || !($selected['checkOutTime'] ?? null) instanceof DateTimeImmutable
                    || $configured[$start + $offset]['checkInTime']->getTimestamp() !== $selected['checkInTime']->getTimestamp()
                    || $configured[$start + $offset]['checkOutTime']->getTimestamp() !== $selected['checkOutTime']->getTimestamp()) {
                    $matches = false;
                    break;
                }
            }
            if ($matches) {
                return [
                    'slotCount' => $length,
                    'checkInTime' => $configured[$start]['checkInTime'],
                    'checkOutTime' => $configured[$start + $length - 1]['checkOutTime'],
                ];
            }
        }
        return null;
    }

    /** @return array<string,mixed>|null */
    private function room_for(string $branchName, string $roomName): ?array {
        foreach ($this->rooms_for_branch($branchName) as $room) {
            if (self::same_name((string) ($room['name'] ?? ''), $roomName)) {
                return $room;
            }
        }
        return null;
    }

    /** @return array{0:DateTimeImmutable,1:DateTimeImmutable} */
    private static function slot_times(DateTimeImmutable $day, string $start, string $end): array {
        $checkIn = DateTimeImmutable::createFromFormat('Y-m-d H:i', $day->format('Y-m-d') . ' ' . $start, $day->getTimezone());
        $checkOut = DateTimeImmutable::createFromFormat('Y-m-d H:i', $day->format('Y-m-d') . ' ' . $end, $day->getTimezone());
        if (!$checkIn instanceof DateTimeImmutable || !$checkOut instanceof DateTimeImmutable) {
            throw new InvalidArgumentException('Khung giờ cấu hình không hợp lệ.');
        }
        if ($checkOut <= $checkIn) {
            $checkOut = $checkOut->modify('+1 day');
        }
        return [$checkIn, $checkOut];
    }

    private static function same_name(string $left, string $right): bool {
        $normalize = static function (string $value): string {
            $value = trim($value);
            return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
        };
        return $normalize($left) !== '' && $normalize($left) === $normalize($right);
    }

    /** @return array<int,array<string,mixed>> */
    private static function defaults(): array {
        $centralHourlySlots = [];
        for ($hour = 9; $hour < 22; $hour++) {
            $centralHourlySlots[] = ['start' => sprintf('%02d:00', $hour), 'end' => sprintf('%02d:00', $hour + 1)];
        }
        $schedules = [
            ['branchName' => 'Chi nhánh trung tâm', 'rooms' => [
                ['name' => 'Chung', 'slots' => $centralHourlySlots],
            ]],
            ['branchName' => 'HOME 2', 'rooms' => [
                ['name' => 'Phòng Xanh', 'slots' => [['start' => '09:00', 'end' => '12:00'], ['start' => '13:00', 'end' => '16:00'], ['start' => '17:00', 'end' => '20:00'], ['start' => '21:00', 'end' => '08:00']]],
                ['name' => 'Phòng Hồng', 'slots' => [['start' => '10:00', 'end' => '14:00'], ['start' => '15:00', 'end' => '17:00'], ['start' => '18:00', 'end' => '20:00'], ['start' => '21:00', 'end' => '09:00']]],
                ['name' => 'Phòng Cam', 'slots' => [['start' => '08:00', 'end' => '12:00'], ['start' => '13:00', 'end' => '17:00'], ['start' => '18:00', 'end' => '21:00'], ['start' => '22:00', 'end' => '07:00']]],
            ]],
            ['branchName' => 'HOME 1', 'rooms' => [['name' => 'Phòng Mây', 'slots' => [['start' => '09:00', 'end' => '15:00'], ['start' => '16:00', 'end' => '19:00'], ['start' => '20:00', 'end' => '08:00']]]]],
            ['branchName' => 'HOME 3', 'rooms' => [['name' => 'Phòng Blackpink', 'slots' => [['start' => '09:00', 'end' => '12:00'], ['start' => '13:00', 'end' => '19:00'], ['start' => '20:00', 'end' => '08:00']]]]],
            ['branchName' => 'HOME 4', 'rooms' => [['name' => 'Phòng Blue', 'slots' => [['start' => '08:00', 'end' => '16:00'], ['start' => '17:00', 'end' => '20:00'], ['start' => '21:00', 'end' => '07:00']]]]],
            ['branchName' => 'HOME 5', 'rooms' => [['name' => 'Phòng Ruby', 'slots' => [['start' => '12:00', 'end' => '20:00'], ['start' => '22:00', 'end' => '10:00']]]]],
            ['branchName' => 'BẾN TRE', 'rooms' => [
                ['name' => 'Phòng Olive', 'slots' => [['start' => '08:00', 'end' => '12:00'], ['start' => '13:00', 'end' => '17:00'], ['start' => '18:00', 'end' => '21:00'], ['start' => '22:00', 'end' => '07:00']]],
                ['name' => 'Phòng Red', 'slots' => [['start' => '09:00', 'end' => '17:00'], ['start' => '18:00', 'end' => '21:00'], ['start' => '22:00', 'end' => '08:00']]],
            ]],
        ];
        return apply_filters('hotel_booking_calendar_schedules', $schedules);
    }
}
