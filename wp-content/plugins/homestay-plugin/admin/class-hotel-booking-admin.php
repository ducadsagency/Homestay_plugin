<?php
/**
 * Trang cấu hình và vận hành (document.md Task 7).
 *
 * Phạm vi: cấu hình khoá tích hợp, allow-list CORS, xem trạng thái sync và bấm "Sync now".
 * CỐ Ý KHÔNG có CRUD booking — document.md Task 7 cấm.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Admin {
    public const PAGE = 'hotel-booking';
    public const GROUP = 'hotel_booking';
    private const SYNC_ACTION = 'hotel_booking_sync_now';

    private static ?self $instance = null;

    public static function instance(): self {
        return self::$instance ??= new self();
    }

    public function register(): void {
        add_action('admin_menu', [$this, 'menu']);
        add_action('admin_init', [$this, 'settings']);
        add_action('admin_post_' . self::SYNC_ACTION, [$this, 'sync_now']);
    }

    public function menu(): void {
        add_menu_page(
            'Homestay Plugin',
            'Homestay Plugin',
            'manage_options',
            self::PAGE,
            [$this, 'render'],
            'dashicons-admin-generic'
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

    /** Chạy đồng bộ thủ công. Yêu cầu manage_options + nonce (document.md Task 7). */
    public function sync_now(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Bạn không có quyền thực hiện thao tác này.', 'homestay-plugin'), 403);
        }
        check_admin_referer(self::SYNC_ACTION);

        $channels = Hotel_Booking_Order_Sync::create()->sync_sale_channels();
        $reconciled = Hotel_Booking_Intent_Reconciler::create()->reconcile_pending();
        Hotel_Booking_Cache_Repository::make()->purge_expired();
        Hotel_Booking_Catalog_Gateway::invalidate();

        wp_safe_redirect(add_query_arg([
            'page' => self::PAGE,
            'hb_synced' => $channels,
            'hb_reconciled' => $reconciled,
        ], admin_url('admin.php')));
        exit;
    }

    public function render(): void {
        if (!current_user_can('manage_options')) {
            return;
        }
        $context = [
            'webhook' => Hotel_Booking_Settings::webhook(),
            'corsOrigins' => (string) get_option(Hotel_Booking_Settings::OPTION_CORS, ''),
            'timezone' => (string) get_option(Hotel_Booking_Settings::OPTION_TIMEZONE, ''),
            'webhookUrl' => hotel_booking_rest_url('webhook'),
            'dbVersion' => Hotel_Booking_Migrator::installed_version(),
            'targetDbVersion' => Hotel_Booking_Migrator::target_version(),
            'syncState' => Hotel_Booking_Sync_State_Repository::make()->all(),
            'lastError' => Hotel_Booking_Logger::last_error(),
            'pendingIntents' => Hotel_Booking_Intent_Repository::make()->pending_unknown(10),
            'hasActionScheduler' => function_exists('as_enqueue_async_action'),
            'apiKeyFromConstant' => defined('HOTEL_BOOKING_PUBLIC_API_KEY'),
            'syncAction' => self::SYNC_ACTION,
        ];
        require HOTEL_BOOKING_DIR . 'admin/settings.php';
    }
}
