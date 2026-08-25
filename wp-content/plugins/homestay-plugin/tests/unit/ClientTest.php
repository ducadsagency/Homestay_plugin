<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * document.md Task 2: "transport fake test PublicApiKey ... và lỗi không lộ secret".
 */
final class ClientTest extends TestCase {
    private Hotel_Booking_Fake_Transport $transport;
    private Hotel_Booking_Client $client;

    protected function setUp(): void {
        hotel_booking_test_reset();
        update_option(Hotel_Booking_Settings::OPTION_API_KEY, 'SIEU-BI-MAT-123456');
        $this->transport = new Hotel_Booking_Fake_Transport();
        $this->client = new Hotel_Booking_Client($this->transport);
    }

    public function test_gui_kem_header_publicapikey_va_accept_json(): void {
        $this->transport->queue_json(200, ['data' => []]);

        $this->client->get('branches');

        $headers = $this->transport->last_request()['headers'];
        self::assertSame('SIEU-BI-MAT-123456', $headers['PublicApiKey']);
        self::assertSame('application/json', $headers['Accept']);
    }

    public function test_tu_choi_endpoint_ngoai_allow_list(): void {
        $this->expectException(Hotel_Booking_Api_Exception::class);

        $this->client->get('admin/customers');
    }

    public function test_loi_khong_chua_secret(): void {
        $this->transport->queue_raw(403, 'Forbidden for key SIEU-BI-MAT-123456');

        try {
            $this->client->get('branches');
            self::fail('Phải ném Hotel_Booking_Api_Exception.');
        } catch (Hotel_Booking_Api_Exception $error) {
            self::assertStringNotContainsString('SIEU-BI-MAT-123456', $error->getMessage());
        }
    }

    public function test_retry_loi_tam_thoi_cho_method_get(): void {
        $this->transport->queue_raw(503, 'service unavailable');
        $this->transport->queue_json(200, ['data' => [['id' => 1]]]);

        $response = $this->client->get('branches');

        self::assertSame(2, $this->transport->request_count());
        self::assertCount(1, Hotel_Booking_Client::rows($response));
    }

    public function test_khong_retry_post_order_de_tranh_booking_trung(): void {
        // Nếu POST /order được retry, KiotViet có thể tạo hai Order cho cùng một khách.
        $this->transport->queue_raw(503, 'service unavailable');
        $this->transport->queue_json(200, ['data' => ['uuid' => 'x']]);

        try {
            $this->client->post('order', ['phone' => '0900000000']);
        } catch (Hotel_Booking_Api_Exception $error) {
            // mong đợi
        }

        self::assertSame(1, $this->transport->request_count());
    }

    public function test_bao_loi_khi_chua_cau_hinh_api_key(): void {
        delete_option(Hotel_Booking_Settings::OPTION_API_KEY);

        $this->expectException(Hotel_Booking_Api_Exception::class);

        $this->client->get('branches');
    }
}
