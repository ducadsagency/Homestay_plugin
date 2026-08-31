<?php
/**
 * Gỡ kẹt đơn website ở trạng thái `unknown`.
 *
 * Bối cảnh: on_unknown() của Site_Booking_Service GIỮ ô khi không biết KiotViet đã nhận
 * đơn hay chưa — quyết định đúng, nhưng trước file này thì không có gì dò lại cả: ô bị
 * giữ vĩnh viễn và số ca đó biến mất khỏi kho phòng của website. Reconciler này là mảnh
 * còn thiếu: dò lại KiotViet để kết luận, và CHỈ kết luận khi có bằng chứng.
 *
 * Khác Intent_Reconciler (luồng cũ) một điểm quyết định: luồng website gửi mã đơn của
 * chính mình trong roomClasses[0].note (xem order_payload()), nên ở đây có cách nhận
 * diện DƯƠNG TÍNH — một Order mang đúng mã đơn trong note chắc chắn là của đơn này,
 * không phải đoán theo cửa sổ thời gian.
 *
 * Bốn kết luận, bốn hệ quả khác hẳn nhau:
 *   - confirmed:    tìm thấy Order mang mã đơn -> chốt CONFIRMED, GIỮ ô. An toàn tuyệt
 *                   đối vì là bằng chứng dương tính.
 *   - failed:       danh sách Order hợp lệ, KHÔNG có Order nào của chi nhánh trong cửa
 *                   sổ thời gian, và đây KHÔNG phải lần dò đầu -> đơn chưa từng được tạo
 *                   -> TRẢ Ô cho khách khác. Trả ô là hành động không đảo ngược được nên
 *                   đòi hai lần dò độc lập cùng ra "không có gì".
 *   - inconclusive: gọi được KiotViet nhưng chưa đủ bằng chứng (trang đầy, quá nhiều
 *                   đơn khả nghi, không đơn nào mang mã) -> GIỮ NGUYÊN unknown, đếm một
 *                   lần thử. Quá trần thì thôi tự dò, chờ người bấm nút Đối soát.
 *   - unreachable:  không gọi được KiotViet -> không được kết luận gì, KHÔNG đếm lần
 *                   thử — mạng hỏng không phải lỗi của đơn này, không được tiêu quota
 *                   thử của nó.
 *
 * GIỚI HẠN PHẢI BIẾT TRƯỚC KHI TIN NHÁNH failed: cửa sổ thời gian gửi cho order/list
 * dùng cùng giả định UTC với Intent_Reconciler, mà timezone thật của KiotViet CHƯA được
 * xác minh (docs/missing-kiotviet-docs.md §4). Nếu KiotViet hiểu tham số theo GMT+7 thì
 * danh sách trả về có thể thiếu đơn vừa tạo và nhánh failed sẽ trả ô oan — tức rủi ro
 * bán trùng. Việc "xác nhận base URL/timezone" trong checklist trước production vì thế
 * là ĐIỀU KIỆN TIÊN QUYẾT của nhánh này, không phải việc làm cho đẹp.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Site_Booking_Reconciler {
    public const MAX_ATTEMPTS = 5;

    private const LOOKBACK_SECONDS = 600;
    /** Trần pageSize của order/list theo db.md §15 — trang đầy nghĩa là danh sách CÓ THỂ thiếu. */
    private const PAGE_SIZE = 50;
    /** Mỗi đơn khả nghi tốn một lời gọi 9.2; quá số này thì dừng để không vắt quota API. */
    private const MAX_DETAIL_LOOKUPS = 10;
    /** Đơn unknown phải già ít nhất chừng này mới bị quét — tránh đụng push() đang chạy dở. */
    private const SWEEP_MIN_AGE = 180;
    private const SWEEP_BATCH = 20;

    public function __construct(
        private readonly Hotel_Booking_Order_Gateway $gateway,
        private readonly Hotel_Booking_Site_Booking_Repository $bookings
    ) {}

    public static function create(): self {
        return new self(
            Hotel_Booking_Order_Gateway::create(),
            Hotel_Booking_Site_Booking_Repository::make()
        );
    }

    /**
     * Dò lại một đơn. Trả true khi đi tới kết luận cuối (confirmed/failed).
     *
     * @param bool $force true = người vận hành bấm nút, bỏ qua trần số lần dò của máy.
     */
    public function reconcile(string $uuid, bool $force = false): bool {
        $booking = $this->bookings->find($uuid);
        if ($booking === null || (string) $booking['status'] !== Hotel_Booking_Site_Booking_Repository::STATUS_UNKNOWN) {
            return false;
        }
        if (!$force && (int) ($booking['reconcileAttempts'] ?? 0) >= self::MAX_ATTEMPTS) {
            Hotel_Booking_Logger::warning(
                'Đơn website ' . $uuid . ' vượt trần số lần dò lại, chờ xử lý thủ công (nút Đối soát).'
            );
            return false;
        }

        $verdict = self::decide($booking, $this->gateway);

        switch ($verdict['conclusion']) {
            case 'confirmed':
                $this->bookings->mark(
                    $uuid,
                    Hotel_Booking_Site_Booking_Repository::STATUS_CONFIRMED,
                    ['kiotvietOrderUuid' => $verdict['orderUuid'], 'syncError' => null]
                );
                // Cùng hợp đồng với on_order_created(): mirror hỏng chỉ log, nguồn sự thật đã đúng.
                if (!Hotel_Booking_Order_Repository::make()->upsert_order($verdict['order'])) {
                    Hotel_Booking_Logger::error(
                        'Ghi mirror hotel_orders thất bại cho đơn website vừa đối soát CONFIRMED (uuid=' . $uuid . ').'
                    );
                }
                Hotel_Booking_Logger::warning(
                    'Đối soát: đơn website ' . $uuid . ' đã tìm thấy tại KiotViet, chốt CONFIRMED.'
                );
                return true;

            case 'failed':
                // Cùng thứ tự với on_api_error(): trả ô trước, đổi trạng thái sau.
                $this->bookings->delete_slots($uuid);
                $this->bookings->mark(
                    $uuid,
                    Hotel_Booking_Site_Booking_Repository::STATUS_FAILED,
                    ['syncError' => $verdict['reason']]
                );
                Hotel_Booking_Logger::warning(
                    'Đối soát: đơn website ' . $uuid . ' kết luận chưa được tạo tại KiotViet, đã trả ô. '
                    . $verdict['reason']
                );
                return true;

            case 'inconclusive':
                $this->bookings->bump_reconcile_attempts($uuid);
                Hotel_Booking_Logger::warning(
                    'Đối soát đơn website ' . $uuid . ' chưa kết luận được: ' . $verdict['reason']
                );
                return false;

            default: // unreachable
                Hotel_Booking_Logger::warning(
                    'Không dò lại được đơn website ' . $uuid . ': ' . $verdict['reason']
                );
                return false;
        }
    }

    /** Quét các đơn unknown tới lượt, dùng cho cron và sau này cho nút quét tay nếu cần. */
    public function sweep(): int {
        $done = 0;
        $rows = $this->bookings->unknown_to_reconcile(self::SWEEP_MIN_AGE, self::MAX_ATTEMPTS, self::SWEEP_BATCH);
        foreach ($rows as $row) {
            if ($this->reconcile((string) $row['uuid'])) {
                $done++;
            }
        }
        return $done;
    }

    /**
     * Toàn bộ logic quyết định, tách thuần để test không cần database.
     *
     * @param array<string,mixed> $booking hàng hotel_site_bookings
     * @return array{conclusion:string, reason?:string, orderUuid?:string, order?:array<string,mixed>}
     */
    public static function decide(array $booking, Hotel_Booking_Order_Gateway $gateway): array {
        $code = trim((string) ($booking['code'] ?? ''));
        $branchId = (int) ($booking['branchId'] ?? 0);
        $attempts = (int) ($booking['reconcileAttempts'] ?? 0);
        $createdAt = strtotime((string) ($booking['createdAt'] ?? '')) ?: time();

        try {
            $orders = $gateway->orders([
                'createdDateFrom' => gmdate('Y-m-d\TH:i:s\Z', $createdAt - self::LOOKBACK_SECONDS),
                'createdDateTo' => gmdate('Y-m-d\TH:i:s\Z', time()),
                'pageSize' => self::PAGE_SIZE,
            ]);
        } catch (Throwable $error) {
            return ['conclusion' => 'unreachable', 'reason' => $error->getMessage()];
        }

        if (count($orders) >= self::PAGE_SIZE) {
            return [
                'conclusion' => 'inconclusive',
                'reason' => 'order/list trả về trang đầy — danh sách có thể thiếu, không dám kết luận.',
            ];
        }

        $candidates = $branchId > 0
            ? array_values(array_filter(
                $orders,
                static fn(array $order): bool => (int) ($order['branchId'] ?? 0) === $branchId
            ))
            : $orders;

        if ($candidates === []) {
            if ($attempts < 1) {
                return [
                    'conclusion' => 'inconclusive',
                    'reason' => 'Lần dò đầu không thấy Order nào — chờ một lần dò nữa trước khi trả ô.',
                ];
            }
            return [
                'conclusion' => 'failed',
                'reason' => 'Đã dò lại KiotViet ' . ($attempts + 1) . ' lần: không có Order nào của chi nhánh trong cửa sổ thời gian.',
            ];
        }

        if (count($candidates) > self::MAX_DETAIL_LOOKUPS) {
            return [
                'conclusion' => 'inconclusive',
                'reason' => sprintf('%d Order khả nghi trong cửa sổ thời gian — quá nhiều để đối chiếu tự động.', count($candidates)),
            ];
        }

        foreach ($candidates as $candidate) {
            $candidateUuid = (string) ($candidate['uuid'] ?? '');
            if ($candidateUuid === '') {
                continue;
            }
            try {
                $detail = $gateway->order($candidateUuid);
            } catch (Throwable $error) {
                return ['conclusion' => 'unreachable', 'reason' => $error->getMessage()];
            }
            if (self::carries_code($detail, $code)) {
                return ['conclusion' => 'confirmed', 'orderUuid' => $candidateUuid, 'order' => $detail];
            }
        }

        /*
         * Có Order trong cửa sổ nhưng không Order nào mang mã đơn. KHÔNG được kết luận
         * failed ở đây: chưa xác minh được KiotViet có trả note của roomClasses về trong
         * 9.2 hay không (docs/missing-kiotviet-docs.md) — nếu note bị lược thì đơn của
         * mình có thể chính là một trong các Order kia. Thiếu bằng chứng thì giữ unknown.
         */
        return [
            'conclusion' => 'inconclusive',
            'reason' => sprintf('%d Order trong cửa sổ thời gian nhưng không Order nào mang mã đơn — cần đối chiếu thủ công.', count($candidates)),
        ];
    }

    /**
     * Order có mang mã đơn website không — tìm trong note của từng roomClass, đúng chỗ
     * order_payload() đã đặt nó.
     *
     * @param array<string,mixed> $orderDetail
     */
    public static function carries_code(array $orderDetail, string $code): bool {
        if ($code === '') {
            return false;
        }
        $roomClasses = $orderDetail['roomClasses'] ?? null;
        if (!is_array($roomClasses)) {
            return false;
        }
        foreach ($roomClasses as $roomClass) {
            if (is_array($roomClass) && trim((string) ($roomClass['note'] ?? '')) === $code) {
                return true;
            }
        }
        return false;
    }
}
