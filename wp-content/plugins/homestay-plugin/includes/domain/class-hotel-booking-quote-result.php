<?php
/**
 * Kết quả báo giá.
 *
 * Tách làm hai phần có chủ đích:
 * - to_public_array(): thứ được phép trả cho frontend (document.md §5);
 * - verified_room_classes(): dữ liệu đã đối chiếu KiotViet, CHỈ dùng nội bộ để dựng
 *   payload Order. Không bao giờ đi ra REST response.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Quote_Result {
    /**
     * @param array<int,array<string,mixed>> $lines
     * @param array<int,array{id:int,quantity:int,price:string,note:string,version:int}> $verifiedRoomClasses
     * @param array<int,array{productId:int,quantity:int,unitPrice:string,lineTotal:string}> $addonLines
     * @param array<int,array<string,mixed>> $appliedPromotions
     * @param array{ruleId:string,percent:int,minimumConsecutiveSlots:int,minimumRooms:int,discount:float}|null $promotion
     */
    public function __construct(
        private readonly Hotel_Booking_Money $roomSubtotal,
        private readonly Hotel_Booking_Money $addonSubtotal,
        private readonly Hotel_Booking_Money $promotionDiscount,
        private readonly array $lines,
        private readonly array $verifiedRoomClasses,
        private readonly array $addonLines,
        private readonly array $appliedPromotions,
        private readonly int $ttlSeconds,
        private readonly ?array $promotion = null
    ) {}

    public function total(): Hotel_Booking_Money {
        return $this->roomSubtotal->plus($this->addonSubtotal)->minus($this->promotionDiscount);
    }

    public function room_subtotal(): Hotel_Booking_Money {
        return $this->roomSubtotal;
    }

    public function addon_subtotal(): Hotel_Booking_Money {
        return $this->addonSubtotal;
    }

    public function promotion_discount(): Hotel_Booking_Money {
        return $this->promotionDiscount;
    }

    /** @return array<int,array{id:int,quantity:int,price:string,note:string,version:int}> */
    public function verified_room_classes(): array {
        return $this->verifiedRoomClasses;
    }

    /** @return array<int,array{productId:int,quantity:int,unitPrice:string,lineTotal:string}> */
    public function addon_lines(): array {
        return $this->addonLines;
    }

    /** @return array<int,array<string,mixed>> */
    public function applied_promotions(): array {
        return $this->appliedPromotions;
    }

    /** @return array{ruleId:string,percent:int,minimumConsecutiveSlots:int,minimumRooms:int,discount:float}|null */
    public function promotion(): ?array {
        return $this->promotion;
    }

    /**
     * Response công khai. document.md §5 gọi trường này là `lines` (số ít dạng gộp),
     * không phải roomLines/addonLines.
     *
     * @return array<string,mixed>
     */
    public function to_public_array(): array {
        return [
            'roomSubtotal' => $this->roomSubtotal->to_number(),
            'addonSubtotal' => $this->addonSubtotal->to_number(),
            'promotionDiscount' => $this->promotionDiscount->to_number(),
            'total' => $this->total()->to_number(),
            'lines' => $this->lines,
            'promotion' => $this->promotion,
            'expiresAt' => gmdate('c', time() + $this->ttlSeconds),
        ];
    }
}
