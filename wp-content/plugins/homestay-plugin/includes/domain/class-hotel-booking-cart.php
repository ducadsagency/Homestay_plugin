<?php
/**
 * Giỏ đặt phòng: đúng MỘT context, nhiều hạng phòng.
 *
 * document.md §1: "Một booking có thể có nhiều Room Class với quantity, nhưng chỉ một
 * branchId, counterType, checkInTime và checkOutTime. Context khác tạo Order khác."
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Cart {
    /** counterType hợp lệ khi TẠO booking. Giá trị 4 (tháng) chỉ đọc từ mirror. */
    private const CREATABLE_COUNTER_TYPES = [1, 2, 3];

    /** @var array<int,array{id:int,quantity:int,note:string}> */
    private array $roomClasses = [];

    public function __construct(
        private readonly int $branchId,
        private readonly int $counterType,
        private readonly DateTimeImmutable $checkInTime,
        private readonly DateTimeImmutable $checkOutTime
    ) {
        if ($branchId <= 0) {
            throw new InvalidArgumentException('branchId không hợp lệ.');
        }
        if (!in_array($counterType, self::CREATABLE_COUNTER_TYPES, true)) {
            throw new InvalidArgumentException('counterType chỉ nhận 1 (giờ), 2 (ngày) hoặc 3 (đêm).');
        }
        if ($checkOutTime <= $checkInTime) {
            throw new InvalidArgumentException('checkOutTime phải sau checkInTime.');
        }
    }

    public function add(int $roomClassId, int $quantity, string $note = ''): void {
        if ($roomClassId <= 0) {
            throw new InvalidArgumentException('Hạng phòng không hợp lệ.');
        }
        if ($quantity <= 0) {
            throw new InvalidArgumentException('Số lượng phòng phải là số nguyên dương.');
        }
        // Cùng một hạng phòng gửi nhiều dòng thì cộng dồn thay vì tạo dòng trùng.
        foreach ($this->roomClasses as $index => $room) {
            if ($room['id'] === $roomClassId) {
                $this->roomClasses[$index]['quantity'] += $quantity;
                if ($note !== '') {
                    $this->roomClasses[$index]['note'] = $note;
                }
                return;
            }
        }
        $this->roomClasses[] = ['id' => $roomClassId, 'quantity' => $quantity, 'note' => $note];
    }

    public function branchId(): int {
        return $this->branchId;
    }

    public function counterType(): int {
        return $this->counterType;
    }

    public function checkInTime(): DateTimeImmutable {
        return $this->checkInTime;
    }

    public function checkOutTime(): DateTimeImmutable {
        return $this->checkOutTime;
    }

    /** @return array<int,array{id:int,quantity:int,note:string}> */
    public function room_classes(): array {
        return $this->roomClasses;
    }

    public function is_empty(): bool {
        return $this->roomClasses === [];
    }

    public function total_quantity(): int {
        return array_sum(array_column($this->roomClasses, 'quantity'));
    }
}
