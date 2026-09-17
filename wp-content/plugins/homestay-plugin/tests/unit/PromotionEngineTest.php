<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class PromotionEngineTest extends TestCase {
    protected function setUp(): void {
        hotel_booking_test_reset();
    }

    public function test_khong_cong_bo_khuyen_mai_du_da_co_rule_cu(): void {
        $engine = new Hotel_Booking_Promotion_Engine([$this->rule()]);

        $promotions = $engine->for_room_classes([10]);

        self::assertNull($promotions[10]);
    }

    public function test_khong_ap_dung_khuyen_mai_du_da_co_rule_cu(): void {
        $engine = new Hotel_Booking_Promotion_Engine([$this->rule()]);

        $result = $engine->apply([[
            'id' => 10,
            'quantity' => 1,
            'lineTotal' => Hotel_Booking_Money::from('500000'),
        ]]);

        self::assertSame('0.0000', $result['discount']->to_decimal());
        self::assertSame([], $result['applied']);
    }

    public function test_rule_luu_trong_option_cu_khong_lot_vao_availability(): void {
        update_option(Hotel_Booking_Promotion_Engine::OPTION, [$this->rule()]);
        $engine = new Hotel_Booking_Promotion_Engine();

        $items = Hotel_Booking_Catalog_Dto::availability(
            [['id' => 10, 'basePrice' => '500000', 'totalAvailableRoom' => 1]],
            $engine->for_room_classes([10])
        );

        self::assertNull($items[0]['promotion']);
    }

    public function test_quote_khong_giam_gia_voi_rule_luu_trong_option_cu(): void {
        update_option(Hotel_Booking_Promotion_Engine::OPTION, [$this->rule()]);
        $catalog = new Hotel_Booking_Fake_Catalog([
            ['id' => 10, 'basePrice' => '500000', 'version' => 1, 'totalAvailableRoom' => 1],
        ]);
        $service = new Hotel_Booking_Quote_Service($catalog, new Hotel_Booking_Promotion_Engine());
        $request = Hotel_Booking_Booking_Request::from_array([
            'customerName' => 'Nguyễn Văn A',
            'phone' => '0900000000',
            'branchId' => 1,
            'counterType' => 2,
            'checkInTime' => '2026-09-01T14:00:00+07:00',
            'checkOutTime' => '2026-09-02T12:00:00+07:00',
            'roomClasses' => [['id' => 10, 'quantity' => 1]],
        ], true);

        $quote = $service->quote($request);

        self::assertSame('0.0000', $quote->promotion_discount()->to_decimal());
        self::assertSame(500000.0, $quote->total()->to_number());
        // Booking Service chỉ gọi Discount Repository với mảng này, nên không tạo dòng mới.
        self::assertSame([], $quote->applied_promotions());
    }

    /** @return array<string,mixed> */
    private function rule(): array {
        return [
            'ruleCode' => 'LEGACY-10-PERCENT',
            'label' => 'Giảm 10%',
            'active' => true,
            'percent' => 10,
            'appliesTo' => [10],
        ];
    }
}
