<?php
/**
 * Orchestrator tạo booking (document.md §6).
 *
 * Thứ tự bắt buộc:
 *   claim intent -> đọc lại KiotViet -> quote server-side -> dựng payload ->
 *   POST /public/order -> mirror -> lưu addon extension -> hoàn tất intent.
 *
 * Nếu bước KiotViet lỗi thì KHÔNG ghi Order local giả (document.md §6 bước 9).
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Booking_Service {
    public function __construct(
        private readonly Hotel_Booking_Quote_Service $quotes,
        private readonly Hotel_Booking_Order_Gateway $orders,
        private readonly Hotel_Booking_Order_Repository $orderRepository,
        private readonly Hotel_Booking_Addon_Repository $addonRepository,
        private readonly Hotel_Booking_Discount_Repository $discountRepository
    ) {}

    public static function create(): self {
        return new self(
            Hotel_Booking_Quote_Service::create(),
            Hotel_Booking_Order_Gateway::create(),
            Hotel_Booking_Order_Repository::make(),
            Hotel_Booking_Addon_Repository::make(),
            Hotel_Booking_Discount_Repository::make()
        );
    }

    /**
     * @param array<string,mixed> $input
     * @return array<string,mixed> response body cho REST
     * @throws InvalidArgumentException lỗi validate.
     * @throws Hotel_Booking_Conflict_Exception hết phòng / sản phẩm không bán được.
     * @throws Hotel_Booking_Api_Exception lỗi phía KiotViet.
     */
    public function create_booking(array $input): array {
        $request = Hotel_Booking_Booking_Request::from_array($input, true);
        $quote = $this->quotes->quote($request);

        $payment = $request->payment();
        if ($payment !== null && $payment['amount']->greater_than($quote->total())) {
            throw new InvalidArgumentException('payment.amount vượt quá tổng tiền booking.');
        }

        $payload = Hotel_Booking_Order_Builder::build($request, $quote);
        $order = $this->orders->create_order($payload);
        if (!is_array($order) || empty($order['uuid'])) {
            throw new Hotel_Booking_Api_Exception('KiotViet không trả về Order hợp lệ.');
        }
        $uuid = (string) $order['uuid'];

        $this->orderRepository->upsert_order($order);
        $this->addonRepository->save($uuid, $quote->addon_lines());
        $this->discountRepository->save($uuid, $quote->applied_promotions());

        // Order mới làm availability của chi nhánh thay đổi ngay lập tức.
        Hotel_Booking_Catalog_Gateway::invalidate($request->cart()->branchId());

        return $this->response($order, $quote);
    }

    /**
     * @param array<string,mixed> $order
     * @return array<string,mixed>
     */
    private function response(array $order, Hotel_Booking_Quote_Result $quote): array {
        return [
            'order' => [
                'uuid' => (string) $order['uuid'],
                'code' => (string) ($order['code'] ?? ''),
                'status' => (int) ($order['status'] ?? 0),
            ],
            'pricing' => [
                'roomSubtotal' => $quote->room_subtotal()->to_number(),
                'addonSubtotal' => $quote->addon_subtotal()->to_number(),
                'promotionDiscount' => $quote->promotion_discount()->to_number(),
                'total' => $quote->total()->to_number(),
                'totalPayment' => is_numeric($order['totalPayment'] ?? null)
                    ? Hotel_Booking_Money::from($order['totalPayment'])->to_number()
                    : 0.0,
            ],
            // document.md §11: tuyệt đối không được báo addon đã nằm trong Order KiotViet.
            'addonSyncState' => Hotel_Booking_Addon_Repository::STATE_PENDING_CONTRACT,
            'createdAt' => gmdate('c'),
        ];
    }
}
