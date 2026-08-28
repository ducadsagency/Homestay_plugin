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

    public function test_ten_dai_dung_190_ky_tu_duoc_chap_nhan(): void {
        // Dùng ký tự có dấu (3 byte/ký tự trong UTF-8) để bắt lỗi nếu implementation lỡ đếm
        // theo byte (strlen) thay vì theo ký tự (mb_strlen): 190 ký tự có dấu dài hơn 190
        // byte rất nhiều, đếm sai kiểu sẽ từ chối oan một cái tên vẫn còn hợp lệ.
        $name = str_repeat('ệ', 190);

        $request = Hotel_Booking_Site_Booking_Request::from_array(['customerName' => $name] + self::valid());

        self::assertSame($name, $request->customerName);
    }

    public function test_tu_choi_ten_vuot_qua_190_ky_tu(): void {
        $this->expectException(InvalidArgumentException::class);

        Hotel_Booking_Site_Booking_Request::from_array(['customerName' => str_repeat('ệ', 191)] + self::valid());
    }

    public function test_note_dai_dung_2000_ky_tu_duoc_chap_nhan(): void {
        $note = str_repeat('ệ', 2000);

        $request = Hotel_Booking_Site_Booking_Request::from_array(['note' => $note] + self::valid());

        self::assertSame($note, $request->note);
    }

    public function test_tu_choi_note_vuot_qua_2000_ky_tu(): void {
        $this->expectException(InvalidArgumentException::class);

        Hotel_Booking_Site_Booking_Request::from_array(['note' => str_repeat('ệ', 2001)] + self::valid());
    }

    public function test_email_dai_dung_190_ky_tu_duoc_giu(): void {
        // Test này đi CẶP với test_email_vuot_qua_190_ky_tu_bi_bo_ve_rong ngay dưới đây — một
        // mình test "191+ bị bỏ" không ghim được biên gì cả, vì email bị bỏ về '' vì HAI lý do
        // khác nhau (quá dài, HOẶC is_email() từ chối), nên test đó vẫn xanh kể cả khi ai đó
        // xoá hẳn kiểm MAX_EMAIL_LENGTH. Chỉ khi email 190 ký tự (đúng hình dạng, chỉ khác độ
        // dài) được GIỮ, ta mới chứng minh được is_email() chấp nhận email dài ngần này, nên
        // việc 191 ký tự bị bỏ chắc chắn do kiểm độ dài, không phải do định dạng.
        $localPart = str_repeat('a', 60);
        // 60 (local) + 1 ('@') + 60 + 1 ('.') + 60 + 1 ('.') + 7 = 190.
        $domain = str_repeat('b', 60) . '.' . str_repeat('c', 60) . '.' . str_repeat('d', 3) . '.com';
        $email = $localPart . '@' . $domain;
        self::assertSame(190, mb_strlen($email));

        $request = Hotel_Booking_Site_Booking_Request::from_array(['email' => $email] + self::valid());

        self::assertSame($email, $request->email);
    }

    public function test_email_vuot_qua_190_ky_tu_bi_bo_ve_rong(): void {
        // Ghép nhiều nhãn tên miền hợp lệ (mỗi nhãn <= 63 ký tự) để vượt 190 ký tự mà vẫn
        // đúng định dạng email — tách bạch nguyên nhân "quá dài" khỏi nguyên nhân "sai định
        // dạng" đã có test riêng ở trên. Email là tuỳ chọn nên không được làm hỏng cả đơn.
        $localPart = str_repeat('a', 60);
        $domain = str_repeat('b', 60) . '.' . str_repeat('c', 60) . '.' . str_repeat('d', 10) . '.com';
        $email = $localPart . '@' . $domain;
        self::assertGreaterThan(190, mb_strlen($email));

        $request = Hotel_Booking_Site_Booking_Request::from_array(['email' => $email] + self::valid());

        self::assertSame('', $request->email);
    }
}
