<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * document.md §2 và §11: payload POST /public/order chỉ được chứa field tài liệu công bố.
 * Tuyệt đối không có addonItems / products / orderDetails.
 */
final class OrderBuilderTest extends TestCase {
    protected function setUp(): void {
        hotel_booking_test_reset();
    }

    public function test_payload_chi_chua_field_tai_lieu_cong_bo(): void {
        $payload = $this->build();

        self::assertSame([], array_diff(array_keys($payload), Hotel_Booking_Order_Builder::ALLOWED_FIELDS));
        self::assertArrayNotHasKey('addonItems', $payload);
        self::assertArrayNotHasKey('products', $payload);
        self::assertArrayNotHasKey('orderDetails', $payload);
    }

    public function test_room_class_giu_dung_nam_field_theo_tai_lieu(): void {
        $payload = $this->build();

        self::assertSame(
            ['id', 'quantity', 'price', 'note', 'version'],
            array_keys($payload['roomClasses'][0])
        );
    }

    public function test_gia_va_version_lay_tu_kiotviet_khong_lay_tu_client(): void {
        // Client cố tình gửi giá 1 đồng và version giả.
        $payload = $this->build(['roomClasses' => [['id' => 10, 'quantity' => 2, 'price' => 1, 'version' => 999]]]);

        self::assertSame('500000', $payload['roomClasses'][0]['price']);
        self::assertSame(7, $payload['roomClasses'][0]['version']);
    }

    public function test_thoi_gian_dung_dinh_dang_kiotviet(): void {
        $payload = $this->build();

        self::assertSame('2026-09-01 14:00:00', $payload['checkInTime']);
        self::assertSame('2026-09-02 12:00:00', $payload['checkOutTime']);
    }

    public function test_payment_amount_la_so_nguyen(): void {
        $payload = $this->build(['payment' => ['method' => 'transfer', 'amount' => 250000]]);

        self::assertSame(['method', 'amount'], array_keys($payload['payment']));
        self::assertSame('250000', $payload['payment']['amount']);
    }

    /** @param array<string,mixed> $overrides */
    private function build(array $overrides = []): array {
        $input = array_merge([
            'customerName' => 'Nguyễn Văn A',
            'phone' => '0900000000',
            'branchId' => 1,
            'counterType' => 2,
            'checkInTime' => '2026-09-01T14:00:00+07:00',
            'checkOutTime' => '2026-09-02T12:00:00+07:00',
            'roomClasses' => [['id' => 10, 'quantity' => 2]],
        ], $overrides);

        $request = Hotel_Booking_Booking_Request::from_array($input, true);
        $quote = new Hotel_Booking_Quote_Result(
            Hotel_Booking_Money::from('1000000'),
            Hotel_Booking_Money::zero(),
            Hotel_Booking_Money::zero(),
            [],
            [['id' => 10, 'quantity' => 2, 'price' => '500000.0000', 'note' => '', 'version' => 7]],
            [],
            [],
            300
        );
        return Hotel_Booking_Order_Builder::build($request, $quote);
    }
}
