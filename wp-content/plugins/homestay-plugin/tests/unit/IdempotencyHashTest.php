<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * document.md §5.2: cùng key với body hash khác -> 409. Nhưng tiền do client gửi không
 * được tham gia định danh request, nếu không kẻ xấu chỉ cần đổi `price` là qua được
 * kiểm tra idempotency.
 */
final class IdempotencyHashTest extends TestCase {
    public function test_bo_qua_gia_client_gui_khi_tinh_hash(): void {
        $a = Hotel_Booking_Intent_Repository::request_hash($this->body());
        $b = Hotel_Booking_Intent_Repository::request_hash($this->body([
            'roomClasses' => [['id' => 10, 'quantity' => 1, 'price' => 999, 'version' => 42]],
        ]));

        self::assertSame($a, $b);
    }

    public function test_doi_so_luong_thi_hash_khac(): void {
        $a = Hotel_Booking_Intent_Repository::request_hash($this->body());
        $b = Hotel_Booking_Intent_Repository::request_hash($this->body([
            'roomClasses' => [['id' => 10, 'quantity' => 2]],
        ]));

        self::assertNotSame($a, $b);
    }

    public function test_doi_so_dien_thoai_thi_hash_khac(): void {
        $a = Hotel_Booking_Intent_Repository::request_hash($this->body());
        $b = Hotel_Booking_Intent_Repository::request_hash($this->body(['phone' => '0911111111']));

        self::assertNotSame($a, $b);
    }

    public function test_hash_on_dinh_giua_cac_lan_goi(): void {
        self::assertSame(
            Hotel_Booking_Intent_Repository::request_hash($this->body()),
            Hotel_Booking_Intent_Repository::request_hash($this->body())
        );
    }

    /** @param array<string,mixed> $overrides */
    private function body(array $overrides = []): array {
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
