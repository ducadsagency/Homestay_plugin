<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Bất biến bắt buộc của Hotel_Booking_Catalog_Page::renumber(): sau khi ghi, sortOrder của
 * một phòng phải là dãy 1..N liên tục, không thủng, không trùng — vì "liền kề" được định
 * nghĩa bằng sortOrder LIÊN TIẾP tại Site_Booking_Service::assert_adjacent() (:422) và
 * Combo_Pricer::runs() (:86), không phải theo giờ giấc hay id. Reviewer chỉ ra đây là chỗ
 * đáng test nhất của Task 12: mảng PHP thuần, không chạm $wpdb/$_POST (task-12-fix mục F4).
 *
 * QUAN TRỌNG: test này VIẾT XONG NHƯNG CHƯA CHẠY — máy viết không có PHP CLI. Xem
 * task-12-fix-report.md.
 */
final class CatalogPageRenumberTest extends TestCase {
    /** @param array<int,array<string,mixed>> $result */
    private static function assert_contiguous_1_to_n(array $result): void {
        $orders = array_column($result, 'sortOrder');
        sort($orders);
        self::assertSame(
            range(1, count($result)),
            $orders,
            'sortOrder phai la day 1..N lien tuc, khong thung, khong trung.'
        );
    }

    public function test_mang_rong_tra_ve_mang_rong(): void {
        self::assertSame([], Hotel_Booking_Catalog_Page::renumber([]));
    }

    public function test_mot_phan_tu_duy_nhat_duoc_gan_sortOrder_1(): void {
        $result = Hotel_Booking_Catalog_Page::renumber([
            ['id' => 42, 'requestedOrder' => 7],
        ]);

        self::assertCount(1, $result);
        self::assertSame(1, $result[0]['sortOrder']);
        self::assert_contiguous_1_to_n($result);
    }

    public function test_thu_tu_dao_nguoc_duoc_sap_lai_tang_dan(): void {
        // Arrange: admin nhập thứ tự ngược hẳn với thứ tự id.
        $result = Hotel_Booking_Catalog_Page::renumber([
            ['id' => 1, 'requestedOrder' => 3],
            ['id' => 2, 'requestedOrder' => 2],
            ['id' => 3, 'requestedOrder' => 1],
        ]);

        // Act: usort trong renumber() đã sắp theo requestedOrder tăng dần.

        // Assert: id 3 (requestedOrder=1) đứng đầu, id 1 (requestedOrder=3) đứng cuối.
        self::assertSame([3, 2, 1], array_column($result, 'id'));
        self::assertSame([1, 2, 3], array_column($result, 'sortOrder'));
        self::assert_contiguous_1_to_n($result);
    }

    public function test_requestedOrder_co_lo_hong_so_van_ra_day_lien_tuc(): void {
        // Arrange: admin gõ 1, 5, 9 (bỏ trống các số ở giữa) — brief gốc (A4) đánh lại đúng
        // dãy 1..N chứ không giữ nguyên lỗ hổng 5, 9.
        $result = Hotel_Booking_Catalog_Page::renumber([
            ['id' => 10, 'requestedOrder' => 1],
            ['id' => 11, 'requestedOrder' => 5],
            ['id' => 12, 'requestedOrder' => 9],
        ]);

        self::assertSame([10, 11, 12], array_column($result, 'id'));
        self::assertSame([1, 2, 3], array_column($result, 'sortOrder'));
        self::assert_contiguous_1_to_n($result);
    }

    public function test_requestedOrder_trung_nhau_van_ra_sortOrder_khong_trung(): void {
        // Arrange: ba ca cùng requestedOrder=4 (admin gõ trùng số, hoặc kéo-thả lỗi).
        $result = Hotel_Booking_Catalog_Page::renumber([
            ['id' => 30, 'requestedOrder' => 4],
            ['id' => 20, 'requestedOrder' => 4],
            ['id' => 10, 'requestedOrder' => 4],
        ]);

        // Assert: requestedOrder bằng nhau -> phân xử bằng id tăng dần (usort trong
        // renumber()), và dù input trùng, sortOrder đầu ra KHÔNG BAO GIỜ được trùng.
        self::assertSame([10, 20, 30], array_column($result, 'id'));
        self::assertSame([1, 2, 3], array_column($result, 'sortOrder'));
        self::assert_contiguous_1_to_n($result);
    }

    public function test_giu_nguyen_cac_khoa_du_lieu_khac_cua_moi_phan_tu(): void {
        // renumber() chỉ THÊM khoá sortOrder, không được làm rơi các khoá khác mà
        // save_slots() cần để build câu UPDATE (label, price, active, ...).
        $result = Hotel_Booking_Catalog_Page::renumber([
            ['id' => 1, 'requestedOrder' => 2, 'label' => 'Ca sang', 'price' => '100000.0000'],
            ['id' => 2, 'requestedOrder' => 1, 'label' => 'Ca chieu', 'price' => '200000.0000'],
        ]);

        self::assertSame('Ca chieu', $result[0]['label']);
        self::assertSame('200000.0000', $result[0]['price']);
        self::assertSame('Ca sang', $result[1]['label']);
        self::assertSame('100000.0000', $result[1]['price']);
    }
}
