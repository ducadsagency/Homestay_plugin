<?php
/**
 * Trang vận hành: đồng bộ thủ công, theo dõi trạng thái sync và intent còn treo.
 *
 * Đây là nơi duy nhất trong admin có thao tác ghi, và tất cả đều là thao tác ĐỒNG BỘ
 * (đọc lại từ KiotViet rồi cập nhật bản sao). Không có thao tác nào sửa dữ liệu trên
 * KiotViet — xem docs/phases/README.md.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Operations_Page {
    public const ACTION_SYNC = 'hotel_booking_sync_now';
    public const ACTION_SYNC_ORDERS = 'hotel_booking_sync_orders';

    private static ?self $instance = null;

    public static function instance(): self {
        return self::$instance ??= new self();
    }

    public function register(): void {
        add_action('admin_post_' . self::ACTION_SYNC, [$this, 'handle_sync']);
        add_action('admin_post_' . self::ACTION_SYNC_ORDERS, [$this, 'handle_sync_orders']);
    }

    /** Đồng bộ thủ công. Yêu cầu quyền quản trị và nonce (document.md Task 7). */
    public function handle_sync(): void {
        if (!current_user_can(Hotel_Booking_Admin::CAPABILITY)) {
            wp_die(esc_html__('Bạn không có quyền thực hiện thao tác này.', 'homestay-plugin'), 403);
        }
        check_admin_referer(self::ACTION_SYNC);

        $channels = Hotel_Booking_Order_Sync::create()->sync_sale_channels();
        $reconciled = Hotel_Booking_Intent_Reconciler::create()->reconcile_pending();
        Hotel_Booking_Cache_Repository::make()->purge_expired();
        Hotel_Booking_Catalog_Gateway::invalidate();

        wp_safe_redirect(Hotel_Booking_Admin::url(Hotel_Booking_Admin::PAGE_OPERATIONS, [
            'hb_synced' => $channels,
            'hb_reconciled' => $reconciled,
        ]));
        exit;
    }

    /** Đồng bộ toàn bộ bản sao đặt phòng; chỉ có ở trang Vận hành. */
    public function handle_sync_orders(): void {
        if (!current_user_can(Hotel_Booking_Admin::CAPABILITY)) {
            wp_die(esc_html__('Bạn không có quyền thực hiện thao tác này.', 'homestay-plugin'), 403);
        }
        check_admin_referer(self::ACTION_SYNC_ORDERS);

        $result = Hotel_Booking_Order_Sync::create()->sync_all_orders();
        wp_safe_redirect(Hotel_Booking_Admin::url(Hotel_Booking_Admin::PAGE_OPERATIONS, [
            'hb_orders_total' => $result['total'],
            'hb_orders_synced' => $result['synced'],
            'hb_orders_failed' => $result['failed'],
            'hb_orders_list_failed' => $result['listFailed'] ? '1' : '0',
        ]));
        exit;
    }

    public function render(): void {
        if (!current_user_can(Hotel_Booking_Admin::CAPABILITY)) {
            wp_die(esc_html__('Bạn không có quyền xem trang này.', 'homestay-plugin'), 403);
        }
        $context = [
            'syncState' => Hotel_Booking_Sync_State_Repository::make()->all(),
            'pendingIntents' => Hotel_Booking_Intent_Repository::make()->pending_unknown(20),
            'lastError' => Hotel_Booking_Logger::last_error(),
            'hasActionScheduler' => function_exists('as_enqueue_async_action'),
            'isConfigured' => Hotel_Booking_Settings::is_configured(),
            'saleChannels' => Hotel_Booking_Sale_Channel_Repository::make()->all(),
            'syncAction' => self::ACTION_SYNC,
            'syncOrdersAction' => self::ACTION_SYNC_ORDERS,
        ];
        require HOTEL_BOOKING_DIR . 'admin/views/operations.php';
    }
}
