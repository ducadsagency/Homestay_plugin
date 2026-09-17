<?php
/** @var array<string,mixed> $context */
defined('ABSPATH') || exit;

$filters = $context['filters'];
$statusLabels = $context['statusLabels'];
$currentStatus = $filters['status'];
$listUrl = static function (array $args) use ($context): string {
    return Hotel_Booking_Admin::url(Hotel_Booking_Admin::PAGE, array_merge($context['listUrlArgs'], $args));
};
$dateInput = static function (?string $date): string {
    return $date === null ? '' : substr($date, 0, 10);
};
$sortUrl = static function (string $column) use ($filters, $listUrl): string {
    $isCurrent = $filters['orderby'] === $column;
    $order = $isCurrent && $filters['order'] === 'ASC' ? 'DESC' : 'ASC';
    return $listUrl(['orderby' => $column, 'order' => $order, 'paged' => 1, 'expanded' => null, 'tab' => null]);
};
$sortClass = static function (string $column) use ($filters): string {
    if ($filters['orderby'] !== $column) {
        return 'sortable desc';
    }
    return $filters['order'] === 'ASC' ? 'sorted asc' : 'sorted desc';
};
?>
<div class="wrap hotel-booking-admin">
    <div class="hb-page-heading">
        <div>
            <h1 class="wp-heading-inline"><?php esc_html_e('Đặt phòng', 'homestay-plugin'); ?></h1>
            <p class="description"><?php esc_html_e('Theo dõi dữ liệu đặt phòng đã đồng bộ vào WordPress. Việc đặt, chỉnh sửa và đồng bộ thực hiện trên KiotViet hoặc trang Vận hành.', 'homestay-plugin'); ?></p>
        </div>
        <div class="hb-sync-state">
            <span><?php echo $context['orderSyncState']['error'] !== null
                ? esc_html(sprintf(__('Đồng bộ danh sách đặt phòng có lỗi: %s', 'homestay-plugin'), $context['orderSyncState']['error']))
                : ($context['orderSyncState']['at'] === null
                    ? esc_html__('Chưa có lần đồng bộ danh sách đặt phòng nào.', 'homestay-plugin')
                    : esc_html(sprintf(__('Đồng bộ danh sách đặt phòng gần nhất: %s UTC', 'homestay-plugin'), $context['orderSyncState']['at']))); ?></span>
            <?php if ($context['canManage']) : ?>
                <a class="button button-secondary" href="<?php echo esc_url(Hotel_Booking_Admin::url(Hotel_Booking_Admin::PAGE_OPERATIONS)); ?>"><?php esc_html_e('Mở Vận hành', 'homestay-plugin'); ?></a>
            <?php endif; ?>
        </div>
    </div>
    <hr class="wp-header-end">

    <?php if (isset($_GET['hb_export_empty'])) : ?>
        <div class="notice notice-info is-dismissible"><p><?php esc_html_e('Không có đặt phòng nào khớp bộ lọc để xuất.', 'homestay-plugin'); ?></p></div>
    <?php endif; ?>

    <div class="hb-dashboard-layout">
        <aside class="hb-filter-panel" aria-label="<?php esc_attr_e('Bộ lọc đặt phòng', 'homestay-plugin'); ?>">
            <form method="get" class="hotel-booking-filters">
                <input type="hidden" name="page" value="<?php echo esc_attr(Hotel_Booking_Admin::PAGE); ?>">
                <input type="hidden" name="orderby" value="<?php echo esc_attr($filters['orderby']); ?>">
                <input type="hidden" name="order" value="<?php echo esc_attr($filters['order']); ?>">
                <h2><?php esc_html_e('Bộ lọc', 'homestay-plugin'); ?></h2>

                <p>
                    <label for="hb-search"><?php esc_html_e('Tìm kiếm', 'homestay-plugin'); ?></label>
                    <input type="search" id="hb-search" name="s" value="<?php echo esc_attr((string) $filters['search']); ?>" placeholder="<?php esc_attr_e('Mã đặt phòng hoặc khách hàng', 'homestay-plugin'); ?>">
                </p>
                <p>
                    <label for="hb-branch"><?php esc_html_e('Chi nhánh', 'homestay-plugin'); ?></label>
                    <select id="hb-branch" name="branchId">
                        <option value=""><?php esc_html_e('Tất cả chi nhánh', 'homestay-plugin'); ?></option>
                        <?php foreach ($context['branchOptions'] as $branch) : ?>
                            <option value="<?php echo esc_attr((string) $branch['id']); ?>" <?php selected($filters['branchId'], $branch['id']); ?>><?php echo esc_html($branch['label']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </p>
                <p>
                    <label for="hb-status"><?php esc_html_e('Trạng thái', 'homestay-plugin'); ?></label>
                    <select id="hb-status" name="status">
                        <option value=""><?php esc_html_e('Tất cả trạng thái', 'homestay-plugin'); ?></option>
                        <?php foreach ($statusLabels as $value => $label) : ?>
                            <option value="<?php echo esc_attr((string) $value); ?>" <?php selected($currentStatus, $value); ?>><?php echo esc_html($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </p>
                <p>
                    <label for="hb-payment"><?php esc_html_e('Thanh toán', 'homestay-plugin'); ?></label>
                    <select id="hb-payment" name="payment">
                        <option value=""><?php esc_html_e('Tất cả', 'homestay-plugin'); ?></option>
                        <option value="paid" <?php selected($filters['payment'], 'paid'); ?>><?php esc_html_e('Đã thanh toán', 'homestay-plugin'); ?></option>
                        <option value="unpaid" <?php selected($filters['payment'], 'unpaid'); ?>><?php esc_html_e('Chưa thanh toán', 'homestay-plugin'); ?></option>
                    </select>
                </p>
                <p>
                    <label for="hb-channel"><?php esc_html_e('Kênh bán', 'homestay-plugin'); ?></label>
                    <select id="hb-channel" name="saleChannelId">
                        <option value=""><?php esc_html_e('Tất cả kênh bán', 'homestay-plugin'); ?></option>
                        <?php foreach ($context['channelOptions'] as $channel) : ?>
                            <option value="<?php echo esc_attr((string) $channel['id']); ?>" <?php selected($filters['saleChannelId'], $channel['id']); ?>><?php echo esc_html($channel['label']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </p>

                <fieldset>
                    <legend><?php esc_html_e('Thời gian đặt', 'homestay-plugin'); ?></legend>
                    <div class="hb-period-controls" data-hb-period-controls hidden>
                        <button type="button" class="button button-secondary" data-hb-period-toggle aria-expanded="false" aria-controls="hb-created-period-popover"><?php esc_html_e('Chọn nhanh', 'homestay-plugin'); ?></button>
                        <div id="hb-created-period-popover" class="hb-period-popover" data-hb-period-popover role="dialog" aria-label="<?php esc_attr_e('Chọn nhanh thời gian đặt', 'homestay-plugin'); ?>" hidden>
                            <?php foreach (['all' => 'Toàn thời gian', 'today' => 'Hôm nay', 'yesterday' => 'Hôm qua', 'this_week' => 'Tuần này', 'last_week' => 'Tuần trước', 'this_month' => 'Tháng này', 'last_month' => 'Tháng trước', 'this_quarter' => 'Quý này', 'last_quarter' => 'Quý trước', 'custom' => 'Tùy chọn khoảng ngày'] as $value => $label) : ?>
                                <button type="button" class="button-link" data-hb-period="<?php echo esc_attr($value); ?>"><?php echo esc_html__($label, 'homestay-plugin'); ?></button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="hb-period-fallback" data-hb-period-fallback>
                        <label class="screen-reader-text" for="hb-created-preset"><?php esc_html_e('Khoảng thời gian đặt', 'homestay-plugin'); ?></label>
                        <select id="hb-created-preset" name="createdPreset">
                            <?php foreach (['all' => 'Toàn thời gian', 'today' => 'Hôm nay', 'yesterday' => 'Hôm qua', 'this_week' => 'Tuần này', 'last_week' => 'Tuần trước', 'this_month' => 'Tháng này', 'last_month' => 'Tháng trước', 'this_quarter' => 'Quý này', 'last_quarter' => 'Quý trước', 'custom' => 'Tùy chọn'] as $value => $label) : ?>
                                <option value="<?php echo esc_attr($value); ?>" <?php selected($filters['createdPreset'], $value); ?>><?php echo esc_html__($label, 'homestay-plugin'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="hb-period-custom-range" data-hb-period-range>
                        <label class="screen-reader-text" for="hb-created-from"><?php esc_html_e('Từ ngày đặt', 'homestay-plugin'); ?></label>
                        <input type="date" id="hb-created-from" name="createdFrom" value="<?php echo esc_attr($dateInput($filters['createdFrom'])); ?>">
                        <label class="screen-reader-text" for="hb-created-to"><?php esc_html_e('Đến ngày đặt', 'homestay-plugin'); ?></label>
                        <input type="date" id="hb-created-to" name="createdTo" value="<?php echo esc_attr($dateInput($filters['createdTo'])); ?>">
                    </div>
                </fieldset>

                <fieldset>
                    <legend><?php esc_html_e('Thời gian nhận', 'homestay-plugin'); ?></legend>
                    <input type="date" name="checkInFrom" value="<?php echo esc_attr($dateInput($filters['checkInFrom'])); ?>" aria-label="<?php esc_attr_e('Từ thời gian nhận', 'homestay-plugin'); ?>">
                    <input type="date" name="checkInTo" value="<?php echo esc_attr($dateInput($filters['checkInTo'])); ?>" aria-label="<?php esc_attr_e('Đến thời gian nhận', 'homestay-plugin'); ?>">
                </fieldset>
                <fieldset>
                    <legend><?php esc_html_e('Thời gian trả', 'homestay-plugin'); ?></legend>
                    <input type="date" name="checkOutFrom" value="<?php echo esc_attr($dateInput($filters['checkOutFrom'])); ?>" aria-label="<?php esc_attr_e('Từ thời gian trả', 'homestay-plugin'); ?>">
                    <input type="date" name="checkOutTo" value="<?php echo esc_attr($dateInput($filters['checkOutTo'])); ?>" aria-label="<?php esc_attr_e('Đến thời gian trả', 'homestay-plugin'); ?>">
                </fieldset>
                <?php submit_button(__('Áp dụng bộ lọc', 'homestay-plugin'), 'secondary', '', false); ?>
                <a class="button-link" href="<?php echo esc_url(Hotel_Booking_Admin::url()); ?>"><?php esc_html_e('Xóa bộ lọc', 'homestay-plugin'); ?></a>
            </form>
        </aside>

        <section class="hb-list-content">
            <div class="hb-list-toolbar">
                <ul class="subsubsub">
                    <li><a href="<?php echo esc_url($listUrl(['status' => null, 'paged' => 1])); ?>" class="<?php echo $currentStatus === null ? 'current' : ''; ?>"><?php esc_html_e('Tất cả', 'homestay-plugin'); ?> <span class="count">(<?php echo esc_html((string) array_sum($context['statusCounts'])); ?>)</span></a></li>
                    <?php foreach ($statusLabels as $value => $label) : ?>
                        <li> | <a href="<?php echo esc_url($listUrl(['status' => $value, 'paged' => 1])); ?>" class="<?php echo $currentStatus === $value ? 'current' : ''; ?>"><?php echo esc_html($label); ?> <span class="count">(<?php echo esc_html((string) ($context['statusCounts'][$value] ?? 0)); ?>)</span></a></li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($context['canExport']) : ?>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hb-export-form">
                        <input type="hidden" name="action" value="<?php echo esc_attr(Hotel_Booking_Bookings_Page::ACTION_EXPORT); ?>">
                        <?php foreach ($context['listUrlArgs'] as $name => $value) : ?>
                            <input type="hidden" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr((string) $value); ?>">
                        <?php endforeach; ?>
                        <?php wp_nonce_field(Hotel_Booking_Bookings_Page::ACTION_EXPORT); ?>
                        <button type="submit" class="button button-secondary"><?php esc_html_e('Xuất CSV', 'homestay-plugin'); ?></button>
                    </form>
                <?php endif; ?>
            </div>

            <div class="hb-table-scroll">
            <table class="wp-list-table widefat fixed striped hb-booking-list">
                <thead><tr>
                    <td class="manage-column column-cb check-column"><input type="checkbox" disabled aria-label="<?php esc_attr_e('Chọn tất cả', 'homestay-plugin'); ?>"></td>
                    <?php foreach (['code' => 'Mã đặt phòng', 'createdDate' => 'Thời gian đặt', 'customerName' => 'Khách hàng', 'saleChannel' => 'Kênh bán', 'checkInTime' => 'Thời gian nhận', 'checkOutTime' => 'Thời gian trả', 'total' => 'Tổng tiền'] as $column => $label) : ?>
                        <th scope="col" class="manage-column <?php echo esc_attr($sortClass($column)); ?>"><a href="<?php echo esc_url($sortUrl($column)); ?>"><span><?php echo esc_html__($label, 'homestay-plugin'); ?></span><span class="sorting-indicator"></span></a></th>
                    <?php endforeach; ?>
                </tr></thead>
                <tbody>
                <?php if ($context['rows'] === []) : ?>
                    <tr><td colspan="8"><?php echo $context['hasAnyData'] ? esc_html__('Không có đặt phòng nào khớp bộ lọc.', 'homestay-plugin') : esc_html__('Chưa có dữ liệu đặt phòng được đồng bộ.', 'homestay-plugin'); ?></td></tr>
                <?php else : ?>
                    <?php foreach ($context['rows'] as $row) : ?>
                        <?php
                        $isExpanded = $context['expandedUuid'] === $row['uuid'];
                        $rowUrl = $isExpanded ? $listUrl(['expanded' => null, 'tab' => null]) : $listUrl(['expanded' => $row['uuid'], 'tab' => 'overview']);
                        $customerId = $row['customerId'] ?? null;
                        $customer = $row['customerName'] !== '' ? $row['customerName'] : ($customerId === null ? '—' : sprintf(__('Khách #%d', 'homestay-plugin'), $customerId));
                        $channel = $row['saleChannelName'] !== '' ? $row['saleChannelName'] : ($row['saleChannelId'] === null ? '—' : sprintf(__('Kênh #%d', 'homestay-plugin'), $row['saleChannelId']));
                        ?>
                        <tr class="hb-booking-row <?php echo $isExpanded ? 'hb-booking-row--expanded' : ''; ?>" data-hb-row-url="<?php echo esc_url($rowUrl); ?>" tabindex="0" aria-expanded="<?php echo $isExpanded ? 'true' : 'false'; ?>">
                            <th scope="row" class="check-column"><input type="checkbox" disabled aria-label="<?php esc_attr_e('Chọn đặt phòng', 'homestay-plugin'); ?>"></th>
                            <td><strong><a class="hb-expand-toggle" href="<?php echo esc_url($rowUrl); ?>" aria-expanded="<?php echo $isExpanded ? 'true' : 'false'; ?>"><?php echo esc_html($row['code'] !== '' ? $row['code'] : __('(chưa có mã)', 'homestay-plugin')); ?></a></strong><span class="hb-row-status hb-status hb-status--<?php echo esc_attr($row['statusText']); ?>"><?php echo esc_html($statusLabels[$row['status']] ?? __('Không rõ', 'homestay-plugin')); ?></span></td>
                            <td><?php echo esc_html($row['createdDate'] ?? '—'); ?></td><td><?php echo esc_html($customer); ?></td><td><?php echo esc_html($channel); ?></td><td><?php echo esc_html($row['checkInTime'] ?? '—'); ?></td><td><?php echo esc_html($row['checkOutTime'] ?? '—'); ?></td><td class="hb-money-column"><?php echo esc_html(Hotel_Booking_Bookings_Page::money((float) $row['pricing']['total'])); ?></td>
                        </tr>
                        <?php if ($isExpanded && $context['expandedBooking'] !== null) : ?>
                            <?php $booking = $context['expandedBooking']; ?>
                            <tr class="hb-expanded-row"><td colspan="8"><div class="hb-expanded-panel">
                                <nav class="nav-tab-wrapper hb-detail-tabs" aria-label="<?php esc_attr_e('Chi tiết đặt phòng', 'homestay-plugin'); ?>">
                                    <?php foreach (['overview' => __('Tổng quan', 'homestay-plugin'), 'usage' => __('Chi tiết sử dụng', 'homestay-plugin'), 'payments' => __('Lịch sử thanh toán', 'homestay-plugin')] as $tab => $label) : ?><a class="nav-tab <?php echo $context['expandedTab'] === $tab ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url($listUrl(['expanded' => $row['uuid'], 'tab' => $tab])); ?>"><?php echo esc_html($label); ?></a><?php endforeach; ?>
                                </nav>
                                <?php if ($context['expandedTab'] === 'overview') : ?>
                                    <div class="hb-overview-grid">
                                        <div><span><?php esc_html_e('Khách hàng', 'homestay-plugin'); ?></span><strong><?php echo esc_html($booking['customerName'] !== '' ? $booking['customerName'] : $customer); ?></strong></div><div><span><?php esc_html_e('Nhân viên đặt', 'homestay-plugin'); ?></span><strong><?php echo esc_html($booking['createdByName'] ?? '—'); ?></strong></div><div><span><?php esc_html_e('Thời gian đặt', 'homestay-plugin'); ?></span><strong><?php echo esc_html($booking['createdDate'] ?? '—'); ?></strong></div><div><span><?php esc_html_e('Kênh bán', 'homestay-plugin'); ?></span><strong><?php echo esc_html($channel); ?></strong></div><div><span><?php esc_html_e('Số khách', 'homestay-plugin'); ?></span><strong><?php echo esc_html(sprintf(__('%1$d lớn, %2$d nhỏ', 'homestay-plugin'), (int) ($booking['adultQuantity'] ?? 0), (int) ($booking['childQuantity'] ?? 0))); ?></strong></div><div><span><?php esc_html_e('Thanh toán', 'homestay-plugin'); ?></span><strong><?php echo esc_html($booking['isCompletedPayment'] ? __('Đã hoàn tất', 'homestay-plugin') : __('Chưa hoàn tất', 'homestay-plugin')); ?></strong></div>
                                    </div>
                                    <div class="hb-totals"><span><?php esc_html_e('Tổng cộng', 'homestay-plugin'); ?> <strong><?php echo esc_html(Hotel_Booking_Bookings_Page::money((float) $booking['pricing']['total'])); ?></strong></span><span><?php esc_html_e('Đã thanh toán', 'homestay-plugin'); ?> <strong><?php echo esc_html(Hotel_Booking_Bookings_Page::money((float) $booking['pricing']['totalPayment'])); ?></strong></span></div>
                                <?php elseif ($context['expandedTab'] === 'usage') : ?>
                                    <table class="widefat striped hb-usage-table"><thead><tr><th><?php esc_html_e('Phòng / dịch vụ', 'homestay-plugin'); ?></th><th><?php esc_html_e('Loại', 'homestay-plugin'); ?></th><th><?php esc_html_e('Nhận phòng', 'homestay-plugin'); ?></th><th><?php esc_html_e('Trả phòng', 'homestay-plugin'); ?></th><th><?php esc_html_e('SL', 'homestay-plugin'); ?></th><th><?php esc_html_e('Đơn giá', 'homestay-plugin'); ?></th><th><?php esc_html_e('Thành tiền', 'homestay-plugin'); ?></th></tr></thead><tbody>
                                        <?php foreach ($booking['details'] as $line) : ?><tr><td><?php echo esc_html($line['roomName'] !== '' ? $line['roomName'] : ($line['roomId'] === null ? '—' : '#' . $line['roomId'])); ?></td><td><?php echo esc_html($context['productTypeLabels'][$line['productType']] ?? __('Không rõ', 'homestay-plugin')); ?></td><td><?php echo esc_html($line['checkInTime'] ?? '—'); ?></td><td><?php echo esc_html($line['checkOutTime'] ?? '—'); ?></td><td><?php echo esc_html(rtrim(rtrim(number_format((float) $line['quantity'], 2, '.', ''), '0'), '.')); ?></td><td><?php echo esc_html(Hotel_Booking_Bookings_Page::money((float) $line['price'])); ?></td><td><?php echo esc_html(Hotel_Booking_Bookings_Page::money((float) $line['subTotal'])); ?></td></tr><?php endforeach; ?>
                                        <?php if ($booking['details'] === []) : ?><tr><td colspan="7"><?php esc_html_e('Chưa có dòng chi tiết phòng hoặc dịch vụ.', 'homestay-plugin'); ?></td></tr><?php endif; ?>
                                    </tbody></table>
                                <?php else : ?>
                                    <div class="notice notice-info inline"><p><?php esc_html_e('Hiện chưa có khóa liên kết đáng tin cậy giữa Invoice và Order, vì vậy trang này chỉ hiển thị tổng đối soát của đặt phòng.', 'homestay-plugin'); ?></p></div>
                                    <div class="hb-totals"><span><?php esc_html_e('Khách cần trả', 'homestay-plugin'); ?> <strong><?php echo esc_html(Hotel_Booking_Bookings_Page::money((float) $booking['pricing']['total'])); ?></strong></span><span><?php esc_html_e('Khách đã trả', 'homestay-plugin'); ?> <strong><?php echo esc_html(Hotel_Booking_Bookings_Page::money((float) $booking['pricing']['totalPayment'])); ?></strong></span><span><?php esc_html_e('Còn cần trả', 'homestay-plugin'); ?> <strong><?php echo esc_html(Hotel_Booking_Bookings_Page::money(max(0, (float) $booking['pricing']['total'] - (float) $booking['pricing']['totalPayment']))); ?></strong></span></div>
                                <?php endif; ?>
                                <p class="hb-expanded-actions"><a class="button button-secondary" href="<?php echo esc_url(Hotel_Booking_Admin::url(Hotel_Booking_Admin::PAGE, array_merge($context['listUrlArgs'], ['booking' => $row['uuid']]))); ?>"><?php esc_html_e('Xem chi tiết đầy đủ', 'homestay-plugin'); ?></a><a href="<?php echo esc_url($listUrl(['expanded' => null, 'tab' => null])); ?>"><?php esc_html_e('Thu gọn', 'homestay-plugin'); ?></a></p>
                            </div></td></tr>
                        <?php endif; ?>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
            </div>

            <?php if ($context['totalPages'] > 1) : ?>
                <div class="tablenav bottom"><div class="tablenav-pages"><span class="displaying-num"><?php echo esc_html(sprintf(_n('%s đặt phòng', '%s đặt phòng', $context['total'], 'homestay-plugin'), number_format_i18n($context['total']))); ?></span><?php echo paginate_links(['base' => add_query_arg('paged', '%#%', Hotel_Booking_Admin::url(Hotel_Booking_Admin::PAGE, $context['listUrlArgs'])), 'format' => '', 'current' => $context['page'], 'total' => $context['totalPages'], 'prev_text' => '&laquo;', 'next_text' => '&raquo;']); ?></div></div>
            <?php endif; ?>
        </section>
    </div>
</div>
