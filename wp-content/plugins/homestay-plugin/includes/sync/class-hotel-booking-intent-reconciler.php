<?php
/**
 * Gỡ kẹt intent ở trạng thái `unknown`.
 *
 * Bối cảnh: khi POST /public/order bị timeout hoặc đứt kết nối, plugin KHÔNG biết
 * KiotViet đã tạo Order hay chưa. Retry mù sẽ tạo booking trùng, còn để nguyên thì
 * Idempotency-Key đó kẹt vĩnh viễn. Reconciler dò lại danh sách Order để kết luận.
 *
 * GIỚI HẠN ĐÃ BIẾT: tài liệu (db.md §3) không có field nào cho phép đối chiếu chắc chắn
 * một Order với request gốc — Order không trả `phone`. Vì vậy reconciler CHỈ tự động
 * kết luận theo hướng an toàn:
 *
 *   - Gọi được order/list và KHÔNG có Order nào của chi nhánh trong cửa sổ thời gian
 *     -> kết luận chưa tạo -> chuyển sang `failed` để khách gửi lại cùng key.
 *   - Có Order khả nghi -> GIỮ NGUYÊN `unknown` và ghi log để vận hành xử lý tay.
 *     Tuyệt đối không tự nhận vơ một Order bất kỳ là của request này.
 *
 * Cần bổ sung field đối chiếu từ KiotViet để tự động hoá hoàn toàn — đã ghi ở
 * docs/missing-kiotviet-docs.md.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Intent_Reconciler {
    private const LOOKBACK_SECONDS = 600;
    private const MAX_ATTEMPTS = 5;

    public function __construct(
        private readonly Hotel_Booking_Order_Gateway $gateway,
        private readonly Hotel_Booking_Intent_Repository $intents,
        private readonly Hotel_Booking_Sync_State_Repository $syncState
    ) {}

    public static function create(): self {
        return new self(
            Hotel_Booking_Order_Gateway::create(),
            Hotel_Booking_Intent_Repository::make(),
            Hotel_Booking_Sync_State_Repository::make()
        );
    }

    public function reconcile(string $key): bool {
        $intent = $this->intents->find($key);
        if ($intent === null || $intent['state'] !== Hotel_Booking_Intent_Repository::STATE_UNKNOWN) {
            return false;
        }
        if ((int) ($intent['attempts'] ?? 0) > self::MAX_ATTEMPTS) {
            Hotel_Booking_Logger::warning('Intent vượt số lần dò lại, cần xử lý thủ công: ' . $key);
            return false;
        }

        $hint = self::hint($intent);
        $branchId = (int) ($hint['branchId'] ?? 0);
        $createdAt = strtotime((string) ($intent['createdAt'] ?? '')) ?: time();

        try {
            $orders = $this->gateway->orders([
                'createdDateFrom' => gmdate('Y-m-d\TH:i:s\Z', $createdAt - self::LOOKBACK_SECONDS),
                'createdDateTo' => gmdate('Y-m-d\TH:i:s\Z', time()),
                'pageSize' => 50,
            ]);
        } catch (Throwable $error) {
            // Không gọi được KiotViet thì KHÔNG được kết luận gì cả.
            $message = 'Dò lại intent ' . $key . ' thất bại: ' . $error->getMessage();
            Hotel_Booking_Logger::warning($message);
            $this->syncState->record_error('intent_reconcile', $message);
            return false;
        }

        $candidates = $branchId > 0
            ? array_values(array_filter(
                $orders,
                static fn(array $order): bool => (int) ($order['branchId'] ?? 0) === $branchId
            ))
            : $orders;

        if ($candidates === []) {
            // KiotViet trả danh sách hợp lệ mà không có Order nào -> chắc chắn chưa tạo.
            $this->intents->fail($key, 'Đã dò lại KiotViet: không có Order nào được tạo.');
            Hotel_Booking_Logger::warning('Intent ' . $key . ' được kết luận là chưa tạo Order.');
            return true;
        }

        Hotel_Booking_Logger::error(sprintf(
            'Intent %s có %d Order khả nghi trong cửa sổ thời gian, cần đối chiếu thủ công.',
            $key,
            count($candidates)
        ));
        return false;
    }

    /** Quét các intent còn treo, dùng cho nút "Sync now" và cron. */
    public function reconcile_pending(int $limit = 20): int {
        $done = 0;
        foreach ($this->intents->pending_unknown($limit) as $intent) {
            if ($this->reconcile((string) $intent['idempotencyKey'])) {
                $done++;
            }
        }
        return $done;
    }

    /**
     * @param array<string,mixed> $intent
     * @return array<string,mixed>
     */
    private static function hint(array $intent): array {
        $decoded = json_decode((string) ($intent['response'] ?? ''), true);
        return is_array($decoded) && is_array($decoded['reconcileHint'] ?? null) ? $decoded['reconcileHint'] : [];
    }
}
