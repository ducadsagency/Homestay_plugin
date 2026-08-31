<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Toàn bộ logic kết luận của Site_Booking_Reconciler::decide() — chạy qua Client thật
 * với transport giả để kiểm cả tầng bóc response, không chỉ nhánh if.
 *
 * Nguyên tắc đang được ghim: chỉ CONFIRMED khi có bằng chứng dương tính (Order mang mã
 * đơn trong note), chỉ FAILED (trả ô) khi hai lần dò độc lập cùng thấy "không có gì",
 * mọi trường hợp lưng chừng phải giữ nguyên unknown.
 */
final class SiteBookingReconcilerTest extends TestCase {
    private const BRANCH = 100;
    private const CODE = 'WEBAB1';

    private Hotel_Booking_Fake_Transport $transport;
    private Hotel_Booking_Order_Gateway $gateway;

    protected function setUp(): void {
        hotel_booking_test_reset();
        update_option(Hotel_Booking_Settings::OPTION_API_KEY, 'TEST-KEY-123456');
        $this->transport = new Hotel_Booking_Fake_Transport();
        $this->gateway = new Hotel_Booking_Order_Gateway(new Hotel_Booking_Client($this->transport));
    }

    /** @param array<string,mixed> $overrides */
    private static function booking(array $overrides = []): array {
        return array_merge([
            'uuid' => '11111111-2222-3333-4444-555555555555',
            'code' => self::CODE,
            'branchId' => self::BRANCH,
            'status' => Hotel_Booking_Site_Booking_Repository::STATUS_UNKNOWN,
            'reconcileAttempts' => 0,
            'createdAt' => gmdate('Y-m-d H:i:s', time() - 300),
        ], $overrides);
    }

    /** @param array<string,mixed> $extra */
    private static function order(string $uuid, array $extra = []): array {
        return array_merge(['uuid' => $uuid, 'branchId' => self::BRANCH], $extra);
    }

    public function test_khong_goi_duoc_danh_sach_thi_khong_ket_luan_gi(): void {
        $this->transport->queue_failure(new RuntimeException('mạng đứt'));

        $verdict = Hotel_Booking_Site_Booking_Reconciler::decide(self::booking(), $this->gateway);

        self::assertSame('unreachable', $verdict['conclusion']);
    }

    public function test_trang_day_thi_giu_nguyen_vi_danh_sach_co_the_thieu(): void {
        $orders = array_map(
            static fn(int $i): array => self::order('uuid-' . $i),
            range(1, 50)
        );
        $this->transport->queue_json(200, ['data' => $orders]);

        $verdict = Hotel_Booking_Site_Booking_Reconciler::decide(self::booking(), $this->gateway);

        self::assertSame('inconclusive', $verdict['conclusion']);
    }

    public function test_lan_do_dau_khong_thay_gi_thi_chua_duoc_tra_o(): void {
        $this->transport->queue_json(200, ['data' => []]);

        $verdict = Hotel_Booking_Site_Booking_Reconciler::decide(
            self::booking(['reconcileAttempts' => 0]),
            $this->gateway
        );

        self::assertSame('inconclusive', $verdict['conclusion']);
    }

    public function test_lan_do_thu_hai_van_khong_thay_gi_thi_ket_luan_chua_tao(): void {
        $this->transport->queue_json(200, ['data' => []]);

        $verdict = Hotel_Booking_Site_Booking_Reconciler::decide(
            self::booking(['reconcileAttempts' => 1]),
            $this->gateway
        );

        self::assertSame('failed', $verdict['conclusion']);
        self::assertStringContainsString('không có Order nào', (string) $verdict['reason']);
    }

    public function test_order_cua_chi_nhanh_khac_khong_duoc_tinh_la_kha_nghi(): void {
        $this->transport->queue_json(200, ['data' => [
            self::order('uuid-khac', ['branchId' => 999]),
        ]]);

        $verdict = Hotel_Booking_Site_Booking_Reconciler::decide(
            self::booking(['reconcileAttempts' => 1]),
            $this->gateway
        );

        // Lọc theo chi nhánh xong thì danh sách rỗng — cùng kết luận với "không thấy gì".
        self::assertSame('failed', $verdict['conclusion']);
    }

    public function test_tim_thay_order_mang_ma_don_trong_note_thi_confirmed(): void {
        $this->transport->queue_json(200, ['data' => [self::order('kv-uuid-1')]]);
        $this->transport->queue_json(200, ['data' => self::order('kv-uuid-1', [
            'roomClasses' => [['id' => 7, 'note' => self::CODE]],
        ])]);

        $verdict = Hotel_Booking_Site_Booking_Reconciler::decide(self::booking(), $this->gateway);

        self::assertSame('confirmed', $verdict['conclusion']);
        self::assertSame('kv-uuid-1', $verdict['orderUuid']);
        self::assertSame(self::CODE, $verdict['order']['roomClasses'][0]['note']);
    }

    public function test_co_order_nhung_khong_mang_ma_thi_de_nguoi_that_doi_chieu(): void {
        $this->transport->queue_json(200, ['data' => [self::order('kv-uuid-2')]]);
        $this->transport->queue_json(200, ['data' => self::order('kv-uuid-2', [
            'roomClasses' => [['id' => 7, 'note' => 'don-cua-nguoi-khac']],
        ])]);

        $verdict = Hotel_Booking_Site_Booking_Reconciler::decide(self::booking(), $this->gateway);

        // KHÔNG được failed: chưa xác minh KiotViet có trả note về hay không, thiếu
        // bằng chứng thì không được trả ô.
        self::assertSame('inconclusive', $verdict['conclusion']);
    }

    public function test_dut_mang_giua_luc_doc_chi_tiet_thi_khong_ket_luan(): void {
        $this->transport->queue_json(200, ['data' => [self::order('kv-uuid-3')]]);
        $this->transport->queue_failure(new RuntimeException('mạng đứt giữa chừng'));

        $verdict = Hotel_Booking_Site_Booking_Reconciler::decide(self::booking(), $this->gateway);

        self::assertSame('unreachable', $verdict['conclusion']);
    }

    public function test_qua_nhieu_don_kha_nghi_thi_dung_lai_khong_vat_quota(): void {
        $orders = array_map(
            static fn(int $i): array => self::order('uuid-' . $i),
            range(1, 11) // MAX_DETAIL_LOOKUPS = 10
        );
        $this->transport->queue_json(200, ['data' => $orders]);

        $verdict = Hotel_Booking_Site_Booking_Reconciler::decide(self::booking(), $this->gateway);

        self::assertSame('inconclusive', $verdict['conclusion']);
        // Chỉ đúng MỘT request (order/list) — không có lời gọi chi tiết nào được bắn ra.
        self::assertSame(1, $this->transport->request_count());
    }

    public function test_carries_code_khop_chinh_xac_va_chiu_duoc_khoang_trang(): void {
        self::assertTrue(Hotel_Booking_Site_Booking_Reconciler::carries_code(
            ['roomClasses' => [['note' => '  ' . self::CODE . ' ']]],
            self::CODE
        ));
        self::assertFalse(Hotel_Booking_Site_Booking_Reconciler::carries_code(
            ['roomClasses' => [['note' => self::CODE . '-khac']]],
            self::CODE
        ));
    }

    public function test_carries_code_khong_nhan_vo_khi_thieu_du_lieu(): void {
        // Thiếu roomClasses, roomClasses sai kiểu, hay mã rỗng — đều không được nhận.
        self::assertFalse(Hotel_Booking_Site_Booking_Reconciler::carries_code([], self::CODE));
        self::assertFalse(Hotel_Booking_Site_Booking_Reconciler::carries_code(
            ['roomClasses' => 'khong-phai-mang'],
            self::CODE
        ));
        self::assertFalse(Hotel_Booking_Site_Booking_Reconciler::carries_code(
            ['roomClasses' => [['note' => '']]],
            ''
        ));
    }
}
