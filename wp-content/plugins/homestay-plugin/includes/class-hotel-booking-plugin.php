<?php
/**
 * Điểm nối hook của plugin. CHỈ wiring, không chứa business logic.
 *
 * Phase hiện tại là backend-only: không đăng ký shortcode, không enqueue CSS/JS và
 * không tạo trang WordPress nào (document.md phần mở đầu và §10).
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Plugin {
    private static ?self $instance = null;

    public static function instance(): self {
        return self::$instance ??= new self();
    }

    private function __construct() {
        // Deploy qua FTP/git pull không chạy activation hook, nên vẫn phải kiểm tra ở đây.
        add_action('plugins_loaded', [Hotel_Booking_Migrator::class, 'maybe_upgrade']);
        add_action('rest_api_init', [$this, 'register_routes']);

        Hotel_Booking_Cors::register();
        Hotel_Booking_Scheduler::register();

        if (is_admin()) {
            Hotel_Booking_Admin::instance()->register();
        }
    }

    public function register_routes(): void {
        foreach ($this->controllers() as $controller) {
            $controller->register_routes();
        }
    }

    /** @return Hotel_Booking_Rest_Controller[] */
    private function controllers(): array {
        return [
            Hotel_Booking_Catalog_Controller::create(),
            Hotel_Booking_Quote_Controller::create(),
            Hotel_Booking_Booking_Controller::create(),
            Hotel_Booking_Webhook_Controller::create(),
        ];
    }
}
