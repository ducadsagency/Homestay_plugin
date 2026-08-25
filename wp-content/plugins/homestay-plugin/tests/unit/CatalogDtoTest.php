<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * document.md §5.1: status chỉ có available / booked / unavailable; `selected` không
 * nằm trong response persistent.
 */
final class CatalogDtoTest extends TestCase {
    protected function setUp(): void {
        hotel_booking_test_reset();
    }

    public function test_con_phong_tra_available(): void {
        $items = Hotel_Booking_Catalog_Dto::availability([
            ['id' => 10, 'name' => 'Deluxe', 'basePrice' => '500000', 'totalAvailableRoom' => 3],
        ]);

        self::assertSame('available', $items[0]['status']);
        self::assertSame(3, $items[0]['availableQuantity']);
    }

    public function test_het_phong_tra_booked(): void {
        $items = Hotel_Booking_Catalog_Dto::availability([
            ['id' => 10, 'basePrice' => '500000', 'totalAvailableRoom' => 0],
        ]);

        self::assertSame('booked', $items[0]['status']);
    }

    public function test_khong_ban_hoac_thieu_du_lieu_tra_unavailable(): void {
        $khongBan = Hotel_Booking_Catalog_Dto::availability([
            ['id' => 10, 'basePrice' => '500000', 'totalAvailableRoom' => 5, 'allowsSale' => false],
        ]);
        $thieuDuLieu = Hotel_Booking_Catalog_Dto::availability([
            ['id' => 11, 'basePrice' => '500000'],
        ]);

        self::assertSame('unavailable', $khongBan[0]['status']);
        self::assertSame('unavailable', $thieuDuLieu[0]['status']);
        self::assertSame(0, $thieuDuLieu[0]['availableQuantity']);
    }

    public function test_khong_tra_ve_selected(): void {
        $items = Hotel_Booking_Catalog_Dto::availability([
            ['id' => 10, 'basePrice' => '500000', 'totalAvailableRoom' => 1, 'selected' => true],
        ]);

        self::assertArrayNotHasKey('selected', $items[0]);
    }

    public function test_promotion_mac_dinh_null_khi_chua_cau_hinh_rule(): void {
        $items = Hotel_Booking_Catalog_Dto::availability([
            ['id' => 10, 'basePrice' => '500000', 'totalAvailableRoom' => 1],
        ]);

        self::assertNull($items[0]['promotion']);
    }

    public function test_product_dto_chi_tra_field_whitelist(): void {
        $items = Hotel_Booking_Catalog_Dto::products([
            ['productId' => 99, 'name' => 'Bia', 'basePrice' => '25000', 'allowsSale' => true, 'costPrice' => 'bí mật'],
        ]);

        self::assertSame(
            ['productId', 'code', 'name', 'description', 'unit', 'images', 'price', 'available', 'productType'],
            array_keys($items[0])
        );
    }
}
