<?php
/**
 * Danh sách đặt phòng.
 *
 * @var array<string,mixed> $context
 */
defined('ABSPATH') || exit;

$filters = $context['filters'];
$statusLabels = $context['statusLabels'];
$currentStatus = $filters['status'];
?>
<div class="wrap hotel-booking-admin">
    <h1 class="wp-heading-inline"><?php esc_html_e('Đặt phòng', 'homestay-plugin'); ?></h1>
    <a class="page-title-action" href="<?php echo esc_url(Hotel_Booking_Admin::url(Hotel_Booking_Admin::PAGE_OPERATIONS)); ?>">
        <?php esc_html_e('Đồng bộ dữ liệu', 'homestay-plugin'); ?>
    </a>
    <hr class="wp-header-end">

    <p class="description">
        <?php esc_html_e('Dữ liệu đọc từ bản sao đã đồng bộ trong cơ sở dữ liệu, không gọi trực tiếp KiotViet. Trang này chỉ để xem và đối soát — mọi thay đổi đặt phòng thực hiện trên KiotViet.', 'homestay-plugin'); ?>
    </p>

    <ul class="subsubsub">
        <li>
            <a href="<?php echo esc_url(Hotel_Booking_Admin::url()); ?>" class="<?php echo $currentStatus === null ? 'current' : ''; ?>">
                <?php esc_html_e('Tất cả', 'homestay-plugin'); ?>
                <span class="count">(<?php echo esc_html((string) array_sum($context['statusCounts'])); ?>)</span>
            </a>
        </li>
        <?php foreach ($statusLabels as $value => $label) : ?>
            <li> |
                <a href="<?php echo esc_url(Hotel_Booking_Admin::url(Hotel_Booking_Admin::PAGE, ['status' => $value])); ?>"
                   class="<?php echo $currentStatus === $value ? 'current' : ''; ?>">
                    <?php echo esc_html($label); ?>
                    <span class="count">(<?php echo esc_html((string) ($context['statusCounts'][$value] ?? 0)); ?>)</span>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>

    <form method="get" class="hotel-booking-filters">
        <input type="hidden" name="page" value="<?php echo esc_attr(Hotel_Booking_Admin::PAGE); ?>">
        <?php if ($currentStatus !== null) : ?>
            <input type="hidden" name="status" value="<?php echo esc_attr((string) $currentStatus); ?>">
        <?php endif; ?>
        <p class="search-box">
            <label class="screen-reader-text" for="hb-search"><?php esc_html_e('Tìm theo mã đặt phòng', 'homestay-plugin'); ?></label>
            <input type="search" id="hb-search" name="s" value="<?php echo esc_attr((string) $filters['search']); ?>"
                   placeholder="<?php esc_attr_e('Mã đặt phòng hoặc uuid', 'homestay-plugin'); ?>">
            <label for="hb-branch"><?php esc_html_e('Chi nhánh', 'homestay-plugin'); ?></label>
            <input type="number" id="hb-branch" name="branchId" min="1" style="width:8em"
                   value="<?php echo esc_attr($filters['branchId'] ? (string) $filters['branchId'] : ''); ?>">
            <label for="hb-from"><?php esc_html_e('Từ ngày', 'homestay-plugin'); ?></label>
            <input type="date" id="hb-from" name="createdFrom" value="<?php echo esc_attr((string) $filters['rawFrom']); ?>">
            <label for="hb-to"><?php esc_html_e('Đến ngày', 'homestay-plugin'); ?></label>
            <input type="date" id="hb-to" name="createdTo" value="<?php echo esc_attr((string) $filters['rawTo']); ?>">
            <?php submit_button(__('Lọc', 'homestay-plugin'), 'secondary', '', false); ?>
        </p>
    </form>

    <table class="wp-list-table widefat fixed striped">
        <thead>
            <tr>
                <th scope="col" style="width:12%"><?php esc_html_e('Mã', 'homestay-plugin'); ?></th>
                <th scope="col" style="width:10%"><?php esc_html_e('Trạng thái', 'homestay-plugin'); ?></th>
                <th scope="col" style="width:8%"><?php esc_html_e('Chi nhánh', 'homestay-plugin'); ?></th>
                <th scope="col" style="width:14%"><?php esc_html_e('Ngày tạo', 'homestay-plugin'); ?></th>
                <th scope="col" style="width:10%"><?php esc_html_e('Số khách', 'homestay-plugin'); ?></th>
                <th scope="col" style="width:12%"><?php esc_html_e('Tổng tiền', 'homestay-plugin'); ?></th>
                <th scope="col" style="width:12%"><?php esc_html_e('Đã thanh toán', 'homestay-plugin'); ?></th>
                <th scope="col"><?php esc_html_e('uuid', 'homestay-plugin'); ?></th>
            </tr>
        </thead>
        <tbody>
        <?php if ($context['rows'] === []) : ?>
            <tr>
                <td colspan="8">
                    <?php if ($context['hasAnyData']) : ?>
                        <?php esc_html_e('Không có đặt phòng nào khớp bộ lọc.', 'homestay-plugin'); ?>
                    <?php else : ?>
                        <?php esc_html_e('Chưa có dữ liệu. Đặt phòng sẽ xuất hiện sau khi webhook KiotViet gửi về hoặc sau khi bấm đồng bộ ở trang Vận hành.', 'homestay-plugin'); ?>
                    <?php endif; ?>
                </td>
            </tr>
        <?php else : ?>
            <?php foreach ($context['rows'] as $row) : ?>
                <tr>
                    <td>
                        <strong>
                            <a href="<?php echo esc_url(Hotel_Booking_Admin::url(Hotel_Booking_Admin::PAGE, ['booking' => $row['uuid']])); ?>">
                                <?php echo esc_html($row['code'] !== '' ? $row['code'] : __('(chưa có mã)', 'homestay-plugin')); ?>
                            </a>
                        </strong>
                    </td>
                    <td>
                        <span class="hb-status hb-status--<?php echo esc_attr($row['statusText']); ?>">
                            <?php echo esc_html($statusLabels[$row['status']] ?? __('Không rõ', 'homestay-plugin')); ?>
                        </span>
                    </td>
                    <td><?php echo esc_html((string) $row['branchId']); ?></td>
                    <td><?php echo esc_html($row['createdDate'] ?? '—'); ?></td>
                    <td>
                        <?php echo esc_html(sprintf(
                            /* translators: 1: số người lớn, 2: số trẻ em */
                            __('%1$d lớn, %2$d nhỏ', 'homestay-plugin'),
                            (int) ($row['adultQuantity'] ?? 0),
                            (int) ($row['childQuantity'] ?? 0)
                        )); ?>
                    </td>
                    <td><?php echo esc_html(Hotel_Booking_Bookings_Page::money((float) $row['pricing']['total'])); ?></td>
                    <td><?php echo esc_html(Hotel_Booking_Bookings_Page::money((float) $row['pricing']['totalPayment'])); ?></td>
                    <td><code class="hb-uuid"><?php echo esc_html($row['uuid']); ?></code></td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>

    <?php if ($context['totalPages'] > 1) : ?>
        <div class="tablenav bottom">
            <div class="tablenav-pages">
                <span class="displaying-num">
                    <?php echo esc_html(sprintf(
                        /* translators: %s: tổng số đặt phòng */
                        _n('%s đặt phòng', '%s đặt phòng', $context['total'], 'homestay-plugin'),
                        number_format_i18n($context['total'])
                    )); ?>
                </span>
                <?php echo paginate_links([
                    'base' => add_query_arg('paged', '%#%'),
                    'format' => '',
                    'current' => $context['page'],
                    'total' => $context['totalPages'],
                    'prev_text' => '&laquo;',
                    'next_text' => '&raquo;',
                ]); ?>
            </div>
        </div>
    <?php endif; ?>

    <?php /* Đơn đặt từ website — đọc từ hotel_site_bookings, không phải bảng gương KiotViet. */ ?>
    <h2><?php esc_html_e('Đơn đặt từ website', 'homestay-plugin'); ?></h2>

    <?php if (isset($_GET['hb_site_reconciled'])) : ?>
        <div class="notice notice-<?php echo $_GET['hb_site_reconciled'] === '1' ? 'success' : 'warning'; ?> is-dismissible">
            <p>
                <?php echo $_GET['hb_site_reconciled'] === '1'
                    ? esc_html__('Đối soát xong: đơn đã được kết luận (xem trạng thái mới ở bảng dưới).', 'homestay-plugin')
                    : esc_html__('Chưa kết luận được — KiotViet không trả lời hoặc chưa đủ bằng chứng. Chỗ vẫn được giữ, thử lại sau hoặc đối chiếu tay tại KiotViet.', 'homestay-plugin'); ?>
            </p>
        </div>
    <?php endif; ?>
    <p class="description">
        <?php esc_html_e('Đơn "Chờ đối soát" là đơn đã giữ chỗ nhưng chưa rõ KiotViet có nhận hay không — giữ nguyên chỗ cho tới khi xác minh xong, đừng xoá thủ công.', 'homestay-plugin'); ?>
    </p>

    <ul class="subsubsub">
        <?php foreach ($context['siteStatuses'] as $key => $label) : ?>
            <li>
                <a href="<?php echo esc_url(add_query_arg('siteStatus', $key, $context['bookingsUrl'])); ?>"
                   class="<?php echo $context['siteStatus'] === $key ? 'current' : ''; ?>">
                    <?php echo esc_html($label); ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>

    <table class="widefat striped">
        <thead>
            <tr>
                <th><?php esc_html_e('Mã đơn', 'homestay-plugin'); ?></th>
                <th><?php esc_html_e('Khách', 'homestay-plugin'); ?></th>
                <th><?php esc_html_e('Nhận phòng', 'homestay-plugin'); ?></th>
                <th><?php esc_html_e('Tổng tiền', 'homestay-plugin'); ?></th>
                <th><?php esc_html_e('Trạng thái', 'homestay-plugin'); ?></th>
                <th><?php esc_html_e('Lỗi đồng bộ', 'homestay-plugin'); ?></th>
                <th><?php esc_html_e('Thao tác', 'homestay-plugin'); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php if ($context['siteBookings'] === []) : ?>
                <tr><td colspan="7"><?php esc_html_e('Chưa có đơn nào.', 'homestay-plugin'); ?></td></tr>
            <?php endif; ?>
            <?php foreach ($context['siteBookings'] as $booking) : ?>
                <tr>
                    <td><code><?php echo esc_html((string) $booking['code']); ?></code></td>
                    <td>
                        <?php echo esc_html((string) $booking['customerName']); ?><br>
                        <small><?php echo esc_html((string) $booking['phone']); ?></small>
                    </td>
                    <td><?php echo esc_html(Hotel_Booking_Bookings_Page::site_time((string) $booking['checkInTime'])); ?></td>
                    <td><?php echo esc_html(Hotel_Booking_Bookings_Page::money((float) $booking['total'])); ?></td>
                    <td><?php echo esc_html(Hotel_Booking_Bookings_Page::site_status_label((string) $booking['status'])); ?></td>
                    <td>
                        <?php if ((string) $booking['syncError'] !== '') : ?>
                            <span class="hotel-booking-warning"><?php echo esc_html((string) $booking['syncError']); ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ((string) $booking['status'] === Hotel_Booking_Site_Booking_Repository::STATUS_UNKNOWN) : ?>
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                <input type="hidden" name="action" value="<?php echo esc_attr($context['siteReconcileAction']); ?>">
                                <input type="hidden" name="uuid" value="<?php echo esc_attr((string) $booking['uuid']); ?>">
                                <?php wp_nonce_field($context['siteReconcileAction']); ?>
                                <button type="submit" class="button button-small">
                                    <?php esc_html_e('Đối soát ngay', 'homestay-plugin'); ?>
                                </button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <p class="description">
        <?php echo esc_html(sprintf(
            /* translators: %s: số đơn tối đa hiện trên bảng */
            __('Chỉ hiện %s đơn mới nhất. Bảng này để trực đơn mới, không phải để tra cứu lịch sử.', 'homestay-plugin'),
            number_format_i18n($context['siteLimit'])
        )); ?>
    </p>
</div>
