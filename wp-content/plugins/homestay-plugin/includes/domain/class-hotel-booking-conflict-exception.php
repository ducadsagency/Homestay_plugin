<?php
/**
 * Xung đột khi tạo booking — hết phòng, đổi version, sản phẩm ngừng bán.
 *
 * document.md §5.2 yêu cầu HTTP 409 kèm "roomClasses/product conflict cụ thể", chứ không
 * phải một thông báo chung chung. Frontend cần biết chính xác dòng nào hỏng để hiển thị.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Conflict_Exception extends RuntimeException {
    /** @param array<int,array<string,mixed>> $conflicts */
    private function __construct(string $message, private readonly array $conflicts) {
        parent::__construct($message);
    }

    /** @param array<int,array<string,mixed>> $conflicts */
    public static function from(array $conflicts, string $message = ''): self {
        if ($message === '') {
            $message = 'Một số lựa chọn không còn khả dụng theo KiotViet.';
        }
        return new self($message, array_values($conflicts));
    }

    /** @return array<string,mixed> */
    public static function room_class_quantity(int $roomClassId, int $requested, int $available): array {
        return [
            'type' => 'roomClass',
            'id' => $roomClassId,
            'requested' => $requested,
            'available' => $available,
            'reason' => 'insufficient_quantity',
        ];
    }

    /** @return array<string,mixed> */
    public static function room_class_version(int $roomClassId, int $expectedVersion, int $currentVersion): array {
        return [
            'type' => 'roomClass',
            'id' => $roomClassId,
            'expectedVersion' => $expectedVersion,
            'currentVersion' => $currentVersion,
            'reason' => 'version_changed',
        ];
    }

    /** @return array<string,mixed> */
    public static function room_class_unavailable(int $roomClassId): array {
        return ['type' => 'roomClass', 'id' => $roomClassId, 'reason' => 'unavailable'];
    }

    /** @return array<string,mixed> */
    public static function product(int $productId, string $reason): array {
        return ['type' => 'product', 'productId' => $productId, 'reason' => $reason];
    }

    /** @return array<int,array<string,mixed>> */
    public function conflicts(): array {
        return $this->conflicts;
    }
}
