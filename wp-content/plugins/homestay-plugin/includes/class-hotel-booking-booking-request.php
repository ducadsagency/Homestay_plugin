<?php
defined('ABSPATH') || exit;

final class Hotel_Booking_Booking_Request {
    private function __construct(
        private Hotel_Booking_Cart $cart,
        private array $guest,
        private array $addons,
        private ?array $payment
    ) {}

    public static function from_array(array $input, bool $requireGuest = true): self {
        $phone = trim((string) ($input['phone'] ?? ''));
        if (($requireGuest && $phone === '') || ($phone !== '' && !preg_match('/^[0-9+() .-]{7,25}$/', $phone))) {
            throw new InvalidArgumentException('Số điện thoại không hợp lệ.');
        }
        $customerName = trim((string) ($input['customerName'] ?? ''));
        if ($requireGuest && $customerName === '') {
            throw new InvalidArgumentException('Tên khách hàng là bắt buộc.');
        }

        $cart = new Hotel_Booking_Cart(
            (int) ($input['branchId'] ?? 0),
            (int) ($input['counterType'] ?? 0),
            trim((string) ($input['checkInTime'] ?? '')),
            trim((string) ($input['checkOutTime'] ?? ''))
        );
        if (!is_array($input['roomClasses'] ?? null) || $input['roomClasses'] === []) {
            throw new InvalidArgumentException('Cần chọn ít nhất một hạng phòng.');
        }
        foreach ($input['roomClasses'] as $room) {
            if (!is_array($room)) {
                throw new InvalidArgumentException('Hạng phòng không hợp lệ.');
            }
            $cart->add((int) ($room['id'] ?? 0), (int) ($room['quantity'] ?? 0), '', 0, 0, trim((string) ($room['note'] ?? '')));
        }

        $email = trim((string) ($input['email'] ?? ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Email không hợp lệ.');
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
            self::parse_payment($input['payment'] ?? null)
        );
    }

    public function cart(): Hotel_Booking_Cart { return $this->cart; }
    public function guest(): array { return $this->guest; }
    public function addons(): array { return $this->addons; }
    public function payment(): ?array { return $this->payment; }

    private static function parse_addons(mixed $items): array {
        if (!is_array($items)) {
            throw new InvalidArgumentException('Danh sách sản phẩm mua thêm không hợp lệ.');
        }
        $result = [];
        foreach ($items as $item) {
            if (!is_array($item) || (int) ($item['productId'] ?? 0) <= 0 || (int) ($item['quantity'] ?? 0) <= 0) {
                throw new InvalidArgumentException('Sản phẩm mua thêm không hợp lệ.');
            }
            $result[] = ['productId' => (int) $item['productId'], 'quantity' => (int) $item['quantity']];
        }
        return $result;
    }

    private static function parse_payment(mixed $payment): ?array {
        if ($payment === null) {
            return null;
        }
        if (!is_array($payment) || !in_array($payment['method'] ?? '', ['cash', 'card', 'transfer'], true) || !isset($payment['amount']) || !is_numeric($payment['amount']) || (float) $payment['amount'] < 0) {
            throw new InvalidArgumentException('Thông tin thanh toán không hợp lệ.');
        }
        return ['method' => (string) $payment['method'], 'amount' => (float) $payment['amount']];
    }
}
