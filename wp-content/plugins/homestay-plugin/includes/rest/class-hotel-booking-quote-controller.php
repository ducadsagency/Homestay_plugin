<?php
/**
 * POST /hotel-booking/v1/quote (document.md §5, Task 4).
 *
 * Response CHỈ chứa phần công khai của quote. Dữ liệu KiotViet thô (bao gồm bảng
 * availability đã đọc lại) không bao giờ được đưa ra ngoài.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Quote_Controller extends Hotel_Booking_Rest_Controller {
    private const RATE_LIMIT = 30;
    private const RATE_WINDOW = 60;

    public function __construct(private readonly Hotel_Booking_Quote_Service $quotes) {}

    public static function create(): self {
        return new self(Hotel_Booking_Quote_Service::create());
    }

    public function register_routes(): void {
        register_rest_route(self::REST_NAMESPACE, '/quote', [
            'methods' => WP_REST_Server::CREATABLE,
            'permission_callback' => '__return_true',
            'callback' => [$this, 'quote'],
        ]);
    }

    public function quote(WP_REST_Request $request): WP_REST_Response {
        return $this->handle(function () use ($request): WP_REST_Response {
            if ($limited = $this->rate_limit('quote', self::RATE_LIMIT, self::RATE_WINDOW)) {
                return $limited;
            }
            $input = $request->get_json_params();
            if (!is_array($input)) {
                throw new InvalidArgumentException('Body phải là JSON hợp lệ.');
            }
            // requireGuest = false: báo giá chưa cần customerName/phone.
            $booking = Hotel_Booking_Booking_Request::from_array($input, false);
            return $this->ok($this->quotes->quote($booking)->to_public_array());
        });
    }
}
