<?php
defined('ABSPATH') || exit;

final class Hotel_Booking_Plugin {
    private static ?self $instance = null;
    public static function instance(): self { return self::$instance ??= new self(); }

    private function __construct() {
        add_action('init', [$this, 'shortcodes']);
        add_action('rest_api_init', [$this, 'routes']);
        add_action('hotel_booking_sync_order', static function ($args): void {
            Hotel_Booking_Sync::sync_order(is_array($args) ? (string) ($args['uuid'] ?? '') : (string) $args);
        });
        add_action('admin_menu', [$this, 'menu']);
        add_action('admin_init', [$this, 'settings']);
        add_action('wp_enqueue_scripts', [$this, 'assets']);
    }

    public static function activate(): void {
        Hotel_Booking_Repository::install();
        update_option('hotel_booking_db_version', HOTEL_BOOKING_DB_VERSION, false);
    }

    public function shortcodes(): void { add_shortcode('hotel_booking_calendar', [$this, 'calendar']); }
    public function assets(): void {
        wp_register_style('hotel-booking', plugins_url('assets/calendar.css', HOTEL_BOOKING_FILE), [], HOTEL_BOOKING_VERSION);
        wp_register_script('hotel-booking', plugins_url('assets/calendar.js', HOTEL_BOOKING_FILE), [], HOTEL_BOOKING_VERSION, true);
    }
    public function calendar(): string {
        wp_enqueue_style('hotel-booking'); wp_enqueue_script('hotel-booking');
        wp_localize_script('hotel-booking', 'HotelBooking', ['api' => esc_url_raw(rest_url('hotel-booking/v1'))]);
        return '<section class="hotel-booking" data-hotel-booking><h2>Lịch đặt phòng</h2><form><label>Chi nhánh <input name="branchId" type="number" required></label><label>Nhận phòng <input name="checkInTime" type="datetime-local" required></label><label>Trả phòng <input name="checkOutTime" type="datetime-local" required></label><label>Hình thức <select name="counterType"><option value="1">Giờ</option><option value="2">Ngày</option><option value="3">Đêm</option></select></label><button>Tìm hạng phòng</button></form><div class="hotel-booking__results" aria-live="polite"></div><aside class="hotel-booking__cart"><strong>Đã chọn: <span>0</span> phòng</strong><button disabled>Đặt phòng</button></aside></section>';
    }

    public function routes(): void {
        $public = ['permission_callback' => '__return_true'];
        register_rest_route('hotel-booking/v1', '/branches', $public + ['methods' => 'GET', 'callback' => [$this, 'branches']]);
        register_rest_route('hotel-booking/v1', '/room-classes', $public + ['methods' => 'GET', 'callback' => [$this, 'room_classes']]);
        register_rest_route('hotel-booking/v1', '/availability', $public + ['methods' => 'GET', 'callback' => [$this, 'availability']]);
        register_rest_route('hotel-booking/v1', '/products', $public + ['methods' => 'GET', 'callback' => [$this, 'products']]);
        register_rest_route('hotel-booking/v1', '/quote', $public + ['methods' => 'POST', 'callback' => [$this, 'quote']]);
        register_rest_route('hotel-booking/v1', '/bookings', $public + ['methods' => 'POST', 'callback' => [$this, 'create_booking']]);
        register_rest_route('hotel-booking/v1', '/bookings/(?P<uuid>[a-f0-9-]{36})', $public + ['methods' => 'GET', 'callback' => [$this, 'booking']]);
        register_rest_route('hotel-booking/v1', '/bookings', $public + ['methods' => 'GET', 'callback' => [$this, 'bookings']]);
        register_rest_route('hotel-booking/v1', '/webhook', $public + ['methods' => 'POST', 'callback' => [$this, 'webhook']]);
    }

    public function branches(): WP_REST_Response {
        try { return $this->ok(['items' => Hotel_Booking_Catalog::branches($this->rows((new Hotel_Booking_Api())->branches()))]); }
        catch (Throwable $error) { return $this->error('KIOTVIET_UNAVAILABLE', 'Không thể tải chi nhánh KiotViet.', 502); }
    }

    public function room_classes(WP_REST_Request $request): WP_REST_Response {
        $branchId = absint($request['branchId']);
        if (!$branchId) return $this->error('VALIDATION_ERROR', 'branchId là bắt buộc.', 400);
        try { return $this->ok(['items' => Hotel_Booking_Catalog::room_classes($this->rows((new Hotel_Booking_Api())->room_classes($branchId, gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s', time() + DAY_IN_SECONDS))))]); }
        catch (Throwable $error) { return $this->error('KIOTVIET_UNAVAILABLE', 'Không thể tải hạng phòng.', 502); }
    }

    public function availability(WP_REST_Request $request): WP_REST_Response {
        $branchId = absint($request['branchId']); $start = sanitize_text_field((string) $request['checkInTime']); $end = sanitize_text_field((string) $request['checkOutTime']);
        if (!$branchId || !in_array((int) $request['counterType'], [1, 2, 3], true) || strtotime($start) === false || strtotime($end) === false || strtotime($start) >= strtotime($end)) return $this->error('VALIDATION_ERROR', 'Thông tin availability không hợp lệ.', 400);
        try { return $this->ok(['items' => Hotel_Booking_Catalog::availability($this->rows((new Hotel_Booking_Api())->room_classes($branchId, $start, $end)))]); }
        catch (Throwable $error) { return $this->error('KIOTVIET_UNAVAILABLE', 'Không thể tải availability KiotViet.', 502); }
    }

    public function products(WP_REST_Request $request): WP_REST_Response {
        $branchId = absint($request['branchId']); if (!$branchId) return $this->error('VALIDATION_ERROR', 'branchId là bắt buộc.', 400);
        $filters = ['productTypes' => array_values(array_intersect(array_map('absint', (array) $request->get_param('productTypes')), [2, 3]))];
        if ($request->get_param('categoryId')) $filters['categoryId'] = absint($request->get_param('categoryId'));
        if ($request->get_param('search')) $filters['Name'] = sanitize_text_field((string) $request->get_param('search'));
        try { return $this->ok(['items' => Hotel_Booking_Catalog::products($this->rows((new Hotel_Booking_Api())->products($branchId, $filters)))]); }
        catch (Throwable $error) { return $this->error('KIOTVIET_UNAVAILABLE', 'Không thể tải sản phẩm KiotViet.', 502); }
    }

    public function quote(WP_REST_Request $request): WP_REST_Response {
        try { return $this->ok($this->quote_request($request->get_json_params())); }
        catch (InvalidArgumentException $error) { return $this->error('VALIDATION_ERROR', $error->getMessage(), 422); }
        catch (Throwable $error) { return $this->error('KIOTVIET_UNAVAILABLE', 'Không thể báo giá tại thời điểm này.', 502); }
    }

    public function create_booking(WP_REST_Request $request): WP_REST_Response {
        $input = $request->get_json_params();
        if (!is_array($input)) return $this->error('VALIDATION_ERROR', 'Dữ liệu đặt phòng không hợp lệ.', 422);
        $key = trim((string) $request->get_header('Idempotency-Key'));
        if ($key === '') return $this->error('IDEMPOTENCY_KEY_REQUIRED', 'Idempotency-Key là bắt buộc.', 400);
        $repo = new Hotel_Booking_Repository($GLOBALS['wpdb']);
        $claim = $repo->claim_intent($key, Hotel_Booking_Repository::request_hash($input));
        if ($claim['state'] === 'conflict') return $this->error('IDEMPOTENCY_CONFLICT', 'Idempotency-Key đã dùng với nội dung khác.', 409);
        if ($claim['state'] === 'processing') return $this->error('IDEMPOTENCY_IN_PROGRESS', 'Booking đang được xử lý.', 409);
        if ($claim['state'] === 'replay') return $this->ok((array) $claim['response']);
        try {
            $booking = Hotel_Booking_Booking_Request::from_array($input);
            $quote = $this->quote_booking($booking);
            $guest = $booking->guest(); if ($booking->payment() !== null) $guest['payment'] = $booking->payment();
            if (isset($guest['payment']) && $guest['payment']['amount'] > $quote['total']) throw new InvalidArgumentException('Số tiền thanh toán vượt tổng tiền booking.');
            $order = (new Hotel_Booking_Api())->create_order(Hotel_Booking_Order_Builder::build($booking->cart(), $guest, $quote['roomIndex']));
            $orderData = is_array($order['data'] ?? null) ? $order['data'] : $order;
            if (!is_array($orderData) || empty($orderData['uuid'])) throw new RuntimeException('KiotViet không trả về Order hợp lệ.');
            $repo->upsert_order($orderData);
            $repo->save_addons((string) $orderData['uuid'], $quote['addonLines']);
            $response = ['order' => ['uuid' => (string) $orderData['uuid'], 'code' => (string) ($orderData['code'] ?? ''), 'status' => (int) ($orderData['status'] ?? 0)], 'pricing' => ['roomSubtotal' => $quote['roomSubtotal'], 'addonSubtotal' => $quote['addonSubtotal'], 'promotionDiscount' => $quote['promotionDiscount'], 'total' => $quote['total'], 'totalPayment' => (float) ($orderData['totalPayment'] ?? 0)], 'addonSyncState' => 'pending_contract', 'createdAt' => gmdate('c')];
            $repo->complete_intent($key, (string) $orderData['uuid'], $response);
            return new WP_REST_Response(['data' => $response], 201);
        } catch (InvalidArgumentException $error) { $repo->fail_intent($key); return $this->error('VALIDATION_ERROR', $error->getMessage(), 422); }
        catch (Throwable $error) { $repo->mark_intent_unknown($key); return $this->error('KIOTVIET_UNAVAILABLE', 'Không thể xác nhận kết quả tạo Order với KiotViet. Vui lòng kiểm tra lại bằng mã Idempotency-Key.', 502); }
    }

    public function booking(WP_REST_Request $request): WP_REST_Response {
        $order = (new Hotel_Booking_Repository($GLOBALS['wpdb']))->find_order((string) $request['uuid']);
        return $order === null ? $this->error('NOT_FOUND', 'Không tìm thấy booking.', 404) : $this->ok(['booking' => $this->order_dto($order)]);
    }

    public function bookings(WP_REST_Request $request): WP_REST_Response {
        $page = max(1, absint($request->get_param('page')) ?: 1); $pageSize = min(50, max(1, absint($request->get_param('pageSize')) ?: 20));
        $items = (new Hotel_Booking_Repository($GLOBALS['wpdb']))->list_orders(['branchId' => absint($request->get_param('branchId')), 'status' => $request->get_param('status')], $page, $pageSize);
        return $this->ok(['items' => array_map([$this, 'order_dto'], $items), 'pagination' => ['page' => $page, 'pageSize' => $pageSize]]);
    }

    public function webhook(WP_REST_Request $request): WP_REST_Response {
        $raw = $request->get_body(); $settings = get_option('hotel_booking_webhook', []); $timestamp = (string) $request->get_header('x-timestamp');
        if (!Hotel_Booking_Webhook::is_valid($raw, $timestamp, (string) ($settings['retailerCode'] ?? ''), (string) ($settings['secretKey'] ?? ''), (string) $request->get_header('x-signature')) || !Hotel_Booking_Webhook::is_fresh($timestamp, time(), 300)) return $this->error('WEBHOOK_UNAUTHORIZED', 'Invalid webhook authentication.', 401);
        $event = json_decode($raw, true);
        if (!is_array($event) || empty($event['requestId']) || !Hotel_Booking_Webhook::supports_event((string) ($event['eventName'] ?? ''))) return $this->error('VALIDATION_ERROR', 'Invalid webhook event.', 400);
        $new = (new Hotel_Booking_Repository($GLOBALS['wpdb']))->store_webhook($event, $raw);
        if ($new) Hotel_Booking_Sync::enqueue((string) (($event['data']['uuid'] ?? '')));
        return $this->ok(['received' => true]);
    }

    public function menu(): void { add_menu_page('Homestay Plugin', 'Homestay Plugin', 'manage_options', 'hotel-booking', [$this, 'settings_page'], 'dashicons-calendar-alt'); }
    public function settings(): void {
        register_setting('hotel_booking', 'hotel_booking_public_api_key', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('hotel_booking', 'hotel_booking_webhook', ['sanitize_callback' => static fn($v) => ['retailerCode' => sanitize_text_field($v['retailerCode'] ?? ''), 'secretKey' => sanitize_text_field($v['secretKey'] ?? '')]]);
    }
    public function settings_page(): void { if (!current_user_can('manage_options')) return; $w = get_option('hotel_booking_webhook', []); ?><div class="wrap"><h1>Homestay Plugin</h1><form method="post" action="options.php"><?php settings_fields('hotel_booking'); ?><p><label>PublicApiKey <input name="hotel_booking_public_api_key" type="password" value="<?php echo esc_attr(get_option('hotel_booking_public_api_key', '')); ?>"></label></p><p><label>Retailer code <input name="hotel_booking_webhook[retailerCode]" value="<?php echo esc_attr($w['retailerCode'] ?? ''); ?>"></label></p><p><label>Webhook secretKey <input name="hotel_booking_webhook[secretKey]" type="password" value="<?php echo esc_attr($w['secretKey'] ?? ''); ?>"></label></p><p><?php echo esc_html(rest_url('hotel-booking/v1/webhook')); ?></p><?php submit_button(); ?></form></div><?php }

    private function quote_request(mixed $input): array { if (!is_array($input)) throw new InvalidArgumentException('Dữ liệu báo giá không hợp lệ.'); return $this->quote_booking(Hotel_Booking_Booking_Request::from_array($input, false)); }
    private function quote_booking(Hotel_Booking_Booking_Request $booking): array {
        $selection = $booking->cart()->to_kiotviet_selection(); $api = new Hotel_Booking_Api();
        $rooms = $this->index($this->rows($api->room_classes($selection['branchId'], $selection['checkInTime'], $selection['checkOutTime'])), 'id');
        $products = $this->index($this->rows($api->products($selection['branchId'], ['productTypes' => [2, 3], 'IsActive' => true])), 'productId');
        $products = $this->apply_pricebook($products, $this->rows($api->pricebook(['includePriceBookBranch' => true])), $selection['branchId']);
        $quote = Hotel_Booking_Quote_Service::quote($selection['roomClasses'], $booking->addons(), $rooms, $products);
        $quote['roomIndex'] = $rooms; return $quote;
    }
    private function rows(array $response): array { $rows = $response['data'] ?? ($response['result']['data'] ?? []); return is_array($rows) ? $rows : []; }
    private function index(array $rows, string $field): array { $out = []; foreach ($rows as $row) if (is_array($row) && isset($row[$field])) $out[(int) $row[$field]] = $row; return $out; }
    private function apply_pricebook(array $products, array $pricebooks, int $branchId): array {
        foreach ($pricebooks as $pricebook) {
            if (!is_array($pricebook) || empty($pricebook['isActive'])) continue;
            $branches = $pricebook['priceBookBranches'] ?? [];
            $applies = !empty($pricebook['isGlobal']) || !$branches;
            foreach ($branches as $branch) if (is_array($branch) && (int) ($branch['branchId'] ?? 0) === $branchId) $applies = true;
            if (!$applies) continue;
            foreach (($pricebook['priceBookDetails'] ?? []) as $detail) {
                $productId = (int) ($detail['productId'] ?? 0);
                if ($productId > 0 && isset($products[$productId]) && isset($detail['price']) && is_numeric($detail['price'])) $products[$productId]['basePrice'] = (float) $detail['price'];
            }
            break;
        }
        return $products;
    }
    private function order_dto(array $order): array { return ['uuid' => (string) ($order['uuid'] ?? ''), 'code' => (string) ($order['code'] ?? ''), 'branchId' => (int) ($order['branchId'] ?? 0), 'status' => (int) ($order['status'] ?? 0), 'purchaseDate' => $order['purchaseDate'] ?? null, 'createdDate' => $order['createdDate'] ?? null, 'modifiedDate' => $order['modifiedDate'] ?? null, 'total' => (float) ($order['total'] ?? 0), 'totalPayment' => (float) ($order['totalPayment'] ?? 0), 'discount' => (float) ($order['discount'] ?? 0), 'orderDetails' => is_array($order['orderDetails'] ?? null) ? $order['orderDetails'] : []]; }
    private function ok(array $data): WP_REST_Response { return new WP_REST_Response(['data' => $data], 200); }
    private function error(string $code, string $message, int $status): WP_REST_Response { return new WP_REST_Response(['error' => ['code' => $code, 'message' => $message], 'message' => $message], $status); }
}
