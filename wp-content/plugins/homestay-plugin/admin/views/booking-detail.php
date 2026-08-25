<?php
/**
 * Chi tiết một đặt phòng.
 *
 * @var array<string,mixed> $context
 */
defined('ABSPATH') || exit;

$booking = $context['booking'];
?>
<div class="wrap hotel-booking-admin">
    <h1 class="wp-heading-inline">
        <?php echo esc_html($booking === null
            ? __('Không tìm thấy đặt phòng', 'homestay-plugin')
            : sprintf(__('Đặt phòng %s', 'homestay-plugin'), $booking['code'] !== '' ? $booking['code'] : $context['uuid'])); ?>
    </h1>
    <a class="page-title-action" href="<?php echo esc_url(Hotel_Booking_Admin::url()); ?>">
        <?php esc_html_e('Quay lại danh sách', 'homestay-plugin'); ?>
    </a>
    <hr class="wp-header-end">

    <?php if (isset($_GET['hb_resynced'])) : ?>
        <div class="notice notice-<?php echo $_GET['hb_resynced'] === '1' ? 'success' : 'error'; ?> is-dismissible">
            <p>
                <?php echo $_GET['hb_resynced'] === '1'
                    ? esc_html__('Đã đọc lại đặt phòng từ KiotViet.', 'homestay-plugin')
                    : esc_html__('Đọc lại thất bại. Xem lỗi gần nhất ở trang Vận hành.', 'homestay-plugin'); ?>
            </p>
        </div>
    <?php endif; ?>

    <?php if ($booking === null) : ?>
        <p>
            <?php esc_html_e('Bản sao trong cơ sở dữ liệu chưa có đặt phòng này. Có thể nó vừa được tạo và webhook chưa về, hoặc uuid không đúng.', 'homestay-plugin'); ?>
        </p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="<?php echo esc_attr($context['resyncAction']); ?>">
            <input type="hidden" name="uuid" value="<?php echo esc_attr($context['uuid']); ?>">
            <?php wp_nonce_field($context['resyncAction']); ?>
            <?php submit_button(__('Thử đọc từ KiotViet', 'homestay-plugin'), 'primary', 'submit', false); ?>
        </form>
    </div>
    <?php return; ?>
    <?php endif; ?>

    <div class="hb-summary">
        <div class="hb-card">
            <span class="hb-card__label"><?php esc_html_e('Trạng thái', 'homestay-plugin'); ?></span>
            <span class="hb-card__value">
                <span class="hb-status hb-status--<?php echo esc_attr($booking['statusText']); ?>">
                    <?php echo esc_html($context['statusLabels'][$booking['status']] ?? __('Không rõ', 'homestay-plugin')); ?>
                </span>
            </span>
        </div>
        <div class="hb-card">
            <span class="hb-card__label"><?php esc_html_e('Tổng tiền', 'homestay-plugin'); ?></span>
            <span class="hb-card__value"><?php echo esc_html(Hotel_Booking_Bookings_Page::money((float) $booking['pricing']['total'])); ?></span>
        </div>
        <div class="hb-card">
            <span class="hb-card__label"><?php esc_html_e('Đã thanh toán', 'homestay-plugin'); ?></span>
            <span class="hb-card__value"><?php echo esc_html(Hotel_Booking_Bookings_Page::money((float) $booking['pricing']['totalPayment'])); ?></span>
        </div>
        <div class="hb-card">
            <span class="hb-card__label"><?php esc_html_e('Số khách', 'homestay-plugin'); ?></span>
            <span class="hb-card__value">
                <?php echo esc_html(sprintf(
                    /* translators: 1: người lớn, 2: trẻ em */
                    __('%1$d lớn · %2$d nhỏ', 'homestay-plugin'),
                    (int) ($booking['adultQuantity'] ?? 0),
                    (int) ($booking['childQuantity'] ?? 0)
                )); ?>
            </span>
        </div>
    </div>

    <h2><?php esc_html_e('Thông tin chung', 'homestay-plugin'); ?></h2>
    <table class="widefat striped">
        <tbody>
            <tr><th style="width:220px"><?php esc_html_e('Mã đặt phòng', 'homestay-plugin'); ?></th><td><?php echo esc_html($booking['code'] !== '' ? $booking['code'] : '—'); ?></td></tr>
            <tr><th><?php esc_html_e('uuid', 'homestay-plugin'); ?></th><td><code><?php echo esc_html($booking['uuid']); ?></code></td></tr>
            <tr><th><?php esc_html_e('Chi nhánh', 'homestay-plugin'); ?></th><td><?php echo esc_html((string) $booking['branchId']); ?></td></tr>
            <tr><th><?php esc_html_e('Kênh bán', 'homestay-plugin'); ?></th><td><?php echo esc_html($booking['saleChannelId'] === null ? '—' : (string) $booking['saleChannelId']); ?></td></tr>
            <tr><th><?php esc_html_e('Ngày tạo', 'homestay-plugin'); ?></th><td><?php echo esc_html($booking['createdDate'] ?? '—'); ?></td></tr>
            <tr><th><?php esc_html_e('Cập nhật lần cuối', 'homestay-plugin'); ?></th><td><?php echo esc_html($booking['modifiedDate'] ?? '—'); ?></td></tr>
            <tr><th><?php esc_html_e('Thời gian thanh toán', 'homestay-plugin'); ?></th><td><?php echo esc_html($booking['purchaseDate'] ?? '—'); ?></td></tr>
            <tr>
                <th><?php esc_html_e('Hoàn tất thanh toán', 'homestay-plugin'); ?></th>
                <td><?php echo $booking['isCompletedPayment'] === null
                    ? '—'
                    : esc_html($booking['isCompletedPayment'] ? __('Rồi', 'homestay-plugin') : __('Chưa', 'homestay-plugin')); ?></td>
            </tr>
            <?php if ($booking['historyNote'] !== '') : ?>
                <tr><th><?php esc_html_e('Ghi chú', 'homestay-plugin'); ?></th><td><?php echo esc_html($booking['historyNote']); ?></td></tr>
            <?php endif; ?>
        </tbody>
    </table>

    <h2><?php esc_html_e('Chi tiết phòng và phụ phí', 'homestay-plugin'); ?></h2>
    <?php if ($booking['details'] === []) : ?>
        <p><?php esc_html_e('Bản sao chưa có dòng chi tiết nào. Bấm đọc lại từ KiotViet ở cuối trang.', 'homestay-plugin'); ?></p>
    <?php else : ?>
        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th><?php esc_html_e('Loại', 'homestay-plugin'); ?></th>
                    <th><?php esc_html_e('Phòng', 'homestay-plugin'); ?></th>
                    <th><?php esc_html_e('Lưu trú', 'homestay-plugin'); ?></th>
                    <th><?php esc_html_e('Nhận phòng', 'homestay-plugin'); ?></th>
                    <th><?php esc_html_e('Trả phòng', 'homestay-plugin'); ?></th>
                    <th><?php esc_html_e('SL', 'homestay-plugin'); ?></th>
                    <th><?php esc_html_e('Đơn giá', 'homestay-plugin'); ?></th>
                    <th><?php esc_html_e('Thành tiền', 'homestay-plugin'); ?></th>
                    <th><?php esc_html_e('Trạng thái', 'homestay-plugin'); ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($booking['details'] as $line) : ?>
                <tr<?php echo $line['parentUuid'] !== null ? ' class="hb-child-line"' : ''; ?>>
                    <td><?php echo esc_html($context['productTypeLabels'][$line['productType']] ?? __('Không rõ', 'homestay-plugin')); ?></td>
                    <td><?php echo esc_html($line['roomName'] !== '' ? $line['roomName'] : ($line['roomId'] === null ? '—' : '#' . $line['roomId'])); ?></td>
                    <td><?php echo esc_html($context['counterTypeLabels'][$line['counterType']] ?? '—'); ?></td>
                    <td><?php echo esc_html($line['checkInTime'] ?? '—'); ?></td>
                    <td><?php echo esc_html($line['checkOutTime'] ?? '—'); ?></td>
                    <td><?php echo esc_html(rtrim(rtrim(number_format((float) $line['quantity'], 2, '.', ''), '0'), '.')); ?></td>
                    <td><?php echo esc_html(Hotel_Booking_Bookings_Page::money((float) $line['price'])); ?></td>
                    <td><?php echo esc_html(Hotel_Booking_Bookings_Page::money((float) $line['subTotal'])); ?></td>
                    <td>
                        <span class="hb-status hb-status--<?php echo esc_attr($line['statusText']); ?>">
                            <?php echo esc_html($context['detailStatusLabels'][$line['status']] ?? __('Không rõ', 'homestay-plugin')); ?>
                        </span>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <h2><?php esc_html_e('Món mua thêm', 'homestay-plugin'); ?></h2>
    <?php if ($booking['addonLines'] === []) : ?>
        <p><?php esc_html_e('Khách không chọn món mua thêm.', 'homestay-plugin'); ?></p>
    <?php else : ?>
        <div class="notice notice-warning inline">
            <p>
                <strong><?php esc_html_e('Chưa nằm trong đặt phòng KiotViet.', 'homestay-plugin'); ?></strong>
                <?php esc_html_e('Tài liệu KiotViet chưa công bố cách thêm dòng sản phẩm vào đặt phòng, nên plugin chỉ lưu lựa chọn của khách ở phía WordPress. Bộ phận vận hành phải tự nhập những món này vào KiotViet.', 'homestay-plugin'); ?>
            </p>
        </div>
        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th><?php esc_html_e('Mã sản phẩm', 'homestay-plugin'); ?></th>
                    <th><?php esc_html_e('Số lượng', 'homestay-plugin'); ?></th>
                    <th><?php esc_html_e('Đơn giá', 'homestay-plugin'); ?></th>
                    <th><?php esc_html_e('Thành tiền', 'homestay-plugin'); ?></th>
                    <th><?php esc_html_e('Tình trạng đồng bộ', 'homestay-plugin'); ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($booking['addonLines'] as $addon) : ?>
                <tr>
                    <td><?php echo esc_html($addon['productId'] === null ? '—' : (string) $addon['productId']); ?></td>
                    <td><?php echo esc_html((string) $addon['quantity']); ?></td>
                    <td><?php echo esc_html(Hotel_Booking_Bookings_Page::money((float) $addon['unitPrice'])); ?></td>
                    <td><?php echo esc_html(Hotel_Booking_Bookings_Page::money((float) $addon['lineTotal'])); ?></td>
                    <td><span class="hb-pending"><?php echo esc_html($addon['syncState']); ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <?php if ($booking['attachments'] !== []) : ?>
        <h2><?php esc_html_e('Tệp đính kèm', 'homestay-plugin'); ?></h2>
        <ul>
        <?php foreach ($booking['attachments'] as $attachment) : ?>
            <li>
                <a href="<?php echo esc_url($attachment['attachmentUrl']); ?>" target="_blank" rel="noopener noreferrer">
                    <?php echo esc_html($attachment['fileName'] !== '' ? $attachment['fileName'] : $attachment['attachmentUrl']); ?>
                </a>
            </li>
        <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <h2><?php esc_html_e('Đối soát', 'homestay-plugin'); ?></h2>
    <table class="widefat striped">
        <tbody>
            <tr><th style="width:220px"><?php esc_html_e('Tạm tính', 'homestay-plugin'); ?></th><td><?php echo esc_html(Hotel_Booking_Bookings_Page::money((float) $booking['pricing']['subTotal'])); ?></td></tr>
            <tr><th><?php esc_html_e('Giảm giá', 'homestay-plugin'); ?></th><td><?php echo esc_html(Hotel_Booking_Bookings_Page::money((float) $booking['pricing']['discount'])); ?></td></tr>
            <tr><th><?php esc_html_e('Thu khác', 'homestay-plugin'); ?></th><td><?php echo esc_html(Hotel_Booking_Bookings_Page::money((float) $booking['pricing']['surcharge'])); ?></td></tr>
            <tr><th><?php esc_html_e('Tổng cộng', 'homestay-plugin'); ?></th><td><strong><?php echo esc_html(Hotel_Booking_Bookings_Page::money((float) $booking['pricing']['total'])); ?></strong></td></tr>
        </tbody>
    </table>

    <h2><?php esc_html_e('Thao tác', 'homestay-plugin'); ?></h2>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="<?php echo esc_attr($context['resyncAction']); ?>">
        <input type="hidden" name="uuid" value="<?php echo esc_attr($booking['uuid']); ?>">
        <?php wp_nonce_field($context['resyncAction']); ?>
        <?php submit_button(__('Đọc lại từ KiotViet', 'homestay-plugin'), 'secondary', 'submit', false); ?>
        <p class="description">
            <?php esc_html_e('Tải lại đặt phòng này từ KiotViet và cập nhật bản sao. Không thay đổi gì trên KiotViet — muốn sửa hoặc huỷ đặt phòng thì thao tác trực tiếp trên KiotViet.', 'homestay-plugin'); ?>
        </p>
    </form>
</div>
