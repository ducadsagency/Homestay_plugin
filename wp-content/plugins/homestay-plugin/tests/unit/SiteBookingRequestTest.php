<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Ranh giới hệ thống: mọi dữ liệu từ khách phải bị nghi ngờ. Giá KHÔNG có mặt ở đây —
 * máy chủ tự tính, không bao giờ nhận số tiền do trình duyệt gửi lên.
 */
final class SiteBookingRequestTest extends TestCase {
    /** @return array<string,mixed> */
    private static function valid(): array {
        return [
            'roomId' => 7,
            'date' => '2026-09-01',
            'slotIds' => [11, 12],
            'customerName' => '  Nguyễn Văn A  ',
            'phone' => '0901 234 567',
            'email' => 'a@example.com',
            'adultQuantity' => 2,
            'childQuantity' => 0,
            'note' => 'Xin phòng tầng cao',
        ];
    }

    public function test_chuan_hoa_du_lieu_hop_le(): void {
        $request = Hotel_Booking_Site_Booking_Request::from_array(self::valid());

        self::assertSame(7, $request->roomId);
        self::assertSame('2026-09-01', $request->date);
        self::assertSame([11, 12], $request->slotIds);
        self::assertSame('Nguyễn Văn A', $request->customerName);
        self::assertSame('0901234567', $request->phone);
    }

    public function test_tu_choi_ngay_sai_dinh_dang(): void {
        $this->expectException(InvalidArgumentException::class);

        Hotel_Booking_Site_Booking_Request::from_array(['date' => '01/09/2026'] + self::valid());
    }

    public function test_tu_choi_so_dien_thoai_khong_hop_le(): void {
        $this->expectException(InvalidArgumentException::class);

        Hotel_Booking_Site_Booking_Request::from_array(['phone' => '123'] + self::valid());
    }

    public function test_tu_choi_danh_sach_ca_rong(): void {
        $this->expectException(InvalidArgumentException::class);

        Hotel_Booking_Site_Booking_Request::from_array(['slotIds' => []] + self::valid());
    }

    public function test_bo_ca_trung_lap(): void {
        $request = Hotel_Booking_Site_Booking_Request::from_array(['slotIds' => [11, 11, 12]] + self::valid());

        self::assertSame([11, 12], $request->slotIds);
    }

    public function test_email_sai_bi_bo_qua_chu_khong_lam_hong_don(): void {
        // Email là tuỳ chọn. Từ chối cả đơn vì một ký tự thừa trong email là quá đáng.
        $request = Hotel_Booking_Site_Booking_Request::from_array(['email' => 'khong-phai-email'] + self::valid());

        self::assertSame('', $request->email);
    }

    public function test_tu_choi_khi_khong_co_nguoi_lon(): void {
        $this->expectException(InvalidArgumentException::class);

        Hotel_Booking_Site_Booking_Request::from_array(['adultQuantity' => 0] + self::valid());
    }
}
