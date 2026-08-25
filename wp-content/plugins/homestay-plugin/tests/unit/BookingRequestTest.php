<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * document.md §6 bước 1 và §10: customerName/phone thiếu -> lỗi; client gửi money giả
 * thì bị bỏ qua hoàn toàn.
 */
final class BookingRequestTest extends TestCase {
    protected function setUp(): void {
        hotel_booking_test_reset();
    }

    public function test_thieu_customer_name_bi_tu_choi(): void {
        $this->expectException(InvalidArgumentException::class);

        Hotel_Booking_Booking_Request::from_array($this->input(['customerName' => '']), true);
    }

    public function test_thieu_phone_bi_tu_choi(): void {
        $this->expectException(InvalidArgumentException::class);

        Hotel_Booking_Booking_Request::from_array($this->input(['phone' => '']), true);
    }

    public function test_quote_khong_bat_buoc_thong_tin_khach(): void {
        $request = Hotel_Booking_Booking_Request::from_array(
            $this->input(['customerName' => '', 'phone' => '']),
            false
        );

        self::assertSame(1, $request->cart()->branchId());
    }

    public function test_counter_type_bon_bi_tu_choi_khi_tao_booking(): void {
        // db.md §4: tạo booking chỉ 1/2/3. Giá trị 4 (tháng) chỉ đọc từ mirror.
        $this->expectException(InvalidArgumentException::class);

        Hotel_Booking_Booking_Request::from_array($this->input(['counterType' => 4]), true);
    }

    public function test_checkout_truoc_checkin_bi_tu_choi(): void {
        $this->expectException(InvalidArgumentException::class);

        Hotel_Booking_Booking_Request::from_array($this->input([
            'checkInTime' => '2026-09-02T14:00:00+07:00',
            'checkOutTime' => '2026-09-01T12:00:00+07:00',
        ]), true);
    }

    public function test_cong_don_khi_gui_trung_hang_phong(): void {
        $request = Hotel_Booking_Booking_Request::from_array($this->input([
            'roomClasses' => [['id' => 10, 'quantity' => 1], ['id' => 10, 'quantity' => 2]],
        ]), true);

        $rooms = $request->cart()->room_classes();
        self::assertCount(1, $rooms);
        self::assertSame(3, $rooms[0]['quantity']);
    }

    public function test_payment_method_ngoai_danh_sach_bi_tu_choi(): void {
        $this->expectException(InvalidArgumentException::class);

        Hotel_Booking_Booking_Request::from_array($this->input([
            'payment' => ['method' => 'momo', 'amount' => 1000],
        ]), true);
    }

    public function test_quantity_khong_nguyen_duong_bi_tu_choi(): void {
        $this->expectException(InvalidArgumentException::class);

        Hotel_Booking_Booking_Request::from_array($this->input([
            'roomClasses' => [['id' => 10, 'quantity' => 0]],
        ]), true);
    }

    /** @param array<string,mixed> $overrides */
    private function input(array $overrides = []): array {
        return array_merge([
            'customerName' => 'Nguyễn Văn A',
            'phone' => '0900000000',
            'branchId' => 1,
            'counterType' => 2,
            'checkInTime' => '2026-09-01T14:00:00+07:00',
            'checkOutTime' => '2026-09-02T12:00:00+07:00',
            'roomClasses' => [['id' => 10, 'quantity' => 1]],
        ], $overrides);
    }
}
