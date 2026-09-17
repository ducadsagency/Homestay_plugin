<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * document.md Task 4: client price/total/discount bị bỏ qua; nhiều Room Class cùng
 * context cộng đúng; addon product inactive/sai giá bị từ chối.
 */
final class QuoteServiceTest extends TestCase {
    protected function setUp(): void {
        hotel_booking_test_reset();
    }

    public function test_cong_dung_nhieu_hang_phong_cung_context(): void {
        $catalog = new Hotel_Booking_Fake_Catalog([
            ['id' => 10, 'name' => 'Deluxe', 'basePrice' => '500000', 'version' => 3, 'totalAvailableRoom' => 5],
            ['id' => 11, 'name' => 'Suite', 'basePrice' => '900000', 'version' => 1, 'totalAvailableRoom' => 2],
        ]);

        $quote = $this->service($catalog)->quote($this->request([
            'roomClasses' => [['id' => 10, 'quantity' => 2], ['id' => 11, 'quantity' => 1]],
        ]));

        // 500000*2 + 900000*1
        self::assertSame('1900000.0000', $quote->room_subtotal()->to_decimal());
        self::assertSame(1900000.0, $quote->total()->to_number());
    }

    public function test_gia_theo_hinh_thuc_luu_tru_khong_phai_base_price(): void {
        // Tài liệu mục 8.1: basePrice 100.000 nhưng giá đêm 700.000. Dùng basePrice cho
        // booking theo đêm là tính thiếu tiền.
        $catalog = new Hotel_Booking_Fake_Catalog([[
            'id' => 10, 'basePrice' => '100000', 'pricePerHour' => '100000',
            'pricePerDay' => '400000', 'pricePerNight' => '700000',
            'version' => 3, 'totalAvailableRoom' => 5,
        ]]);

        $theoDem = $this->service($catalog)->quote($this->request(['counterType' => 3]));
        $theoNgay = $this->service($catalog)->quote($this->request(['counterType' => 2]));

        self::assertSame('700000.0000', $theoDem->room_subtotal()->to_decimal());
        self::assertSame('400000.0000', $theoNgay->room_subtotal()->to_decimal());
    }

    public function test_gia_theo_hinh_thuc_bang_khong_thi_dung_base_price(): void {
        // pricePerMonth = 0 trong tài liệu nghĩa là chưa cấu hình, không phải miễn phí.
        $catalog = new Hotel_Booking_Fake_Catalog([[
            'id' => 10, 'basePrice' => '100000', 'pricePerNight' => 0,
            'version' => 3, 'totalAvailableRoom' => 5,
        ]]);

        $quote = $this->service($catalog)->quote($this->request(['counterType' => 3]));

        self::assertSame('100000.0000', $quote->room_subtotal()->to_decimal());
    }

    public function test_nhan_hang_hoa_theo_khoa_id_cua_tai_lieu(): void {
        // Tài liệu mục 4 trả về `id`, còn Order Detail gọi cùng thực thể là `productId`.
        $catalog = new Hotel_Booking_Fake_Catalog(
            [['id' => 10, 'basePrice' => '500000', 'version' => 3, 'totalAvailableRoom' => 5]],
            [['id' => 99, 'name' => 'Bia', 'basePrice' => '25000', 'allowsSale' => true]]
        );

        $quote = $this->service($catalog)->quote($this->request(['addonItems' => [['productId' => 99, 'quantity' => 2]]]));

        self::assertSame('50000.0000', $quote->addon_subtotal()->to_decimal());
    }

    public function test_bo_qua_gia_client_gui_len(): void {
        $catalog = new Hotel_Booking_Fake_Catalog([
            ['id' => 10, 'basePrice' => '500000', 'version' => 3, 'totalAvailableRoom' => 5],
        ]);

        $quote = $this->service($catalog)->quote($this->request([
            'roomClasses' => [['id' => 10, 'quantity' => 1, 'price' => 1, 'version' => 999]],
        ]));

        self::assertSame('500000.0000', $quote->room_subtotal()->to_decimal());
        self::assertSame(3, $quote->verified_room_classes()[0]['version']);
    }

    public function test_het_phong_tra_conflict_co_cau_truc(): void {
        $catalog = new Hotel_Booking_Fake_Catalog([
            ['id' => 10, 'basePrice' => '500000', 'version' => 3, 'totalAvailableRoom' => 1],
        ]);

        try {
            $this->service($catalog)->quote($this->request([
                'roomClasses' => [['id' => 10, 'quantity' => 3]],
            ]));
            self::fail('Phải ném Hotel_Booking_Conflict_Exception.');
        } catch (Hotel_Booking_Conflict_Exception $conflict) {
            $first = $conflict->conflicts()[0];
            self::assertSame('roomClass', $first['type']);
            self::assertSame('insufficient_quantity', $first['reason']);
            self::assertSame(3, $first['requested']);
            self::assertSame(1, $first['available']);
        }
    }

    public function test_khong_doan_con_phong_khi_thieu_totalAvailableRoom(): void {
        // Thiếu dữ liệu thì phải coi là không khả dụng, không được đoán là còn phòng.
        $catalog = new Hotel_Booking_Fake_Catalog([['id' => 10, 'basePrice' => '500000', 'version' => 3]]);

        $this->expectException(Hotel_Booking_Conflict_Exception::class);

        $this->service($catalog)->quote($this->request());
    }

    public function test_addon_khong_duoc_ban_bi_tu_choi(): void {
        $catalog = new Hotel_Booking_Fake_Catalog(
            [['id' => 10, 'basePrice' => '500000', 'version' => 3, 'totalAvailableRoom' => 5]],
            [['productId' => 99, 'name' => 'Bia', 'basePrice' => '25000', 'allowsSale' => false]]
        );

        try {
            $this->service($catalog)->quote($this->request(['addonItems' => [['productId' => 99, 'quantity' => 2]]]));
            self::fail('Phải ném Hotel_Booking_Conflict_Exception.');
        } catch (Hotel_Booking_Conflict_Exception $conflict) {
            self::assertSame('not_allows_sale', $conflict->conflicts()[0]['reason']);
        }
    }

    public function test_bang_gia_chi_nhanh_thang_base_price(): void {
        $catalog = new Hotel_Booking_Fake_Catalog(
            [['id' => 10, 'basePrice' => '500000', 'version' => 3, 'totalAvailableRoom' => 5]],
            [['productId' => 99, 'name' => 'Bia', 'basePrice' => '25000', 'allowsSale' => true]],
            [99 => '20000.0000']
        );

        $quote = $this->service($catalog)->quote($this->request(['addonItems' => [['productId' => 99, 'quantity' => 2]]]));

        self::assertSame('40000.0000', $quote->addon_subtotal()->to_decimal());
    }

    public function test_response_cong_khai_khong_lo_du_lieu_kiotviet_tho(): void {
        $catalog = new Hotel_Booking_Fake_Catalog([
            ['id' => 10, 'basePrice' => '500000', 'version' => 3, 'totalAvailableRoom' => 5, 'internalSecret' => 'x'],
        ]);

        $public = $this->service($catalog)->quote($this->request())->to_public_array();

        self::assertSame(
            ['roomSubtotal', 'addonSubtotal', 'promotionDiscount', 'total', 'lines', 'promotion', 'expiresAt'],
            array_keys($public)
        );
        self::assertStringNotContainsString('internalSecret', (string) json_encode($public));
    }

    private function service(Hotel_Booking_Catalog_Source $catalog): Hotel_Booking_Quote_Service {
        return new Hotel_Booking_Quote_Service($catalog, new Hotel_Booking_Promotion_Engine([]));
    }

    /** @param array<string,mixed> $overrides */
    private function request(array $overrides = []): Hotel_Booking_Booking_Request {
        return Hotel_Booking_Booking_Request::from_array(array_merge([
            'customerName' => 'Nguyễn Văn A',
            'phone' => '0900000000',
            'branchId' => 1,
            'counterType' => 2,
            'checkInTime' => '2026-09-01T14:00:00+07:00',
            'checkOutTime' => '2026-09-02T12:00:00+07:00',
            'roomClasses' => [['id' => 10, 'quantity' => 1]],
        ], $overrides), true);
    }
}
