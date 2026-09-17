<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class CustomerGatewayTest extends TestCase {
    public function test_lay_chi_tiet_khach_hang_theo_id(): void {
        hotel_booking_test_reset();
        update_option(Hotel_Booking_Settings::OPTION_API_KEY, 'test-public-api-key');
        $transport = new Hotel_Booking_Fake_Transport();
        $transport->queue_json(200, ['data' => [
            'id' => 63182,
            'code' => 'KH0001',
            'name' => 'Tài Lộc Quá Lớn',
        ]]);

        $customer = (new Hotel_Booking_Customer_Gateway(new Hotel_Booking_Client($transport)))->customer(63182);

        self::assertSame(63182, $customer['id']);
        self::assertSame('Tài Lộc Quá Lớn', $customer['name']);
        self::assertStringContainsString('/customer/63182', $transport->last_request()['url']);
    }
}
