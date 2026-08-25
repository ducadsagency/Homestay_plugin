<?php
/**
 * POST /hotel-booking/v1/webhook (document.md §7, Task 7).
 *
 * Handler chỉ verify -> dedupe -> lưu -> enqueue -> trả 200 trong dưới 3 giây.
 * Mọi việc nặng đẩy sang worker.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Webhook_Controller extends Hotel_Booking_Rest_Controller {
    private const FRESHNESS_WINDOW = 300;

    public function __construct(private readonly Hotel_Booking_Webhook_Repository $events) {}

    public static function create(): self {
        return new self(Hotel_Booking_Webhook_Repository::make());
    }

    public function register_routes(): void {
        register_rest_route(self::REST_NAMESPACE, '/webhook', [
            'methods' => WP_REST_Server::CREATABLE,
            'permission_callback' => '__return_true',
            'callback' => [$this, 'receive'],
        ]);
    }

    public function receive(WP_REST_Request $request): WP_REST_Response {
        $raw = $request->get_body();
        $timestamp = (string) $request->get_header('x-timestamp');
        $signature = (string) $request->get_header('x-signature');

        $valid = Hotel_Booking_Webhook_Signature::is_valid(
            $raw,
            $timestamp,
            Hotel_Booking_Settings::retailer_code(),
            Hotel_Booking_Settings::webhook_secret(),
            $signature
        );
        if (!$valid || !Hotel_Booking_Webhook_Signature::is_fresh($timestamp, time(), self::FRESHNESS_WINDOW)) {
            // Không nói rõ sai chữ ký hay quá hạn để không hỗ trợ dò tìm.
            return $this->error('WEBHOOK_UNAUTHORIZED', 'Invalid webhook authentication.', 401);
        }

        $event = json_decode($raw, true);
        if (!is_array($event)) {
            return $this->error('VALIDATION_ERROR', 'Invalid webhook payload.', 400);
        }
        $eventType = (string) ($event['eventName'] ?? $event['eventType'] ?? '');
        if (!Hotel_Booking_Webhook_Signature::supports_event($eventType)) {
            return $this->error('VALIDATION_ERROR', 'Unsupported webhook event.', 400);
        }

        $isNew = $this->events->store($event, $raw);
        if ($isNew) {
            $eventId = Hotel_Booking_Webhook_Repository::event_id($event, $eventType, hash('sha256', $raw));
            Hotel_Booking_Scheduler::enqueue_webhook($eventId);
        }
        return $this->ok(['received' => true, 'duplicate' => !$isNew]);
    }
}
