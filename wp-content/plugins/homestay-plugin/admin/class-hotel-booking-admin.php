<?php
/**
 * Khung quản trị: đăng ký menu, cấu hình và tài nguyên tĩnh.
 *
 * PHẠM VI (docs/phases/README.md): các trang này chỉ ĐỌC dữ liệu mirror và chạy thao tác
 * đồng bộ. KHÔNG có chức năng sửa hay huỷ booking, vì tài liệu KiotViet không công bố
 * endpoint tương ứng (document.md §1, §11) và Task 7 ghi rõ "không tạo CRUD booking".
 *
 * NGOẠI LỆ: Hotel_Booking_Catalog_Page (menu "Cơ sở & Phòng") GHI đầy đủ vào nhóm bảng
 * hotel_site_* — danh mục của website, không phải dữ liệu gương KiotViet. Đừng đọc câu
 * "chỉ ĐỌC" ở trên rồi bỏ qua màn đó khi rà quyền ghi/nonce. Xem docblock của lớp ấy.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Admin {
    public const PAGE = 'hotel-booking';
    public const PAGE_OPERATIONS = 'hotel-booking-operations';
    public const PAGE_CATALOG = 'hotel-booking-catalog';
    public const PAGE_SETTINGS = 'hotel-booking-settings';
    public const GROUP = 'hotel_booking';
    public const CAPABILITY = 'manage_options';

    private static ?self $instance = null;

    public static function instance(): self {
        return self::$instance ??= new self();
    }

    public function register(): void {
        add_action('admin_menu', [$this, 'menu']);
        add_action('admin_init', [$this, 'settings']);
        add_action('admin_enqueue_scripts', [$this, 'assets']);
        Hotel_Booking_Bookings_Page::instance()->register();
        Hotel_Booking_Operations_Page::instance()->register();
        Hotel_Booking_Catalog_Page::instance()->register();
    }

    public function menu(): void {
        add_menu_page(
            __('Homestay Plugin', 'homestay-plugin'),
            __('Homestay', 'homestay-plugin'),
            self::CAPABILITY,
            self::PAGE,
            [Hotel_Booking_Bookings_Page::instance(), 'render'],
            'dashicons-admin-multisite',
            56
        );
        add_submenu_page(
            self::PAGE,
            __('Đặt phòng', 'homestay-plugin'),
            __('Đặt phòng', 'homestay-plugin'),
            self::CAPABILITY,
            self::PAGE,
            [Hotel_Booking_Bookings_Page::instance(), 'render']
        );
        add_submenu_page(
            self::PAGE,
            __('Vận hành', 'homestay-plugin'),
            __('Vận hành', 'homestay-plugin'),
            self::CAPABILITY,
            self::PAGE_OPERATIONS,
            [Hotel_Booking_Operations_Page::instance(), 'render']
        );
        add_submenu_page(
            self::PAGE,
            __('Cơ sở & Phòng', 'homestay-plugin'),
            __('Cơ sở & Phòng', 'homestay-plugin'),
            self::CAPABILITY,
            self::PAGE_CATALOG,
            [Hotel_Booking_Catalog_Page::instance(), 'render']
        );
        add_submenu_page(
            self::PAGE,
            __('Cấu hình', 'homestay-plugin'),
            __('Cấu hình', 'homestay-plugin'),
            self::CAPABILITY,
            self::PAGE_SETTINGS,
            [$this, 'render_settings']
        );
    }

    /** Chỉ nạp CSS trên đúng các trang của plugin, không làm nặng phần còn lại của admin. */
    public function assets(string $hook): void {
        if (!str_contains($hook, self::PAGE)) {
            return;
        }
        wp_enqueue_style(
            'hotel-booking-admin',
            plugins_url('assets/admin.css', HOTEL_BOOKING_FILE),
            [],
            HOTEL_BOOKING_VERSION
        );
    }

    public function settings(): void {
        register_setting(self::GROUP, Hotel_Booking_Settings::OPTION_API_KEY, [
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default' => '',
        ]);
        register_setting(self::GROUP, Hotel_Booking_Settings::OPTION_WEBHOOK, [
            'type' => 'array',
            'sanitize_callback' => static fn($value): array => [
                'retailerCode' => sanitize_text_field((string) ($value['retailerCode'] ?? '')),
                'secretKey' => sanitize_text_field((string) ($value['secretKey'] ?? '')),
            ],
            'default' => [],
        ]);
        register_setting(self::GROUP, Hotel_Booking_Settings::OPTION_CORS, [
            'type' => 'string',
            'sanitize_callback' => [self::class, 'sanitize_origins'],
            'default' => '',
        ]);
        register_setting(self::GROUP, Hotel_Booking_Settings::OPTION_TIMEZONE, [
            'type' => 'string',
            'sanitize_callback' => [self::class, 'sanitize_timezone'],
            'default' => '',
        ]);
    }

    /** Chỉ giữ origin đúng dạng scheme://host[:port]. */
    public static function sanitize_origins(mixed $value): string {
        $parts = preg_split('/[\s,]+/', (string) $value) ?: [];
        $valid = [];
        foreach ($parts as $part) {
            $origin = rtrim(trim($part), '/');
            if ($origin === '') {
                continue;
            }
            $parsed = wp_parse_url($origin);
            if (!empty($parsed['scheme']) && !empty($parsed['host']) && empty($parsed['path'])) {
                $valid[] = $origin;
            }
        }
        return implode("\n", array_unique($valid));
    }

    public static function sanitize_timezone(mixed $value): string {
        $name = sanitize_text_field((string) $value);
        return $name !== '' && in_array($name, timezone_identifiers_list(), true) ? $name : '';
    }

    public function render_settings(): void {
        if (!current_user_can(self::CAPABILITY)) {
            return;
        }
        $context = [
            'webhook' => Hotel_Booking_Settings::webhook(),
            'corsOrigins' => (string) get_option(Hotel_Booking_Settings::OPTION_CORS, ''),
            'timezone' => (string) get_option(Hotel_Booking_Settings::OPTION_TIMEZONE, ''),
            'webhookUrl' => hotel_booking_rest_url('webhook'),
            'dbVersion' => Hotel_Booking_Migrator::installed_version(),
            'targetDbVersion' => Hotel_Booking_Migrator::target_version(),
            'lastError' => Hotel_Booking_Logger::last_error(),
            'hasActionScheduler' => function_exists('as_enqueue_async_action'),
            'apiKeyFromConstant' => defined('HOTEL_BOOKING_PUBLIC_API_KEY'),
            'demoShortcode' => '[' . Hotel_Booking_Shortcode::TAG . ']',
            'gridShortcode' => '[' . Hotel_Booking_Grid_Shortcode::TAG . ']',
        ];
        require HOTEL_BOOKING_DIR . 'admin/views/settings.php';
    }

    /** URL của một trang trong plugin. */
    public static function url(string $page = self::PAGE, array $args = []): string {
        return add_query_arg(array_merge(['page' => $page], $args), admin_url('admin.php'));
    }
}
