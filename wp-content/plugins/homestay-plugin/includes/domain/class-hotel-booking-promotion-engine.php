<?php
/**
 * Khuyến mại phía plugin.
 *
 * document.md §5.1: promotion là object giá (ruleCode, label, amount, percent, appliesTo,
 * expiresAt), KHÔNG phải Order status. Task 3: "chỉ khi server xác minh rule".
 *
 * Rule đọc từ option của plugin, không bao giờ nhận từ frontend. Chưa cấu hình rule nào
 * thì trả null — cố ý KHÔNG bịa ra khuyến mại.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Promotion_Engine {
    public const OPTION = 'hotel_booking_promotion_rules';

    /** @var array<int,array<string,mixed>> */
    private array $rules;

    /** @param array<int,array<string,mixed>>|null $rules */
    public function __construct(?array $rules = null) {
        $this->rules = $rules ?? self::stored_rules();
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
            $rule = $this->match($id);
            $out[$id] = $rule === null ? null : self::to_dto($rule);
        }
        return $out;
    }

    /**
     * Tính giảm giá trên tiền phòng.
     *
     * @param array<int,array{id:int,quantity:int,lineTotal:Hotel_Booking_Money}> $roomLines
     * @return array{discount:Hotel_Booking_Money,applied:array<int,array<string,mixed>>}
     */
    public function apply(array $roomLines): array {
        $discount = Hotel_Booking_Money::zero();
        $applied = [];
        foreach ($roomLines as $line) {
            $rule = $this->match($line['id']);
            if ($rule === null) {
                continue;
            }
            $lineDiscount = self::line_discount($rule, $line['lineTotal']);
            if ($lineDiscount->is_zero()) {
                continue;
            }
            $discount = $discount->plus($lineDiscount);
            $applied[] = [
                'ruleCode' => (string) $rule['ruleCode'],
                'amount' => $lineDiscount->to_decimal(),
                'meta' => ['roomClassId' => $line['id'], 'quantity' => $line['quantity']],
            ];
        }
        return ['discount' => $discount, 'applied' => $applied];
    }

    /** @return array<int,array<string,mixed>> */
    private static function stored_rules(): array {
        $rules = get_option(self::OPTION, []);
        return is_array($rules) ? array_values(array_filter($rules, 'is_array')) : [];
    }

    /** @return array<string,mixed>|null */
    private function match(int $roomClassId): ?array {
        $now = time();
        foreach ($this->rules as $rule) {
            if (empty($rule['ruleCode']) || empty($rule['active'])) {
                continue;
            }
            $expiresAt = isset($rule['expiresAt']) ? strtotime((string) $rule['expiresAt']) : false;
            if ($expiresAt !== false && $expiresAt < $now) {
                continue;
            }
            $appliesTo = $rule['appliesTo'] ?? 'all';
            if ($appliesTo === 'all' || (is_array($appliesTo) && in_array($roomClassId, array_map('intval', $appliesTo), true))) {
                return $rule;
            }
        }
        return null;
    }

    /** @param array<string,mixed> $rule */
    private static function line_discount(array $rule, Hotel_Booking_Money $lineTotal): Hotel_Booking_Money {
        if (isset($rule['percent']) && is_numeric($rule['percent'])) {
            $percent = max(0, min(100, (int) round((float) $rule['percent'])));
            return Hotel_Booking_Money::from_units(intdiv($lineTotal->units() * $percent, 100));
        }
        if (isset($rule['amount']) && is_numeric($rule['amount'])) {
            $amount = Hotel_Booking_Money::from($rule['amount']);
            return $amount->greater_than($lineTotal) ? $lineTotal : $amount;
        }
        return Hotel_Booking_Money::zero();
    }

    /**
     * @param array<string,mixed> $rule
     * @return array<string,mixed>
     */
    private static function to_dto(array $rule): array {
        return [
            'ruleCode' => (string) $rule['ruleCode'],
            'label' => (string) ($rule['label'] ?? ''),
            'amount' => isset($rule['amount']) && is_numeric($rule['amount'])
                ? Hotel_Booking_Money::from($rule['amount'])->to_number()
                : null,
            'percent' => isset($rule['percent']) && is_numeric($rule['percent']) ? (float) $rule['percent'] : null,
            'appliesTo' => $rule['appliesTo'] ?? 'all',
            'expiresAt' => isset($rule['expiresAt']) ? (string) $rule['expiresAt'] : null,
        ];
    }
}
