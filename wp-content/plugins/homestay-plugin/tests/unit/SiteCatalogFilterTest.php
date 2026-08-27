<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Hình dạng dữ liệu mà Site_Catalog đẩy vào filter phải khớp đúng cái Grid_Schema chấp
 * nhận. Đây là chỗ dễ lệch nhất khi schema database đổi, và lệch thì bảng hiện sai
 * lặng lẽ chứ không báo lỗi.
 */
final class SiteCatalogFilterTest extends TestCase {
    /** @return array<string,mixed> */
    private static function slot(int $start, int $end, bool $overnight = false): array {
        return [
            'id' => 11,
            'label' => 'Khung 1',
            'startMinute' => $start,
            'endMinute' => $end,
            'crossesMidnight' => $end <= $start ? 1 : 0,
            'isOvernight' => $overnight ? 1 : 0,
            'price' => '240000.0000',
            'sortOrder' => 1,
        ];
    }

    public function test_ca_trong_ngay_doi_sang_gio_dong_ho(): void {
        $mapped = Hotel_Booking_Site_Catalog::map_slot(self::slot(540, 720));

        self::assertSame('11', $mapped['id']);
        self::assertSame('09:00', $mapped['start']);
        self::assertSame('12:00', $mapped['end']);
        self::assertSame(180, $mapped['durationMinutes']);
        self::assertFalse($mapped['overnight']);
        self::assertSame('', $mapped['icon']);
        self::assertSame(240000.0, $mapped['price']);
    }

    public function test_ca_qua_dem_tinh_dung_do_dai_vat_qua_nua_dem(): void {
        // 21:00 hôm nay tới 08:00 hôm sau = 11 tiếng, không phải số âm.
        $mapped = Hotel_Booking_Site_Catalog::map_slot(self::slot(1260, 480, true));

        self::assertSame('21:00', $mapped['start']);
        self::assertSame('08:00', $mapped['end']);
        self::assertSame(660, $mapped['durationMinutes']);
        self::assertTrue($mapped['overnight']);
        self::assertSame('moon', $mapped['icon']);
    }

    public function test_phong_giu_nguyen_thu_tu_ca(): void {
        $room = [
            'id' => 7,
            'branchId' => 2,
            'name' => 'XANH',
            'accentColor' => '#1f5f8b',
            'kiotvietRoomClassId' => 5,
            'slots' => [self::slot(540, 720), ['id' => 12] + self::slot(780, 960)],
        ];

        $mapped = Hotel_Booking_Site_Catalog::map_room($room);

        self::assertSame('7', $mapped['id']);
        self::assertSame(['accent' => '#1f5f8b'], $mapped['colors']);
        self::assertSame(['11', '12'], array_column($mapped['slots'], 'id'));
    }
}
