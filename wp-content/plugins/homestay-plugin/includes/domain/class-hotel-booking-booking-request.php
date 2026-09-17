<?php
/**
 * Parse + validate body của quote và create booking (document.md §5.2, §6 bước 1).
 *
 * Nguyên tắc quan trọng: body CHỈ nhận selection. Mọi field tiền bạc và version do client
 * gửi lên đều bị bỏ qua ngay tại đây, không đi tiếp vào hệ thống (document.md §11).
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Booking_Request {
    private const PAYMENT_METHODS = ['cash', 'card', 'transfer'];

    /**
     * @param array<string,mixed> $guest
     * @param array<int,array{productId:int,quantity:int}> $addons
     * @param array{method:string,amount:Hotel_Booking_Money}|null $payment
     * @param array<int,array{roomClassId:int,slots:array<int,array{checkInTime:DateTimeImmutable,checkOutTime:DateTimeImmutable}>}>|null $slotSelection
     */
    private function __construct(
        private readonly Hotel_Booking_Cart $cart,
        private readonly array $guest,
        private readonly array $addons,
        private readonly ?array $payment,
        private readonly ?array $slotSelection
    ) {}

    /**
     * @param array<string,mixed> $input
     * @param bool $requireGuest true cho create booking, false cho quote.
     */
    public static function from_array(array $input, bool $requireGuest = true): self {
        $phone = trim((string) ($input['phone'] ?? ''));
        $customerName = trim((string) ($input['customerName'] ?? ''));

        // document.md §11: KiotViet ghi customerName optional nhưng REST Homestay bắt buộc.
        if ($requireGuest) {
            if ($customerName === '') {
                throw new InvalidArgumentException('customerName là bắt buộc.');
            }
            if ($phone === '') {
                throw new InvalidArgumentException('phone là bắt buộc.');
            }
        }
        if ($phone !== '' && !preg_match('/^[0-9+() .-]{7,25}$/', $phone)) {
            throw new InvalidArgumentException('Số điện thoại không hợp lệ.');
        }

        $email = trim((string) ($input['email'] ?? ''));
        if ($email !== '' && !is_email($email)) {
            throw new InvalidArgumentException('Email không hợp lệ.');
        }

        $cart = new Hotel_Booking_Cart(
            (int) ($input['branchId'] ?? 0),
            (int) ($input['counterType'] ?? 0),
            Hotel_Booking_DateTime::parse((string) ($input['checkInTime'] ?? '')),
            Hotel_Booking_DateTime::parse((string) ($input['checkOutTime'] ?? ''))
        );

        $roomClasses = $input['roomClasses'] ?? null;
        if (!is_array($roomClasses) || $roomClasses === []) {
            throw new InvalidArgumentException('Cần chọn ít nhất một hạng phòng.');
        }
        foreach ($roomClasses as $room) {
            if (!is_array($room)) {
                throw new InvalidArgumentException('Hạng phòng không hợp lệ.');
            }
            // CỐ Ý chỉ đọc id/quantity/note. price và version do server lấy lại từ KiotViet.
            $cart->add(
                self::positive_int($room['id'] ?? null, 'id hạng phòng'),
                self::positive_int($room['quantity'] ?? null, 'quantity hạng phòng'),
                trim((string) ($room['note'] ?? ''))
            );
        }

        return new self(
            $cart,
            [
                'phone' => $phone,
                'customerName' => $customerName,
                'email' => $email,
                'adultQuantity' => max(0, (int) ($input['adultQuantity'] ?? 0)),
                'childQuantity' => max(0, (int) ($input['childQuantity'] ?? 0)),
                'note' => trim((string) ($input['note'] ?? '')),
            ],
            self::parse_addons($input['addonItems'] ?? []),
            self::parse_payment($input['payment'] ?? null),
            self::parse_slot_selection($input, $cart->room_classes())
        );
    }

    public function cart(): Hotel_Booking_Cart {
        return $this->cart;
    }

    /** @return array<string,mixed> */
    public function guest(): array {
        return $this->guest;
    }

    /** @return array<int,array{productId:int,quantity:int}> */
    public function addons(): array {
        return $this->addons;
    }

    /** @return array{method:string,amount:Hotel_Booking_Money}|null */
    public function payment(): ?array {
        return $this->payment;
    }

    /**
     * @return array<int,array{roomClassId:int,slots:array<int,array{checkInTime:DateTimeImmutable,checkOutTime:DateTimeImmutable}>}>|null
     */
    public function slot_selection(): ?array {
        return $this->slotSelection;
    }

    /**
     * Parse selection ở biên HTTP. Chỉ nhận ID và timestamp; mọi price/percent/count
     * do client tự khai đều không đi vào domain pricing.
     *
     * @param array<string,mixed> $input
     * @param array<int,array{id:int,quantity:int,note:string}> $roomClasses
     * @return array<int,array{roomClassId:int,slots:array<int,array{checkInTime:DateTimeImmutable,checkOutTime:DateTimeImmutable}>}>|null
     */
    private static function parse_slot_selection(array $input, array $roomClasses): ?array {
        if (!array_key_exists('slotSelection', $input)) {
            return null;
        }

        $selection = $input['slotSelection'];
        if (!is_array($selection) || $selection === [] || count($selection) > 50) {
            throw new InvalidArgumentException('slotSelection không hợp lệ.');
        }

        $cartIds = array_column($roomClasses, 'id');
        $seen = [];
        $result = [];
        foreach ($selection as $roomSelection) {
            if (!is_array($roomSelection)) {
                throw new InvalidArgumentException('Room selection không hợp lệ.');
            }
            $roomClassId = self::positive_int($roomSelection['roomClassId'] ?? null, 'slotSelection.roomClassId');
            if (!in_array($roomClassId, $cartIds, true) || isset($seen[$roomClassId])) {
                throw new InvalidArgumentException('slotSelection không khớp các hạng phòng trong cart.');
            }

            $slots = $roomSelection['slots'] ?? null;
            if (!is_array($slots) || $slots === [] || count($slots) > 100) {
                throw new InvalidArgumentException('slotSelection.slots không hợp lệ.');
            }
            $normalizedSlots = [];
            foreach ($slots as $slot) {
                if (!is_array($slot)
                    || !is_string($slot['checkInTime'] ?? null)
                    || !is_string($slot['checkOutTime'] ?? null)) {
                    throw new InvalidArgumentException('Khung giờ trong slotSelection không hợp lệ.');
                }
                $checkIn = Hotel_Booking_DateTime::parse($slot['checkInTime']);
                $checkOut = Hotel_Booking_DateTime::parse($slot['checkOutTime']);
                if ($checkOut <= $checkIn) {
                    throw new InvalidArgumentException('checkOutTime của slot phải sau checkInTime.');
                }
                $normalizedSlots[] = ['checkInTime' => $checkIn, 'checkOutTime' => $checkOut];
            }

            $seen[$roomClassId] = true;
            $result[] = ['roomClassId' => $roomClassId, 'slots' => $normalizedSlots];
        }

        if (count($seen) !== count($cartIds)) {
            throw new InvalidArgumentException('slotSelection phải có đủ các hạng phòng trong cart.');
        }
        return $result;
    }

    /**
     * @param mixed $items
     * @return array<int,array{productId:int,quantity:int}>
     */
    private static function parse_addons(mixed $items): array {
        if ($items === null || $items === '') {
            return [];
        }
        if (!is_array($items)) {
            throw new InvalidArgumentException('addonItems không hợp lệ.');
        }
        $result = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                throw new InvalidArgumentException('Sản phẩm mua thêm không hợp lệ.');
            }
            $productId = self::positive_int($item['productId'] ?? null, 'productId');
            $quantity = self::positive_int($item['quantity'] ?? null, 'quantity sản phẩm');
            if (isset($result[$productId])) {
                $result[$productId]['quantity'] += $quantity;
                continue;
            }
            $result[$productId] = ['productId' => $productId, 'quantity' => $quantity];
        }
        return array_values($result);
    }

    /**
     * db.md §6: payment chỉ có đúng `method` và `amount`. Không tự thêm transactionCode,
     * status, paidAt, createdBy hay updatedAt.
     *
     * @return array{method:string,amount:Hotel_Booking_Money}|null
     */
    private static function parse_payment(mixed $payment): ?array {
        if ($payment === null || $payment === '') {
            return null;
        }
        if (!is_array($payment)) {
            throw new InvalidArgumentException('payment không hợp lệ.');
        }
        $method = (string) ($payment['method'] ?? '');
        if (!in_array($method, self::PAYMENT_METHODS, true)) {
            throw new InvalidArgumentException('payment.method chỉ nhận cash, card hoặc transfer.');
        }
        if (!isset($payment['amount']) || !is_numeric($payment['amount'])) {
            throw new InvalidArgumentException('payment.amount không hợp lệ.');
        }
        $amount = Hotel_Booking_Money::from($payment['amount']);
        if ($amount->is_negative()) {
            throw new InvalidArgumentException('payment.amount không được âm.');
        }
        return ['method' => $method, 'amount' => $amount];
    }

    private static function positive_int(mixed $value, string $label): int {
        if (!is_numeric($value) || (int) $value != $value || (int) $value <= 0) {
            throw new InvalidArgumentException($label . ' phải là số nguyên dương.');
        }
        return (int) $value;
    }
}
