<?php
/**
 * Route booking: tạo, xem chi tiết, danh sách (document.md §5, Task 5 và Task 6).
 *
 * Idempotency-Key là BẮT BUỘC khi tạo booking. Thiếu key -> 400; cùng key khác body ->
 * 409; cùng key/body đã thành công -> phát lại response cũ, không gọi KiotViet lần hai.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Booking_Controller extends Hotel_Booking_Rest_Controller {
    private const CREATE_LIMIT = 10;
    private const CREATE_WINDOW = 300;
    private const READ_LIMIT = 60;
    private const READ_WINDOW = 60;
    private const MAX_PAGE_SIZE = 50;

    public function __construct(
        private readonly Hotel_Booking_Booking_Service $bookings,
        private readonly Hotel_Booking_Intent_Repository $intents,
        private readonly Hotel_Booking_Order_Repository $orders,
        private readonly Hotel_Booking_Addon_Repository $addons
    ) {}

    public static function create(): self {
        return new self(
            Hotel_Booking_Booking_Service::create(),
            Hotel_Booking_Intent_Repository::make(),
            Hotel_Booking_Order_Repository::make(),
            Hotel_Booking_Addon_Repository::make()
        );
    }

    public function register_routes(): void {
        register_rest_route(self::REST_NAMESPACE, '/bookings', [
            [
                'methods' => WP_REST_Server::CREATABLE,
                'permission_callback' => '__return_true',
                'callback' => [$this, 'create_booking'],
            ],
            [
                'methods' => WP_REST_Server::READABLE,
                // KHÔNG public: xem giải thích ở can_list_bookings().
                'permission_callback' => [$this, 'can_list_bookings'],
                'callback' => [$this, 'list_bookings'],
                'args' => [
                    'branchId' => self::arg_branch_id(false),
                    'status' => [
                        'required' => false,
                        'type' => 'integer',
                        'sanitize_callback' => 'absint',
                        'validate_callback' => static fn($value): bool => in_array((int) $value, [1, 2, 3, 4], true),
                    ],
                    'createdFrom' => self::arg_datetime(false),
                    'createdTo' => self::arg_datetime(false),
                    'cursor' => ['required' => false, 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field'],
                    'pageSize' => ['required' => false, 'type' => 'integer', 'sanitize_callback' => 'absint'],
                ],
            ],
        ]);

        // Chỉ nhận đúng định dạng GUID. Mẫu cũ [A-Za-z0-9-]{8,64} cho phép cả mã ngắn 8
        // ký tự — tức là có thể dò được, trong khi cả cơ chế bảo vệ của route này nằm ở
        // chỗ uuid không đoán nổi.
        register_rest_route(self::REST_NAMESPACE, '/bookings/(?P<uuid>[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12})', [
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => '__return_true',
            'callback' => [$this, 'get_booking'],
        ]);
    }

    /**
     * Quyền gọi GET /bookings (danh sách).
     *
     * Route này trả về TOÀN BỘ booking của khách sạn: uuid, mã đặt phòng, thời gian lưu
     * trú, tổng tiền và công suất phòng. Để public thì bất kỳ ai cũng liệt kê được doanh
     * thu và tình trạng lấp phòng, đồng thời thu sẵn uuid để tra tiếp sang route chi tiết.
     * Đây là dữ liệu vận hành, không phải dữ liệu khách hàng tự xem.
     *
     * Khách hàng xem booking của chính mình qua GET /bookings/{uuid} — uuid là GUID do
     * KiotViet cấp, trả về đúng một lần khi tạo booking, nên đóng vai trò capability
     * token cho riêng người đặt.
     *
     * Site cần hành vi khác (ví dụ frontend vận hành dùng application password với
     * capability riêng) thì lọc lại quyết định này.
     */
    public function can_list_bookings(): bool {
        /**
         * @param bool $allowed Mặc định chỉ cho người có quyền quản trị.
         */
        return (bool) apply_filters('hotel_booking_can_list_bookings', current_user_can('manage_options'));
    }

    public function create_booking(WP_REST_Request $request): WP_REST_Response {
        $input = $request->get_json_params();
        if (!is_array($input)) {
            return $this->error('VALIDATION_ERROR', 'Body phải là JSON hợp lệ.', 400);
        }
        $key = trim((string) $request->get_header('Idempotency-Key'));
        if ($key === '') {
            return $this->error('IDEMPOTENCY_KEY_REQUIRED', 'Idempotency-Key là bắt buộc.', 400);
        }
        if ($limited = $this->rate_limit('booking', self::CREATE_LIMIT, self::CREATE_WINDOW, (string) ($input['phone'] ?? ''))) {
            return $limited;
        }

        try {
            $claim = $this->intents->claim($key, Hotel_Booking_Intent_Repository::request_hash($input));
        } catch (InvalidArgumentException $error) {
            return $this->error('VALIDATION_ERROR', $error->getMessage(), 400);
        }

        switch ($claim['state']) {
            case 'conflict':
                return $this->error('IDEMPOTENCY_CONFLICT', 'Idempotency-Key đã được dùng với nội dung khác.', 409);
            case Hotel_Booking_Intent_Repository::STATE_PROCESSING:
                return $this->error('IDEMPOTENCY_IN_PROGRESS', 'Booking đang được xử lý, vui lòng thử lại sau.', 409);
            case Hotel_Booking_Intent_Repository::STATE_UNKNOWN:
                // Đã gửi sang KiotViet nhưng chưa xác định được kết quả. Reconciler sẽ chốt.
                Hotel_Booking_Scheduler::enqueue_reconcile($key);
                return $this->error(
                    'IDEMPOTENCY_UNRESOLVED',
                    'Đang xác minh lại kết quả với KiotViet, vui lòng thử lại sau ít phút.',
                    409,
                    ['retryAfter' => 60]
                );
            case 'replay':
                $response = $claim['response'] ?? null;
                if (is_array($response)) {
                    return $this->ok($response, 201);
                }
                return $this->error('IDEMPOTENCY_IN_PROGRESS', 'Booking đang được xử lý, vui lòng thử lại sau.', 409);
        }

        return $this->create_with_intent($key, $input);
    }

    /**
     * Thông tin tối thiểu để reconciler dò lại nếu mất kết nối giữa chừng.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    private static function reconcile_hint(array $input): array {
        return [
            'branchId' => isset($input['branchId']) ? (int) $input['branchId'] : 0,
            'checkInTime' => is_scalar($input['checkInTime'] ?? null) ? (string) $input['checkInTime'] : '',
        ];
    }

    /**
     * @param array<string,mixed> $input
     */
    private function create_with_intent(string $key, array $input): WP_REST_Response {
        try {
            $response = $this->bookings->create_booking($input);
            $this->intents->succeed($key, (string) $response['order']['uuid'], $response);
            return $this->ok($response, 201);
        } catch (Hotel_Booking_Conflict_Exception $conflict) {
            // Chưa gửi gì sang KiotViet nên intent được phép thử lại với cùng key.
            $this->intents->fail($key, $conflict->getMessage());
            return $this->error('BOOKING_CONFLICT', $conflict->getMessage(), 409, ['conflicts' => $conflict->conflicts()]);
        } catch (InvalidArgumentException $invalid) {
            $this->intents->fail($key, $invalid->getMessage());
            return $this->error('VALIDATION_ERROR', $invalid->getMessage(), 400);
        } catch (Hotel_Booking_Api_Exception $api) {
            return $this->handle_api_failure($key, $api, self::reconcile_hint($input));
        } catch (Throwable $error) {
            Hotel_Booking_Logger::error('Tạo booking thất bại: ' . $error->getMessage());
            $this->intents->mark_unknown($key, $error->getMessage(), self::reconcile_hint($input));
            Hotel_Booking_Scheduler::enqueue_reconcile($key);
            return $this->error('INTERNAL_ERROR', 'Đã có lỗi xảy ra khi tạo booking.', 500);
        }
    }

    /**
     * Phân biệt "chắc chắn chưa tạo Order" với "không biết đã tạo hay chưa".
     *
     * Lỗi 4xx xác định (400/401/403/404/422) nghĩa là KiotViet từ chối request, Order
     * chắc chắn chưa tồn tại -> cho retry cùng key. Timeout/5xx/429 thì không thể kết
     * luận -> đánh dấu `unknown` và để reconciler dò lại, tuyệt đối không retry mù.
     */
    private function handle_api_failure(string $key, Hotel_Booking_Api_Exception $api, array $hint = []): WP_REST_Response {
        $status = $api->http_status();
        $definitive = $status >= 400 && $status < 500 && !in_array($status, [408, 425, 429], true);
        Hotel_Booking_Logger::error('KiotViet từ chối tạo Order (HTTP ' . $status . '): ' . $api->getMessage());

        if ($definitive) {
            $this->intents->fail($key, $api->getMessage());
            return $this->error('KIOTVIET_REJECTED', 'KiotViet từ chối yêu cầu đặt phòng.', 422);
        }
        $this->intents->mark_unknown($key, $api->getMessage(), $hint);
        Hotel_Booking_Scheduler::enqueue_reconcile($key);
        return $this->error(
            'KIOTVIET_UNAVAILABLE',
            'Không xác nhận được kết quả với KiotViet. Vui lòng thử lại với cùng Idempotency-Key.',
            502,
            ['retryAfter' => 60]
        );
    }

    public function get_booking(WP_REST_Request $request): WP_REST_Response {
        return $this->handle(function () use ($request): WP_REST_Response {
            if ($limited = $this->rate_limit('booking_read', self::READ_LIMIT, self::READ_WINDOW)) {
                return $limited;
            }
            $uuid = (string) $request->get_param('uuid');
            $order = $this->orders->find($uuid);
            if ($order === null) {
                return $this->error('NOT_FOUND', 'Không tìm thấy booking.', 404);
            }
            return $this->ok(['booking' => Hotel_Booking_Order_Dto::detail($order, $this->addons->for_order($uuid))]);
        });
    }

    public function list_bookings(WP_REST_Request $request): WP_REST_Response {
        return $this->handle(function () use ($request): WP_REST_Response {
            if ($limited = $this->rate_limit('booking_read', self::READ_LIMIT, self::READ_WINDOW)) {
                return $limited;
            }
            $pageSize = (int) $request->get_param('pageSize');
            $pageSize = $pageSize > 0 ? min(self::MAX_PAGE_SIZE, $pageSize) : 20;

            $result = $this->orders->paginate([
                'branchId' => $request->get_param('branchId') ? (int) $request->get_param('branchId') : null,
                'status' => $request->get_param('status') !== null ? (int) $request->get_param('status') : null,
                'createdFrom' => self::storage_date($request->get_param('createdFrom')),
                'createdTo' => self::storage_date($request->get_param('createdTo')),
                'cursor' => $request->get_param('cursor'),
            ], $pageSize);

            return $this->ok([
                'items' => array_map([Hotel_Booking_Order_Dto::class, 'summary'], $result['items']),
                'pagination' => ['pageSize' => $pageSize, 'nextCursor' => $result['nextCursor']],
            ]);
        });
    }

    private static function storage_date(mixed $value): ?string {
        return is_string($value) && $value !== '' ? Hotel_Booking_DateTime::for_storage($value) : null;
    }
}
