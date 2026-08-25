<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * document.md §7: signature = HMAC_SHA256(data + timestamp + retailerCode + secretKey, secretKey),
 * kiểm bằng hash_equals, timestamp trong cửa sổ 5 phút.
 */
final class WebhookSignatureTest extends TestCase {
    private const SECRET = 'webhook-secret';
    private const RETAILER = 'homestay';

    public function test_chap_nhan_chu_ky_hop_le(): void {
        $data = '{"requestId":"abc"}';
        $timestamp = (string) time();

        self::assertTrue(Hotel_Booking_Webhook_Signature::is_valid(
            $data,
            $timestamp,
            self::RETAILER,
            self::SECRET,
            $this->sign($data, $timestamp)
        ));
    }

    public function test_tu_choi_chu_ky_sai(): void {
        $data = '{"requestId":"abc"}';
        $timestamp = (string) time();

        self::assertFalse(Hotel_Booking_Webhook_Signature::is_valid(
            $data,
            $timestamp,
            self::RETAILER,
            self::SECRET,
            'sai-chu-ky'
        ));
    }

    public function test_tu_choi_khi_thieu_bat_ky_thanh_phan_nao(): void {
        $timestamp = (string) time();

        self::assertFalse(Hotel_Booking_Webhook_Signature::is_valid('', $timestamp, self::RETAILER, self::SECRET, 'x'));
        self::assertFalse(Hotel_Booking_Webhook_Signature::is_valid('{}', '', self::RETAILER, self::SECRET, 'x'));
        self::assertFalse(Hotel_Booking_Webhook_Signature::is_valid('{}', $timestamp, '', self::SECRET, 'x'));
    }

    public function test_timestamp_qua_nam_phut_bi_tu_choi(): void {
        $now = time();

        self::assertTrue(Hotel_Booking_Webhook_Signature::is_fresh((string) ($now - 299), $now, 300));
        self::assertFalse(Hotel_Booking_Webhook_Signature::is_fresh((string) ($now - 301), $now, 300));
    }

    public function test_chi_ho_tro_ba_event_da_cong_bo(): void {
        self::assertTrue(Hotel_Booking_Webhook_Signature::supports_event('ORDER_CREATED'));
        self::assertTrue(Hotel_Booking_Webhook_Signature::supports_event('ORDER_UPDATED'));
        self::assertTrue(Hotel_Booking_Webhook_Signature::supports_event('ORDER_CANCELLED'));
        self::assertFalse(Hotel_Booking_Webhook_Signature::supports_event('ORDER_DELETED'));
    }

    private function sign(string $data, string $timestamp): string {
        return hash_hmac('sha256', $data . $timestamp . self::RETAILER . self::SECRET, self::SECRET);
    }
}
