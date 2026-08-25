<?php
/**
 * Khuyến mại do plugin áp (PLUGIN EXTENSION — document.md §4).
 *
 * document.md §5.1: promotion là object giá, KHÔNG phải Order status. Không có dòng nào
 * ở đây được gửi sang KiotViet.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Discount_Repository extends Hotel_Booking_Repository_Base {
    /** @param array<int,array{ruleCode:string,amount:string,meta?:array<string,mixed>}> $discounts */
    public function save(string $orderUuid, array $discounts): void {
        $table = $this->table('hotel_plugin_order_discounts');
        foreach ($discounts as $discount) {
            $this->upsert($table, [
                'orderUuid' => $orderUuid,
                'ruleCode' => (string) $discount['ruleCode'],
                'amount' => (string) $discount['amount'],
                'meta' => isset($discount['meta']) ? (string) wp_json_encode($discount['meta']) : null,
                'createdAt' => Hotel_Booking_DateTime::utc_now(),
            ]);
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function for_order(string $orderUuid): array {
        $rows = $this->db->get_results($this->db->prepare(
            "SELECT ruleCode, amount, meta, createdAt FROM `{$this->table('hotel_plugin_order_discounts')}`
WHERE orderUuid = %s ORDER BY id ASC",
            $orderUuid
        ), ARRAY_A);
        return is_array($rows) ? $rows : [];
    }
}
