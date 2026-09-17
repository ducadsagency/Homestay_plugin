<?php
/**
 * Khuyến mại phía plugin.
 *
 * document.md §5.1: promotion là object giá (ruleCode, label, amount, percent, appliesTo,
 * expiresAt), KHÔNG phải Order status. Task 3: "chỉ khi server xác minh rule".
 *
 * Rule cũ vẫn được giữ trong option để đối soát/khôi phục, nhưng không còn đi vào
 * availability hoặc báo giá. Rule mới được chọn theo chi nhánh, số ô lịch và số phòng.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Promotion_Engine {
    public const OPTION = 'hotel_booking_promotion_rules';

    /** @param array<int,array<string,mixed>>|null $rules */
    public function __construct(?array $rules = null) {
        // Giữ nguyên chữ ký cũ để caller hiện có không vỡ; input rule legacy luôn bị bỏ qua.
    }

    /**
     * Promotion hiển thị kèm từng hạng phòng ở API availability.
     *
     * @param int[] $roomClassIds
     * @return array<int,array<string,mixed>|null>
     */
    public function for_room_classes(array $roomClassIds): array {
        $out = [];
        foreach ($roomClassIds as $id) {
            $out[$id] = null;
        }
        return $out;
    }

    /**
     * Chọn duy nhất rule active có phần trăm cao nhất thỏa cả số ô và số phòng.
     * Ties giữ thứ tự đã lưu của option để kết quả ổn định.
     *
     * @return array{id:string,active:bool,minimumConsecutiveSlots:int,minimumRooms:int,percent:int}|null
     */
    public function best_match(int $branchId, int $slotCount, int $roomQuantity): ?array {
        if ($branchId <= 0 || $slotCount <= 0 || $roomQuantity <= 0) {
            return null;
        }

        $best = null;
        foreach (Hotel_Booking_Branch_Promotion_Rules::for_branch($branchId) as $rule) {
            if (!$rule['active']
                || $slotCount < $rule['minimumConsecutiveSlots']
                || $roomQuantity < $rule['minimumRooms']) {
                continue;
            }
            if ($best === null || $rule['percent'] > $best['percent']) {
                $best = $rule;
            }
        }

        return $best;
    }

    /**
     * Tính giảm giá trên tiền phòng.
     *
     * @param array<int,array{id:int,quantity:int,lineTotal:Hotel_Booking_Money}> $roomLines
     * @return array{discount:Hotel_Booking_Money,applied:array<int,array<string,mixed>>}
     */
    public function apply(array $roomLines): array {
        return ['discount' => Hotel_Booking_Money::zero(), 'applied' => []];
    }
}
