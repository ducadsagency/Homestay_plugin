<?php
/**
 * Addon/menu đã xác thực giá (PLUGIN EXTENSION — document.md §4).
 *
 * KHÔNG phải schema KiotViet. document.md §2 và §11: khi KiotViet chưa công bố contract
 * tạo dòng sản phẩm trong Order, addon chỉ được lưu ở đây với syncState
 * `pending_contract`, và response tuyệt đối không được báo là addon đã vào Order KiotViet.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Addon_Repository extends Hotel_Booking_Repository_Base {
    public const STATE_PENDING_CONTRACT = 'pending_contract';
    public const STATE_SYNCED = 'synced';

    /**
     * @param array<int,array{productId:int,quantity:int,unitPrice:string,lineTotal:string}> $lines
     */
    public function save(string $orderUuid, array $lines): void {
        $table = $this->table('hotel_booking_addons');
        foreach ($lines as $line) {
            $this->upsert($table, [
                'orderUuid' => $orderUuid,
                'productId' => (int) $line['productId'],
                'quantity' => (int) $line['quantity'],
                'unitPrice' => (string) $line['unitPrice'],
                'lineTotal' => (string) $line['lineTotal'],
                'syncState' => self::STATE_PENDING_CONTRACT,
                'createdAt' => Hotel_Booking_DateTime::utc_now(),
            ], ['productId', 'quantity'], ['createdAt']);
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function for_order(string $orderUuid): array {
        $rows = $this->db->get_results($this->db->prepare(
            "SELECT productId, quantity, unitPrice, lineTotal, syncState, createdAt
FROM `{$this->table('hotel_booking_addons')}` WHERE orderUuid = %s ORDER BY id ASC",
            $orderUuid
        ), ARRAY_A);
        return is_array($rows) ? $rows : [];
    }
}
