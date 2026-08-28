<?php
/**
 * Điểm nối hook của plugin. CHỈ wiring, không chứa business logic.
 *
 * Phase backend không có giao diện. Từ phase giao diện (docs/phases/README.md) plugin
 * đăng ký thêm shortcode demo và màn hình quản trị; tài nguyên tĩnh chỉ nạp đúng nơi cần.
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
        // Ưu tiên 11: chạy SAU maybe_upgrade để bảng chắc chắn đã tồn tại.
        add_action('plugins_loaded', [Hotel_Booking_Site_Seeder::class, 'maybe_seed'], 11);
        add_action('rest_api_init', [$this, 'register_routes']);

        Hotel_Booking_Cors::register();
        Hotel_Booking_Scheduler::register();
        // Shortcode: chỉ nạp CSS/JS khi thực sự có mặt trên trang.
        Hotel_Booking_Shortcode::instance()->register();
        // Đổ dữ liệu thật vào bốn filter mà Grid_Provider đã mở sẵn.
        Hotel_Booking_Site_Catalog::register();
        Hotel_Booking_Grid_Shortcode::instance()->register();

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
            Hotel_Booking_Grid_Controller::create(),
            Hotel_Booking_Quote_Controller::create(),
            Hotel_Booking_Booking_Controller::create(),
            Hotel_Booking_Site_Booking_Controller::create(),
            Hotel_Booking_Webhook_Controller::create(),
        ];
    }
}
