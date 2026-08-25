<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * db.md §17 cấm dùng FLOAT cho tiền. Money là lớp bảo vệ chống lệch số khi cộng dồn.
 */
final class MoneyTest extends TestCase {
    public function test_cong_don_nhieu_dong_khong_lech_nhu_float(): void {
        // Arrange: 0.1 + 0.2 bằng float PHP cho 0.30000000000000004.
        $a = Hotel_Booking_Money::from('0.1');
        $b = Hotel_Booking_Money::from('0.2');

        // Act
        $sum = $a->plus($b);

        // Assert
        self::assertSame('0.3000', $sum->to_decimal());
    }

    public function test_nhan_so_luong_giu_nguyen_do_chinh_xac(): void {
        $unitPrice = Hotel_Booking_Money::from('350000');

        $lineTotal = $unitPrice->times(3);

        self::assertSame('1050000.0000', $lineTotal->to_decimal());
    }

    public function test_lam_tron_nua_len_khi_qua_bon_chu_so_thap_phan(): void {
        self::assertSame('1.2346', Hotel_Booking_Money::from('1.23455')->to_decimal());
        self::assertSame('1.2345', Hotel_Booking_Money::from('1.23454')->to_decimal());
    }

    public function test_tu_choi_gia_tri_khong_phai_so(): void {
        $this->expectException(InvalidArgumentException::class);

        Hotel_Booking_Money::from('1.000.000');
    }

    public function test_so_tien_gui_kiotviet_la_so_nguyen(): void {
        // Tài liệu mục 9.1 khai báo price/amount kiểu long, ví dụ "20000".
        self::assertSame('20000', Hotel_Booking_Money::from('20000')->to_kiotviet_amount());
        self::assertSame('500000', Hotel_Booking_Money::from('500000.0000')->to_kiotviet_amount());
        self::assertSame('101', Hotel_Booking_Money::from('100.5')->to_kiotviet_amount());
        self::assertSame('100', Hotel_Booking_Money::from('100.4')->to_kiotviet_amount());
    }

    public function test_tru_ra_so_am_duoc_nhan_biet(): void {
        $result = Hotel_Booking_Money::from(1)->minus(Hotel_Booking_Money::from(2));

        self::assertTrue($result->is_negative());
        self::assertSame('-1.0000', $result->to_decimal());
    }
}
