<?php
/**
 * Dựng payload POST /public/order.
 *
 * RÀNG BUỘC TUYỆT ĐỐI (document.md §2 và §11):
 * payload CHỈ được chứa đúng 12 field tài liệu đã công bố. Plugin không được tự bịa
 * `products`, `menuItems` hay `orderDetails`. Addon nằm ở bảng extension, không gửi đi.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Order_Builder {
    /** Đúng danh sách field của db.md §4 / document.md §11 — không thêm, không bớt tên. */
    public const ALLOWED_FIELDS = [
        'phone', 'customerName', 'email', 'checkInTime', 'checkOutTime', 'counterType',
        'branchId', 'adultQuantity', 'childQuantity', 'note', 'roomClasses', 'payment',
    ];

    /** @return array<string,mixed> */
    public static function build(Hotel_Booking_Booking_Request $request, Hotel_Booking_Quote_Result $quote): array {
        $cart = $request->cart();
        $guest = $request->guest();
        $rooms = $quote->verified_room_classes();
        if ($rooms === []) {
            throw new InvalidArgumentException('Không có hạng phòng hợp lệ để tạo Order.');
        }

        $payload = [
            'phone' => (string) $guest['phone'],
            'customerName' => (string) $guest['customerName'],
            'email' => (string) $guest['email'],
            'checkInTime' => Hotel_Booking_DateTime::for_kiotviet($cart->checkInTime()),
            'checkOutTime' => Hotel_Booking_DateTime::for_kiotviet($cart->checkOutTime()),
            'counterType' => $cart->counterType(),
            'branchId' => $cart->branchId(),
            'adultQuantity' => (int) $guest['adultQuantity'],
            'childQuantity' => (int) $guest['childQuantity'],
            'note' => (string) $guest['note'],
            'roomClasses' => array_map(static fn(array $room): array => [
                'id' => $room['id'],
                'quantity' => $room['quantity'],
                // Tài liệu 9.1: price kiểu long, ví dụ "20000". Không gửi dạng 500000.0000.
                'price' => Hotel_Booking_Money::from($room['price'])->to_kiotviet_amount(),
                'note' => $room['note'],
                'version' => $room['version'],
            ], $rooms),
        ];

        $payment = $request->payment();
        if ($payment !== null) {
            $payload['payment'] = [
                'method' => $payment['method'],
                'amount' => $payment['amount']->to_kiotviet_amount(),
            ];
        }

        // Chốt chặn cuối: nếu có field lạ lọt vào thì dừng ngay thay vì gửi sang KiotViet.
        $unexpected = array_diff(array_keys($payload), self::ALLOWED_FIELDS);
        if ($unexpected !== []) {
            throw new LogicException('Payload KiotViet chứa field không được phép: ' . implode(', ', $unexpected));
        }
        return $payload;
    }
}
