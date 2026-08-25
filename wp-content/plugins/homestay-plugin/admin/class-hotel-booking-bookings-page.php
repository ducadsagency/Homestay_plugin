<?php
/**
 * Trang danh sách đặt phòng trong wp-admin.
 *
 * Đọc từ CỘT MIRROR đã đồng bộ, không gọi thẳng KiotViet — mở trang quản trị không được
 * phép làm chậm hay tiêu quota API. Muốn dữ liệu mới thì bấm đồng bộ ở trang Vận hành.
 *
 * KHÔNG có thao tác sửa hay huỷ booking: xem docs/phases/README.md.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Bookings_Page {
    private const PER_PAGE = 20;

    private static ?self $instance = null;

    public static function instance(): self {
        return self::$instance ??= new self();
    }

    public function register(): void {
        // Phase 2 gắn thêm các thao tác vận hành ở đây.
    }

    public function render(): void {
        if (!current_user_can(Hotel_Booking_Admin::CAPABILITY)) {
            wp_die(esc_html__('Bạn không có quyền xem trang này.', 'homestay-plugin'), 403);
        }

        $filters = self::filters();
        $page = max(1, (int) ($_GET['paged'] ?? 1));
        $repository = Hotel_Booking_Order_Repository::make();

        $total = $repository->count($filters);
        $rows = $repository->search($filters, self::PER_PAGE, ($page - 1) * self::PER_PAGE);

        $context = [
            'rows' => array_map([Hotel_Booking_Order_Dto::class, 'summary'], $rows),
            'total' => $total,
            'page' => $page,
            'perPage' => self::PER_PAGE,
            'totalPages' => (int) ceil($total / self::PER_PAGE),
            'filters' => $filters,
            'statusCounts' => $repository->count_by_status(),
            'statusLabels' => self::status_labels(),
            'hasAnyData' => $total > 0 || self::has_filters($filters),
        ];
        require HOTEL_BOOKING_DIR . 'admin/views/bookings-list.php';
    }

    /**
     * Bộ lọc lấy từ query string, đã làm sạch.
     *
     * @return array<string,mixed>
     */
    public static function filters(): array {
        $status = isset($_GET['status']) ? (int) $_GET['status'] : 0;
        $from = isset($_GET['createdFrom']) ? sanitize_text_field((string) $_GET['createdFrom']) : '';
        $to = isset($_GET['createdTo']) ? sanitize_text_field((string) $_GET['createdTo']) : '';

        return [
            'branchId' => isset($_GET['branchId']) ? absint($_GET['branchId']) : 0,
            'status' => in_array($status, [1, 2, 3, 4], true) ? $status : null,
            // Ô ngày của trình duyệt trả về dạng Y-m-d; ghép thêm giờ để bao trọn cả ngày.
            'createdFrom' => $from !== '' ? Hotel_Booking_DateTime::for_storage($from . ' 00:00:00') : null,
            'createdTo' => $to !== '' ? Hotel_Booking_DateTime::for_storage($to . ' 23:59:59') : null,
            'search' => isset($_GET['s']) ? sanitize_text_field((string) $_GET['s']) : '',
            'rawFrom' => $from,
            'rawTo' => $to,
        ];
    }

    /** @param array<string,mixed> $filters */
    private static function has_filters(array $filters): bool {
        return !empty($filters['branchId'])
            || $filters['status'] !== null
            || !empty($filters['createdFrom'])
            || !empty($filters['createdTo'])
            || $filters['search'] !== '';
    }

    /** @return array<int,string> */
    public static function status_labels(): array {
        return [
            1 => __('Đã đặt', 'homestay-plugin'),
            2 => __('Hoàn thành', 'homestay-plugin'),
            3 => __('Đã hủy', 'homestay-plugin'),
            4 => __('Chưa xác nhận', 'homestay-plugin'),
        ];
    }

    /** Nhãn trạng thái chi tiết đặt phòng (db.md §8). */
    public static function detail_status_labels(): array {
        return [
            1 => __('Đã đặt', 'homestay-plugin'),
            2 => __('Đã nhận phòng', 'homestay-plugin'),
            3 => __('Đã trả phòng', 'homestay-plugin'),
            4 => __('Đã hủy', 'homestay-plugin'),
            5 => __('Chưa xác nhận', 'homestay-plugin'),
        ];
    }

    public static function money(float $amount): string {
        return number_format_i18n($amount, 0) . ' ₫';
    }
}
