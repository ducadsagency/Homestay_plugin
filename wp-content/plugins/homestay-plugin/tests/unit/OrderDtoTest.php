<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class OrderDtoTest extends TestCase {
    public function test_summary_tra_ve_du_lieu_hien_thi_cho_danh_sach_mo_rong(): void {
        $summary = Hotel_Booking_Order_Dto::summary([
            'uuid' => '00000000-0000-4000-8000-000000000001',
            'code' => 'DP004188',
            'customerId' => 63182,
            'customerName' => 'Tài Lộc Quá Lớn',
            'createdByName' => 'Nguyễn Văn A',
            'checkInTime' => '2026-09-13T11:00:00',
            'checkOutTime' => '2026-09-13T15:00:00',
        ]);

        self::assertSame('Tài Lộc Quá Lớn', $summary['customerName']);
        self::assertSame(63182, $summary['customerId']);
        self::assertSame('Nguyễn Văn A', $summary['createdByName']);
        self::assertSame('2026-09-13 11:00:00', $summary['checkInTime']);
        self::assertSame('2026-09-13 15:00:00', $summary['checkOutTime']);
    }
}
