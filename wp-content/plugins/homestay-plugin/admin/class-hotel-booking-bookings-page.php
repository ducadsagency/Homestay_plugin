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
    public const ACTION_RESYNC = 'hotel_booking_resync_order';
    public const ACTION_SITE_RECONCILE = 'hotel_booking_site_reconcile';
    private const PER_PAGE = 20;

    /**
     * Số đơn website hiện tối đa. Chưa phân trang: danh sách này để trực người mới đặt
     * trong ngày, không phải để tra cứu lịch sử. recent() tự kẹp trần ở 200 nên đổi số
     * này lên cao hơn 200 cũng không có tác dụng.
     */
    private const SITE_LIMIT = 50;

    private static ?self $instance = null;

    public static function instance(): self {
        return self::$instance ??= new self();
    }

    public function register(): void {
        add_action('admin_post_' . self::ACTION_RESYNC, [$this, 'handle_resync']);
        add_action('admin_post_' . self::ACTION_SITE_RECONCILE, [$this, 'handle_site_reconcile']);
    }

    public function render(): void {
        if (!current_user_can(Hotel_Booking_Admin::CAPABILITY)) {
            wp_die(esc_html__('Bạn không có quyền xem trang này.', 'homestay-plugin'), 403);
        }
        $uuid = isset($_GET['booking']) ? sanitize_text_field((string) $_GET['booking']) : '';
        if ($uuid !== '') {
            $this->render_detail($uuid);
            return;
        }
        $this->render_list();
    }

    /**
     * Đồng bộ lại một đặt phòng theo yêu cầu của người vận hành.
     *
     * Chạy đồng bộ ngay thay vì đẩy vào hàng đợi: người bấm nút đang cần biết kết quả,
     * đẩy vào hàng đợi thì họ phải tự đoán khi nào xong. Đây là thao tác thủ công có
     * kiểm soát nên không gây áp lực lên quota API.
     */
    public function handle_resync(): void {
        if (!current_user_can(Hotel_Booking_Admin::CAPABILITY)) {
            wp_die(esc_html__('Bạn không có quyền thực hiện thao tác này.', 'homestay-plugin'), 403);
        }
        check_admin_referer(self::ACTION_RESYNC);

        $uuid = isset($_POST['uuid']) ? sanitize_text_field((string) $_POST['uuid']) : '';
        if (!self::is_uuid($uuid)) {
            wp_die(esc_html__('Mã đặt phòng không hợp lệ.', 'homestay-plugin'), 400);
        }
        $ok = Hotel_Booking_Order_Sync::create()->sync_order($uuid);

        wp_safe_redirect(Hotel_Booking_Admin::url(Hotel_Booking_Admin::PAGE, [
            'booking' => $uuid,
            'hb_resynced' => $ok ? '1' : '0',
        ]));
        exit;
    }

    /**
     * Đối soát ngay một đơn website `unknown` theo yêu cầu của người vận hành.
     *
     * Chạy đồng bộ ngay (không xếp hàng) cùng lý do với handle_resync(): người bấm nút
     * đang cần biết kết quả. force=true vì đây là người thật quyết định — trần số lần dò
     * MAX_ATTEMPTS chỉ dành cho máy, không phải để chặn người vận hành.
     */
    public function handle_site_reconcile(): void {
        if (!current_user_can(Hotel_Booking_Admin::CAPABILITY)) {
            wp_die(esc_html__('Bạn không có quyền thực hiện thao tác này.', 'homestay-plugin'), 403);
        }
        check_admin_referer(self::ACTION_SITE_RECONCILE);

        $uuid = isset($_POST['uuid']) ? sanitize_text_field((string) $_POST['uuid']) : '';
        if (!self::is_uuid($uuid)) {
            wp_die(esc_html__('Mã đơn không hợp lệ.', 'homestay-plugin'), 400);
        }
        $concluded = Hotel_Booking_Site_Booking_Reconciler::create()->reconcile($uuid, true);

        wp_safe_redirect(Hotel_Booking_Admin::url(Hotel_Booking_Admin::PAGE, [
            'hb_site_reconciled' => $concluded ? '1' : '0',
        ]));
        exit;
    }

    private function render_detail(string $uuid): void {
        if (!self::is_uuid($uuid)) {
            wp_die(esc_html__('Mã đặt phòng không hợp lệ.', 'homestay-plugin'), 400);
        }
        $order = Hotel_Booking_Order_Repository::make()->find($uuid);
        $context = [
            'uuid' => $uuid,
            'booking' => $order === null
                ? null
                : Hotel_Booking_Order_Dto::detail($order, Hotel_Booking_Addon_Repository::make()->for_order($uuid)),
            'statusLabels' => self::status_labels(),
            'detailStatusLabels' => self::detail_status_labels(),
            'productTypeLabels' => self::product_type_labels(),
            'counterTypeLabels' => self::counter_type_labels(),
            'resyncAction' => self::ACTION_RESYNC,
        ];
        require HOTEL_BOOKING_DIR . 'admin/views/booking-detail.php';
    }

    private function render_list(): void {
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

        /*
         * Đơn đặt từ website nằm ở nhóm bảng hotel_site_* — nguồn sự thật của web, tách
         * hẳn khỏi bảng gương KiotViet phía trên. Hai danh sách cố ý dùng hai bộ lọc và
         * hai tham số query riêng (siteStatus vs filters) để lọc bên này không âm thầm
         * đổi bên kia.
         */
        $siteStatus = isset($_GET['siteStatus']) ? sanitize_key(wp_unslash($_GET['siteStatus'])) : '';
        $context['siteStatus'] = $siteStatus;
        $context['siteStatuses'] = self::site_status_labels();
        $context['siteBookings'] = Hotel_Booking_Site_Booking_Repository::make()->recent([
            'status' => $siteStatus,
            'limit' => self::SITE_LIMIT,
        ]);
        $context['siteLimit'] = self::SITE_LIMIT;
        $context['bookingsUrl'] = Hotel_Booking_Admin::url(Hotel_Booking_Admin::PAGE);
        $context['siteReconcileAction'] = self::ACTION_SITE_RECONCILE;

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

    /** productType — db.md §9. */
    public static function product_type_labels(): array {
        return [
            2 => __('Hàng hóa', 'homestay-plugin'),
            3 => __('Dịch vụ', 'homestay-plugin'),
            6 => __('Hạng phòng', 'homestay-plugin'),
            7 => __('Phụ phí', 'homestay-plugin'),
        ];
    }

    /** counterType — db.md §10. Giá trị 4 chỉ xuất hiện ở dữ liệu đã mirror. */
    public static function counter_type_labels(): array {
        return [
            1 => __('Giờ', 'homestay-plugin'),
            2 => __('Ngày', 'homestay-plugin'),
            3 => __('Đêm', 'homestay-plugin'),
            4 => __('Tháng', 'homestay-plugin'),
        ];
    }

    public static function is_uuid(string $value): bool {
        return (bool) preg_match(
            '/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/',
            $value
        );
    }

    public static function money(float $amount): string {
        return number_format_i18n($amount, 0) . ' ₫';
    }

    /**
     * Nhãn trạng thái đơn website. Khoá rỗng là "tất cả" của bộ lọc, KHÔNG phải một
     * trạng thái thật — nên tra nhãn cho một đơn phải dùng site_status_label(), đừng
     * tra thẳng vào mảng này (đơn có status rỗng sẽ hiện nhầm thành "Tất cả").
     *
     * @return array<string,string>
     */
    public static function site_status_labels(): array {
        return [
            '' => __('Tất cả', 'homestay-plugin'),
            Hotel_Booking_Site_Booking_Repository::STATUS_CONFIRMED => __('Đã xác nhận', 'homestay-plugin'),
            Hotel_Booking_Site_Booking_Repository::STATUS_UNKNOWN => __('Chờ đối soát', 'homestay-plugin'),
            Hotel_Booking_Site_Booking_Repository::STATUS_FAILED => __('Hỏng', 'homestay-plugin'),
            Hotel_Booking_Site_Booking_Repository::STATUS_PENDING => __('Đang xử lý', 'homestay-plugin'),
        ];
    }

    /** Nhãn của MỘT đơn. Chuỗi rỗng không tra được, trả về nguyên trạng thái thô. */
    public static function site_status_label(string $status): string {
        if ($status === '') {
            return $status;
        }
        return self::site_status_labels()[$status] ?? $status;
    }

    /**
     * Định dạng mốc giờ của đơn website.
     *
     * CẨN THẬN: checkInTime trong hotel_site_bookings là GIỜ TƯỜNG THUẬT CỦA WEB
     * (wp_timezone()), không phải UTC — xem bình luận tại
     * Hotel_Booking_Site_Booking_Service::booking_row(). Nên không được cho nó đi qua bất
     * cứ thứ gì coi chuỗi này là UTC.
     *
     * ĐÍNH CHÍNH bản viết trước của chính bình luận này, vì nó nêu sai thủ phạm:
     * mysql2date() KHÔNG giả định UTC — nó parse bằng đúng wp_timezone()
     * (wp-includes/functions.php:40-41) nên gọi thẳng mysql2date() vào cột này sẽ ra kết
     * quả ĐÚNG. wp_date() cũng không cộng lệch: nó chỉ nhận Unix timestamp và trả về
     * false nếu đưa vào một chuỗi (dòng 247-249).
     *
     * Nguy hiểm thật nằm chỗ khác: WordPress ép date_default_timezone_set('UTC') toàn cục
     * (wp-settings.php:73), nên strtotime() hay new DateTime() KHÔNG kèm múi giờ sẽ hiểu
     * chuỗi này là UTC và lệch đúng một lần offset.
     *
     * Hàm dưới đây nêu múi giờ tường minh nên miễn nhiễm, chỉ đổi CÁCH VIẾT chứ không đổi
     * thời điểm; giữ nó thay cho mysql2date() vì nó trả nguyên giá trị thô khi parse hỏng,
     * còn mysql2date() trả false và sẽ in ra ô trống.
     */
    public static function site_time(string $value): string {
        $parsed = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $value, wp_timezone());
        if (!$parsed instanceof DateTimeImmutable) {
            return $value;
        }
        return wp_date(get_option('date_format') . ' ' . get_option('time_format'), $parsed->getTimestamp());
    }
}
