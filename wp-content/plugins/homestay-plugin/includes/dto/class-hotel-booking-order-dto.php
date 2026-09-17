<?php
/**
 * DTO booking trả cho frontend.
 *
 * Đọc từ CỘT MIRROR (không phải rawPayload) và whitelist từng field, theo
 * document.md §5 và Task 6.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Order_Dto {
    /** Order status — db.md §3. */
    private const ORDER_STATUS = [
        1 => 'booked',
        2 => 'completed',
        3 => 'cancelled',
        4 => 'unconfirmed',
    ];

    /** Order Detail status — db.md §8. */
    private const DETAIL_STATUS = [
        1 => 'booked',
        2 => 'checked_in',
        3 => 'checked_out',
        4 => 'cancelled',
        5 => 'unconfirmed',
    ];

    /** productType — db.md §9. */
    private const PRODUCT_TYPE = [
        2 => 'goods',
        3 => 'service',
        6 => 'room_class',
        7 => 'extra_fee',
    ];

    /** counterType — db.md §10. Giá trị 4 chỉ xuất hiện ở dữ liệu mirror. */
    private const COUNTER_TYPE = [
        1 => 'hour',
        2 => 'day',
        3 => 'night',
        4 => 'month',
    ];

    /**
     * Tóm tắt booking cho danh sách.
     *
     * @param array<string,mixed> $order
     * @return array<string,mixed>
     */
    public static function summary(array $order): array {
        return [
            'uuid' => (string) ($order['uuid'] ?? ''),
            'code' => (string) ($order['code'] ?? ''),
            'customerId' => self::nullable_int($order['customerId'] ?? null),
            'customerName' => (string) ($order['customerName'] ?? ''),
            'branchId' => (int) ($order['branchId'] ?? 0),
            'status' => (int) ($order['status'] ?? 0),
            'statusText' => self::ORDER_STATUS[(int) ($order['status'] ?? 0)] ?? 'unknown',
            'purchaseDate' => self::date($order['purchaseDate'] ?? null),
            'createdDate' => self::date($order['createdDate'] ?? null),
            'createdByName' => (string) ($order['createdByName'] ?? ''),
            'modifiedDate' => self::date($order['modifiedDate'] ?? null),
            'checkInTime' => self::date($order['checkInTime'] ?? null),
            'checkOutTime' => self::date($order['checkOutTime'] ?? null),
            'saleChannelId' => self::nullable_int($order['saleChannelId'] ?? null),
            'saleChannelName' => (string) ($order['saleChannelName'] ?? ''),
            'adultQuantity' => self::nullable_int($order['adultQuantity'] ?? null),
            'childQuantity' => self::nullable_int($order['childQuantity'] ?? null),
            'pricing' => self::pricing($order),
        ];
    }

    /**
     * Chi tiết booking: header + detail + addon line + totals.
     *
     * @param array<string,mixed> $order
     * @param array<int,array<string,mixed>> $addons
     * @return array<string,mixed>
     */
    public static function detail(array $order, array $addons = []): array {
        $summary = self::summary($order);
        $summary['isCompletedPayment'] = isset($order['isCompletedPayment'])
            ? (bool) $order['isCompletedPayment']
            : null;
        $summary['historyNote'] = (string) ($order['historyNote'] ?? '');
        $summary['details'] = array_map([self::class, 'detail_line'], $order['orderDetails'] ?? []);
        $summary['attachments'] = array_map([self::class, 'attachment'], $order['attachments'] ?? []);
        $summary['addonLines'] = array_map([self::class, 'addon_line'], $addons);
        return $summary;
    }

    /**
     * @param array<string,mixed> $detail
     * @return array<string,mixed>
     */
    private static function detail_line(array $detail): array {
        $status = (int) ($detail['status'] ?? 0);
        $productType = (int) ($detail['productType'] ?? 0);
        $counterType = (int) ($detail['counterType'] ?? 0);
        return [
            'uuid' => (string) ($detail['uuid'] ?? ''),
            'productId' => self::nullable_int($detail['productId'] ?? null),
            'roomId' => self::nullable_int($detail['roomId'] ?? null),
            'roomName' => (string) ($detail['roomName'] ?? ''),
            'quantity' => self::amount($detail['quantity'] ?? null),
            'price' => self::amount($detail['price'] ?? null),
            'basePrice' => self::amount($detail['basePrice'] ?? null),
            'discount' => self::amount($detail['discount'] ?? null),
            'subTotal' => self::amount($detail['subTotal'] ?? null),
            'checkInTime' => self::date($detail['checkInTime'] ?? null),
            'checkOutTime' => self::date($detail['checkOutTime'] ?? null),
            'status' => $status,
            'statusText' => self::DETAIL_STATUS[$status] ?? 'unknown',
            'productType' => $productType,
            'productTypeText' => self::PRODUCT_TYPE[$productType] ?? 'unknown',
            'counterType' => $counterType,
            'counterTypeText' => self::COUNTER_TYPE[$counterType] ?? 'unknown',
            'parentUuid' => self::nullable_string($detail['parentUuid'] ?? null),
            'extraFeeId' => self::nullable_int($detail['extraFeeId'] ?? null),
        ];
    }

    /**
     * @param array<string,mixed> $attachment
     * @return array<string,mixed>
     */
    private static function attachment(array $attachment): array {
        return [
            'id' => self::nullable_int($attachment['id'] ?? null),
            'attachmentUrl' => (string) ($attachment['attachmentUrl'] ?? ''),
            'fileName' => (string) ($attachment['fileName'] ?? ''),
            'createdDate' => self::date($attachment['createdDate'] ?? null),
        ];
    }

    /**
     * Addon là dữ liệu PLUGIN EXTENSION. `syncState` phải được trả ra để frontend biết
     * addon CHƯA nằm trong Order KiotViet (document.md §2, §11).
     *
     * @param array<string,mixed> $addon
     * @return array<string,mixed>
     */
    private static function addon_line(array $addon): array {
        return [
            'productId' => self::nullable_int($addon['productId'] ?? null),
            'quantity' => (int) ($addon['quantity'] ?? 0),
            'unitPrice' => self::amount($addon['unitPrice'] ?? null),
            'lineTotal' => self::amount($addon['lineTotal'] ?? null),
            'syncState' => (string) ($addon['syncState'] ?? Hotel_Booking_Addon_Repository::STATE_PENDING_CONTRACT),
        ];
    }

    /**
     * @param array<string,mixed> $order
     * @return array<string,float>
     */
    private static function pricing(array $order): array {
        return [
            'subTotal' => self::amount($order['subTotal'] ?? null),
            'discount' => self::amount($order['discount'] ?? null),
            'discountValue' => self::amount($order['discountValue'] ?? null),
            'surcharge' => self::amount($order['surcharge'] ?? null),
            'total' => self::amount($order['total'] ?? null),
            'totalPayment' => self::amount($order['totalPayment'] ?? null),
        ];
    }

    private static function amount(mixed $value): float {
        if (!is_numeric($value)) {
            return 0.0;
        }
        try {
            return Hotel_Booking_Money::from($value)->to_number();
        } catch (InvalidArgumentException $error) {
            return 0.0;
        }
    }

    private static function date(mixed $value): ?string {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        $parsed = Hotel_Booking_DateTime::try_parse($value);
        return $parsed === null ? null : Hotel_Booking_DateTime::for_kiotviet($parsed);
    }

    private static function nullable_int(mixed $value): ?int {
        return is_numeric($value) ? (int) $value : null;
    }

    private static function nullable_string(mixed $value): ?string {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
