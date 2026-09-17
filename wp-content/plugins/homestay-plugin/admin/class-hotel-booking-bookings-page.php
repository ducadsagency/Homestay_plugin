<?php
/**
 * Read-only booking monitoring pages in wp-admin.
 *
 * All list, detail, and CSV data comes from the local mirror. Synchronization
 * belongs to the separate Operations page and must never run from this page.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Bookings_Page {
    public const ACTION_EXPORT = 'hotel_booking_export_bookings';
    private const PER_PAGE = 20;

    private static ?self $instance = null;

    public static function instance(): self {
        return self::$instance ??= new self();
    }

    public function register(): void {
        add_action('admin_post_' . self::ACTION_EXPORT, [$this, 'handle_export']);
    }

    public function render(): void {
        self::require_view_capability();

        $uuid = self::request_text($_GET, 'booking');
        if ($uuid !== '') {
            $this->render_detail($uuid);
            return;
        }
        $this->render_list();
    }

    public function handle_export(): void {
        if (!Hotel_Booking_Admin_Capabilities::can_export()) {
            wp_die(esc_html__('Bạn không có quyền xuất danh sách đặt phòng.', 'homestay-plugin'), 403);
        }
        check_admin_referer(self::ACTION_EXPORT);

        $filters = self::filters($_POST);
        $repository = Hotel_Booking_Order_Repository::make();
        $rows = $repository->stream_admin($filters, 250);
        $first = null;
        foreach ($rows as $first) {
            break;
        }

        if (!is_array($first)) {
            wp_safe_redirect(self::list_url($filters, ['hb_export_empty' => '1']));
            exit;
        }

        $channels = self::channel_names();
        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=hotel-bookings.csv');

        $output = fopen('php://output', 'w');
        if ($output === false) {
            wp_die(esc_html__('Không thể tạo tệp xuất.', 'homestay-plugin'), 500);
        }
        echo "\xEF\xBB\xBF";
        fputcsv($output, array_values(self::export_columns()));
        fputcsv($output, self::export_values($first, $channels));
        $rows->next();
        while ($rows->valid()) {
            $row = $rows->current();
            if (is_array($row)) {
                fputcsv($output, self::export_values($row, $channels));
            }
            $rows->next();
        }
        fclose($output);
        exit;
    }

    private function render_detail(string $uuid): void {
        self::require_view_capability();
        if (!self::is_uuid($uuid)) {
            wp_die(esc_html__('Mã đặt phòng không hợp lệ.', 'homestay-plugin'), 400);
        }

        $filters = self::filters($_GET);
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
            'listUrlArgs' => self::list_url_args($filters),
        ];
        require HOTEL_BOOKING_DIR . 'admin/views/booking-detail.php';
    }

    private function render_list(): void {
        self::require_view_capability();
        $filters = self::filters($_GET);
        $repository = Hotel_Booking_Order_Repository::make();
        $page = $filters['page'];
        $total = $repository->count_admin($filters);
        $rows = $repository->search_admin($filters, self::PER_PAGE, ($page - 1) * self::PER_PAGE);
        $stayTimes = $repository->stay_times(array_column($rows, 'uuid'));
        $channelNames = self::channel_names();
        $listRows = array_map(static function (array $row) use ($stayTimes, $channelNames): array {
            $row = array_merge($row, $stayTimes[(string) ($row['uuid'] ?? '')] ?? []);
            $row['saleChannelName'] = isset($row['saleChannelId']) && is_numeric($row['saleChannelId'])
                ? ($channelNames[(int) $row['saleChannelId']] ?? '')
                : '';
            return Hotel_Booking_Order_Dto::summary($row);
        }, $rows);

        $expandedUuid = self::request_text($_GET, 'expanded');
        $expandedUuid = self::is_uuid($expandedUuid) && in_array($expandedUuid, array_column($rows, 'uuid'), true)
            ? $expandedUuid
            : '';
        $expandedTab = sanitize_key(self::request_text($_GET, 'tab')) ?: 'overview';
        $expandedTab = in_array($expandedTab, ['overview', 'usage', 'payments'], true) ? $expandedTab : 'overview';
        $expandedOrder = $expandedUuid === '' ? null : $repository->find($expandedUuid);
        $expandedBooking = is_array($expandedOrder)
            ? Hotel_Booking_Order_Dto::detail($expandedOrder, Hotel_Booking_Addon_Repository::make()->for_order($expandedUuid))
            : null;

        $context = [
            'rows' => $listRows,
            'total' => $total,
            'page' => $page,
            'perPage' => self::PER_PAGE,
            'totalPages' => (int) ceil($total / self::PER_PAGE),
            'filters' => $filters,
            'branchOptions' => array_map(static fn(int $id): array => [
                'id' => $id,
                'label' => sprintf(__('Chi nhánh #%d', 'homestay-plugin'), $id),
            ], $repository->admin_branch_ids()),
            'channelOptions' => self::channel_options($channelNames),
            'statusCounts' => $repository->count_by_status(),
            'statusLabels' => self::status_labels(),
            'productTypeLabels' => self::product_type_labels(),
            'hasAnyData' => $total > 0 || self::has_filters($filters),
            'expandedUuid' => $expandedUuid,
            'expandedTab' => $expandedTab,
            'expandedBooking' => $expandedBooking,
            'listUrlArgs' => self::list_url_args($filters),
            'orderSyncState' => self::order_sync_state(),
            'canExport' => Hotel_Booking_Admin_Capabilities::can_export(),
            'canManage' => current_user_can(Hotel_Booking_Admin::CAPABILITY),
        ];
        require HOTEL_BOOKING_DIR . 'admin/views/bookings-list.php';
    }

    /**
     * @param array<string,mixed> $request
     * @return array<string,mixed>
     */
    public static function filters(array $request): array {
        $safeRequest = self::safe_request($request);
        $safeRequest['page'] = $safeRequest['paged'] ?? 1;
        $safeRequest['perPage'] = self::PER_PAGE;
        return Hotel_Booking_Admin_Booking_Query::from_request($safeRequest, Hotel_Booking_DateTime::now());
    }

    /** @return array<string,string> */
    public static function export_columns(): array {
        return [
            'code' => 'Mã đặt phòng',
            'createdDate' => 'Thời gian đặt',
            'customerName' => 'Khách hàng',
            'status' => 'Trạng thái',
            'saleChannelName' => 'Kênh bán',
            'checkInTime' => 'Thời gian nhận',
            'checkOutTime' => 'Thời gian trả',
            'total' => 'Tổng tiền',
            'isCompletedPayment' => 'Đã thanh toán',
        ];
    }

    /** @param array<string,mixed> $filters @return array<string,string|int> */
    private static function list_url_args(array $filters): array {
        $args = [];
        if (($filters['page'] ?? 1) > 1) {
            $args['paged'] = (int) $filters['page'];
        }
        foreach (['branchId', 'status', 'saleChannelId', 'payment', 'createdPreset', 'orderby', 'order'] as $key) {
            $value = $filters[$key] ?? null;
            if ($value !== null && $value !== '' && $value !== 'all') {
                $args[$key] = is_int($value) ? $value : (string) $value;
            }
        }
        if (($filters['search'] ?? '') !== '') {
            $args['s'] = (string) $filters['search'];
        }
        if (($filters['createdPreset'] ?? '') === 'custom') {
            foreach (['createdFrom', 'createdTo'] as $key) {
                if (!empty($filters[$key])) {
                    $args[$key] = substr((string) $filters[$key], 0, 10);
                }
            }
        }
        foreach (['checkInFrom', 'checkInTo', 'checkOutFrom', 'checkOutTo'] as $key) {
            if (!empty($filters[$key])) {
                $args[$key] = substr((string) $filters[$key], 0, 10);
            }
        }
        return $args;
    }

    /** @param array<string,mixed> $filters @param array<string,string> $extra */
    private static function list_url(array $filters, array $extra = []): string {
        return Hotel_Booking_Admin::url(Hotel_Booking_Admin::PAGE, array_merge(self::list_url_args($filters), $extra));
    }

    /** @param array<string,mixed> $filters */
    private static function has_filters(array $filters): bool {
        foreach (['branchId', 'status', 'saleChannelId', 'payment', 'search', 'createdFrom', 'createdTo', 'checkInFrom', 'checkInTo', 'checkOutFrom', 'checkOutTo'] as $key) {
            if (!empty($filters[$key])) {
                return true;
            }
        }
        return false;
    }

    /** @return array<int,string> */
    private static function channel_names(): array {
        $names = [];
        foreach (Hotel_Booking_Sale_Channel_Repository::make()->all() as $channel) {
            if (is_numeric($channel['id'] ?? null) && is_string($channel['name'] ?? null)) {
                $names[(int) $channel['id']] = $channel['name'];
            }
        }
        return $names;
    }

    /** @param array<int,string> $channelNames @return array<int,array{id:int,label:string}> */
    private static function channel_options(array $channelNames): array {
        $options = [];
        foreach ($channelNames as $id => $name) {
            $options[] = ['id' => $id, 'label' => $name !== '' ? $name : sprintf(__('Kênh #%d', 'homestay-plugin'), $id)];
        }
        return $options;
    }

    /** @return array{at:?string,error:?string} */
    private static function order_sync_state(): array {
        foreach (Hotel_Booking_Sync_State_Repository::make()->all() as $state) {
            if (($state['resource'] ?? null) === 'order_list') {
                return [
                    'at' => is_string($state['lastSyncedAt'] ?? null) ? $state['lastSyncedAt'] : null,
                    'error' => is_string($state['lastError'] ?? null) && $state['lastError'] !== '' ? $state['lastError'] : null,
                ];
            }
        }
        return ['at' => null, 'error' => null];
    }

    /**
     * @param array<string,mixed> $row
     * @param array<int,string> $channels
     * @return array<int,string>
     */
    private static function export_values(array $row, array $channels): array {
        $row['saleChannelName'] = isset($row['saleChannelId']) && is_numeric($row['saleChannelId'])
            ? ($channels[(int) $row['saleChannelId']] ?? '')
            : '';
        $summary = Hotel_Booking_Order_Dto::summary($row);
        $status = (int) ($summary['status'] ?? 0);
        $channel = (string) ($summary['saleChannelName'] ?? '');
        if ($channel === '' && $summary['saleChannelId'] !== null) {
            $channel = sprintf(__('Kênh #%d', 'homestay-plugin'), $summary['saleChannelId']);
        }
        return array_map(static fn(mixed $value): string => self::csv_cell($value), [
            (string) ($summary['code'] ?? ''),
            (string) ($summary['createdDate'] ?? ''),
            (string) ($summary['customerName'] ?? ''),
            self::status_labels()[$status] ?? __('Không rõ', 'homestay-plugin'),
            $channel,
            (string) ($summary['checkInTime'] ?? ''),
            (string) ($summary['checkOutTime'] ?? ''),
            (string) ($summary['pricing']['total'] ?? 0),
            !empty($row['isCompletedPayment']) ? __('Đã thanh toán', 'homestay-plugin') : __('Chưa thanh toán', 'homestay-plugin'),
        ]);
    }

    private static function csv_cell(mixed $value): string {
        $value = is_scalar($value) || $value instanceof Stringable ? (string) $value : '';
        $trimmed = ltrim($value);
        return $trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@'], true) ? "'" . $value : $value;
    }

    /** @param array<string,mixed> $request @return array<string,scalar> */
    private static function safe_request(array $request): array {
        $safe = [];
        foreach ($request as $key => $value) {
            if (is_string($key) && is_scalar($value)) {
                $safe[$key] = function_exists('wp_unslash') ? wp_unslash($value) : stripslashes((string) $value);
            }
        }
        return $safe;
    }

    /** @param array<string,mixed> $request */
    private static function request_text(array $request, string $key): string {
        $value = self::safe_request($request)[$key] ?? '';
        return is_scalar($value) ? sanitize_text_field((string) $value) : '';
    }

    private static function require_view_capability(): void {
        if (!Hotel_Booking_Admin_Capabilities::can_view()) {
            wp_die(esc_html__('Bạn không có quyền xem trang này.', 'homestay-plugin'), 403);
        }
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

    /** @return array<int,string> */
    public static function detail_status_labels(): array {
        return [
            1 => __('Đã đặt', 'homestay-plugin'),
            2 => __('Đã nhận phòng', 'homestay-plugin'),
            3 => __('Đã trả phòng', 'homestay-plugin'),
            4 => __('Đã hủy', 'homestay-plugin'),
            5 => __('Chưa xác nhận', 'homestay-plugin'),
        ];
    }

    /** @return array<int,string> */
    public static function product_type_labels(): array {
        return [
            2 => __('Hàng hóa', 'homestay-plugin'),
            3 => __('Dịch vụ', 'homestay-plugin'),
            6 => __('Hạng phòng', 'homestay-plugin'),
            7 => __('Phụ phí', 'homestay-plugin'),
        ];
    }

    /** @return array<int,string> */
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
}
