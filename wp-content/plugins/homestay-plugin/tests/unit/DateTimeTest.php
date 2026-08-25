<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * strtotime() chấp nhận "now", "+1 day", "tomorrow" nên không dùng được để validate
 * input frontend. Các test này khoá chặt hành vi đó.
 */
final class DateTimeTest extends TestCase {
    protected function setUp(): void {
        hotel_booking_test_reset();
    }

    public function test_chap_nhan_iso8601_co_offset(): void {
        $parsed = Hotel_Booking_DateTime::parse('2026-09-01T14:00:00+07:00');

        self::assertSame('2026-09-01 14:00:00', $parsed->format('Y-m-d H:i:s'));
    }

    public function test_tu_choi_chuoi_thoi_gian_tuong_doi(): void {
        foreach (['now', '+1 day', 'tomorrow', 'next monday', ''] as $value) {
            self::assertNull(
                Hotel_Booking_DateTime::try_parse($value),
                'Phải từ chối chuỗi: ' . $value
            );
        }
    }

    public function test_tu_choi_chuoi_thua_ky_tu(): void {
        self::assertNull(Hotel_Booking_DateTime::try_parse('2026-09-01T14:00:00 rác'));
    }

    public function test_for_storage_tra_null_khi_khong_parse_duoc(): void {
        self::assertNull(Hotel_Booking_DateTime::for_storage('không phải ngày'));
    }

    public function test_hau_to_Z_duoc_hieu_la_UTC(): void {
        // Nếu Z bị coi là ký tự thường, giá trị sẽ lệch đúng 7 tiếng với GMT+7.
        $parsed = Hotel_Booking_DateTime::parse('2026-09-01T07:00:00Z');

        self::assertSame('2026-09-01 14:00:00', $parsed->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))->format('Y-m-d H:i:s'));
    }

    public function test_chap_nhan_phan_le_giay(): void {
        $parsed = Hotel_Booking_DateTime::parse('2026-09-01T14:00:00.000+07:00');

        self::assertSame('2026-09-01 14:00:00', $parsed->format('Y-m-d H:i:s'));
    }

    public function test_chap_nhan_offset_khong_co_dau_hai_cham(): void {
        $parsed = Hotel_Booking_DateTime::parse('2026-09-01T14:00:00+0700');

        self::assertSame('+07:00', $parsed->format('P'));
    }

    public function test_gui_kiotviet_dung_dinh_dang_tai_lieu(): void {
        // Tài liệu mục 9.1: "checkInTime":"2024-04-20 00:00:00" — không có T, không offset.
        $value = Hotel_Booking_DateTime::for_kiotviet(Hotel_Booking_DateTime::parse('2026-09-01T14:00:00+07:00'));

        self::assertSame('2026-09-01 14:00:00', $value);
    }

    public function test_gui_kiotviet_quy_doi_ve_gio_dia_phuong(): void {
        // Đầu vào UTC phải được quy về giờ khách sạn trước khi bỏ offset, nếu không sẽ lệch 7 tiếng.
        $value = Hotel_Booking_DateTime::for_kiotviet(Hotel_Booking_DateTime::parse('2026-09-01T07:00:00Z'));

        self::assertSame('2026-09-01 14:00:00', $value);
    }
}
