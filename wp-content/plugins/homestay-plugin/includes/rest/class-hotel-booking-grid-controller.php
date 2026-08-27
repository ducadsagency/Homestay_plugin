<?php
/**
 * Route đọc bảng lịch đặt phòng: GET /grid.
 *
 * Giao diện lịch nhận payload lần đầu ngay trong HTML (shortcode render sẵn), route này
 * dùng cho các lần đổi chi nhánh / đổi khoảng ngày sau đó, và cho frontend độc lập.
 *
 * Chỉ parse/validate rồi gọi domain, đúng luật của Hotel_Booking_Rest_Controller.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Grid_Controller extends Hotel_Booking_Rest_Controller {
    private const RATE_LIMIT = 120;
    private const RATE_WINDOW = 60;

    public function __construct(private readonly Hotel_Booking_Grid_Provider $provider) {}

    public static function create(): self {
        return new self(new Hotel_Booking_Grid_Provider());
    }

    public function register_routes(): void {
        register_rest_route(self::REST_NAMESPACE, '/grid', [
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => '__return_true',
            'callback' => [$this, 'grid'],
            'args' => [
                'branchId' => [
                    'required' => false,
                    'type' => 'string',
                    'sanitize_callback' => static fn($value): string => substr(
                        (string) preg_replace('/[^A-Za-z0-9_.:-]/', '', (string) $value),
                        0,
                        64
                    ),
                ],
                'from' => [
                    'required' => false,
                    'type' => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                    'validate_callback' => static fn($value): bool => (string) $value === ''
                        || preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $value) === 1,
                ],
                'days' => [
                    'required' => false,
                    'type' => 'integer',
                    'sanitize_callback' => 'absint',
                    // Ngưỡng lấy thẳng từ provider để hai nơi không thể lệch nhau.
                    'validate_callback' => static fn($value): bool => is_numeric($value)
                        && (int) $value >= 1
                        && (int) $value <= Hotel_Booking_Grid_Provider::MAX_DAYS,
                ],
                'preview' => [
                    'required' => false,
                    'type' => 'integer',
                    'sanitize_callback' => 'absint',
                    'validate_callback' => static fn($value): bool => in_array((int) $value, [0, 1], true),
                ],
                'previewRooms' => ['required' => false, 'type' => 'integer', 'sanitize_callback' => 'absint'],
                'previewSlots' => ['required' => false, 'type' => 'integer', 'sanitize_callback' => 'absint'],
                'previewSeed' => ['required' => false, 'type' => 'integer', 'sanitize_callback' => 'absint'],
            ],
        ]);
    }

    public function grid(WP_REST_Request $request): WP_REST_Response {
        return $this->handle(function () use ($request): WP_REST_Response {
            // Bucket riêng, không dùng chung 'catalog'. Một trang có cả shortcode demo
            // lẫn bảng lịch sẽ tiêu hai luồng request khác nhau; gộp chung hạn mức khiến
            // luồng này làm luồng kia bị 429 dù bản thân nó chưa vượt ngưỡng nào.
            if ($limited = $this->rate_limit('grid', self::RATE_LIMIT, self::RATE_WINDOW)) {
                return $limited;
            }

            // Shortcode gắn nguồn xem thử lúc render rồi gỡ ngay. Không truyền cờ này
            // xuống thì lần đổi chi nhánh sau đó trả về schema rỗng và bảng tự ẩn.
            $preview = (int) $request->get_param('preview') === 1;
            if ($preview) {
                // Khoá có giá trị 0 bị loại hẳn khỏi mảng thay vì truyền 0 xuống, để
                // attach() tự áp mặc định của nó (rooms=4, slots=3, seed=1) — nếu không,
                // gọi /grid?preview=1 mà thiếu previewRooms sẽ bị kẹp còn 1 phòng thay vì
                // 4, vì (int) null là 0 chứ không phải "không truyền gì".
                $options = [
                    'rooms' => (int) $request->get_param('previewRooms'),
                    'slots' => (int) $request->get_param('previewSlots'),
                    'seed' => (int) $request->get_param('previewSeed'),
                ];
                Hotel_Booking_Grid_Preview_Source::attach(array_filter($options));
            }
            try {
                return $this->ok($this->provider->schema([
                    'branchId' => (string) $request->get_param('branchId'),
                    'from' => (string) $request->get_param('from'),
                    'days' => (int) $request->get_param('days'),
                ]));
            } finally {
                if ($preview) {
                    Hotel_Booking_Grid_Preview_Source::detach();
                }
            }
        });
    }
}
