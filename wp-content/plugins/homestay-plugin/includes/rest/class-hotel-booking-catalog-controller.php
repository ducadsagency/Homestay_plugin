<?php
/**
 * 4 route GET catalog (document.md §5, Task 3).
 *
 * Toàn bộ query đều đi qua args schema với validate_callback/sanitize_callback, và
 * response chỉ chứa field trong whitelist của DTO.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Catalog_Controller extends Hotel_Booking_Rest_Controller {
    private const RATE_LIMIT = 120;
    private const RATE_WINDOW = 60;

    public function __construct(
        private readonly Hotel_Booking_Catalog_Source $catalog,
        private readonly Hotel_Booking_Promotion_Engine $promotions
    ) {}

    public static function create(): self {
        return new self(Hotel_Booking_Catalog_Gateway::create(), new Hotel_Booking_Promotion_Engine());
    }

    public function register_routes(): void {
        $public = ['permission_callback' => '__return_true', 'methods' => WP_REST_Server::READABLE];

        register_rest_route(self::REST_NAMESPACE, '/branches', $public + [
            'callback' => [$this, 'branches'],
        ]);

        register_rest_route(self::REST_NAMESPACE, '/room-classes', $public + [
            'callback' => [$this, 'room_classes'],
            'args' => ['branchId' => self::arg_branch_id()],
        ]);

        register_rest_route(self::REST_NAMESPACE, '/availability', $public + [
            'callback' => [$this, 'availability'],
            'args' => [
                'branchId' => self::arg_branch_id(),
                'counterType' => [
                    'required' => true,
                    'type' => 'integer',
                    'sanitize_callback' => 'absint',
                    // Tạo booking chỉ dùng 1/2/3; giá trị 4 là read-only từ mirror.
                    'validate_callback' => static fn($value): bool => in_array((int) $value, [1, 2, 3], true),
                ],
                'checkInTime' => self::arg_datetime(),
                'checkOutTime' => self::arg_datetime(),
            ],
        ]);

        register_rest_route(self::REST_NAMESPACE, '/products', $public + [
            'callback' => [$this, 'products'],
            'args' => [
                'branchId' => self::arg_branch_id(),
                'productTypes' => [
                    'required' => false,
                    'sanitize_callback' => static fn($value): array => array_values(array_intersect(
                        array_map('absint', is_array($value) ? $value : explode(',', (string) $value)),
                        [2, 3]
                    )),
                ],
                'categoryId' => ['required' => false, 'type' => 'integer', 'sanitize_callback' => 'absint'],
                'search' => ['required' => false, 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field'],
            ],
        ]);
    }

    public function branches(): WP_REST_Response {
        return $this->handle(function (): WP_REST_Response {
            if ($limited = $this->rate_limit('catalog', self::RATE_LIMIT, self::RATE_WINDOW)) {
                return $limited;
            }
            return $this->ok(['items' => Hotel_Booking_Catalog_Dto::branches($this->catalog->branches())]);
        });
    }

    public function room_classes(WP_REST_Request $request): WP_REST_Response {
        return $this->handle(function () use ($request): WP_REST_Response {
            if ($limited = $this->rate_limit('catalog', self::RATE_LIMIT, self::RATE_WINDOW)) {
                return $limited;
            }
            $branchId = (int) $request->get_param('branchId');
            return $this->ok(['items' => Hotel_Booking_Catalog_Dto::room_classes($this->catalog->room_classes($branchId))]);
        });
    }

    public function availability(WP_REST_Request $request): WP_REST_Response {
        return $this->handle(function () use ($request): WP_REST_Response {
            if ($limited = $this->rate_limit('catalog', self::RATE_LIMIT, self::RATE_WINDOW)) {
                return $limited;
            }
            $branchId = (int) $request->get_param('branchId');
            $checkInTime = Hotel_Booking_DateTime::parse((string) $request->get_param('checkInTime'));
            $checkOutTime = Hotel_Booking_DateTime::parse((string) $request->get_param('checkOutTime'));
            if ($checkOutTime <= $checkInTime) {
                throw new InvalidArgumentException('checkOutTime phải sau checkInTime.');
            }

            $rows = $this->catalog->availability($branchId, $checkInTime, $checkOutTime);
            $roomClassIds = array_values(array_filter(array_map(
                static fn(array $row): int => isset($row['id']) ? (int) $row['id'] : 0,
                $rows
            )));
            $promotions = $this->promotions->for_room_classes($roomClassIds);

            $counterType = (int) $request->get_param('counterType');
            return $this->ok(['items' => Hotel_Booking_Catalog_Dto::availability($rows, $promotions, $counterType)]);
        });
    }

    public function products(WP_REST_Request $request): WP_REST_Response {
        return $this->handle(function () use ($request): WP_REST_Response {
            if ($limited = $this->rate_limit('catalog', self::RATE_LIMIT, self::RATE_WINDOW)) {
                return $limited;
            }
            $branchId = (int) $request->get_param('branchId');
            $filters = [];
            if ($request->get_param('categoryId')) {
                $filters['categoryId'] = (int) $request->get_param('categoryId');
            }
            if ($request->get_param('search')) {
                $filters['Name'] = (string) $request->get_param('search');
            }

            // Lọc loại hàng hóa phải do KiotViet làm: tài liệu mục 4 có tham số
            // `productTypes` cho request nhưng response KHÔNG chứa field `productType`.
            // Nếu lọc phía plugin thì mọi bản ghi đều bị loại nhầm.
            $types = $request->get_param('productTypes');
            $filters['productTypes'] = is_array($types) && $types !== [] ? $types : [2, 3];

            $rows = $this->catalog->products($branchId, $filters);
            $items = Hotel_Booking_Catalog_Dto::products($rows, $this->catalog->pricebook($branchId));
            return $this->ok(['items' => $items]);
        });
    }
}
