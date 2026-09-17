<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class OrderGatewayTest extends TestCase {
    private Hotel_Booking_Fake_Transport $transport;
    private Hotel_Booking_Order_Gateway $gateway;

    protected function setUp(): void {
        hotel_booking_test_reset();
        update_option(Hotel_Booking_Settings::OPTION_API_KEY, 'test-public-api-key');
        $this->transport = new Hotel_Booking_Fake_Transport();
        $this->gateway = new Hotel_Booking_Order_Gateway(new Hotel_Booking_Client($this->transport));
    }

    public function test_tai_toan_bo_uuid_theo_tung_trang_va_loai_bo_ban_ghi_trung_lap(): void {
        $firstPage = [];
        for ($index = 1; $index <= 50; $index++) {
            $firstPage[] = ['uuid' => sprintf('00000000-0000-4000-8000-%012d', $index)];
        }
        $this->transport->queue_json(200, ['data' => $firstPage]);
        $this->transport->queue_json(200, ['data' => [
            ['uuid' => '00000000-0000-4000-8000-000000000001'],
            ['uuid' => '00000000-0000-4000-8000-000000000051'],
            ['uuid' => 'not-a-uuid'],
        ]]);

        $uuids = $this->gateway->all_order_uuids(new DateTimeImmutable('2026-09-10T12:00:00Z'));

        self::assertCount(51, $uuids);
        self::assertSame('00000000-0000-4000-8000-000000000001', $uuids[0]);
        self::assertSame('00000000-0000-4000-8000-000000000051', $uuids[50]);
        self::assertSame(2, $this->transport->request_count());
        self::assertStringContainsString('pageIndex=0', $this->transport->requests[0]['url']);
        self::assertStringContainsString('pageIndex=1', $this->transport->requests[1]['url']);
        self::assertStringContainsString('pageSize=50', $this->transport->requests[0]['url']);
        self::assertStringContainsString(
            'createdDateFrom=2026-06-12T12:00:00Z',
            urldecode($this->transport->requests[0]['url'])
        );
        self::assertStringContainsString('createdDateTo=2026-09-10T12%3A00%3A00Z', $this->transport->requests[0]['url']);
    }
}
