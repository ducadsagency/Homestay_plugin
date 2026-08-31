<?php
/**
 * Cây cơ sở và phòng.
 *
 * Dữ liệu tới từ Hotel_Booking_Site_Catalog_Admin_Repository nên bao gồm cả cơ sở/phòng
 * đã tắt — phải hiện rõ trạng thái đó, không thì admin không biết đường vào để bật lại
 * (task-12-addendum.md mục A11).
 *
 * @var array<string,mixed> $context
 */
defined('ABSPATH') || exit;
?>
<div class="wrap hotel-booking-catalog">
    <h1><?php esc_html_e('Cơ sở & Phòng', 'homestay-plugin'); ?></h1>

    <h2 class="nav-tab-wrapper">
        <a href="<?php echo esc_url($context['catalogUrl']); ?>" class="nav-tab nav-tab-active"><?php esc_html_e('Danh mục', 'homestay-plugin'); ?></a>
        <a href="<?php echo esc_url($context['comboUrl']); ?>" class="nav-tab"><?php esc_html_e('Quy tắc combo', 'homestay-plugin'); ?></a>
    </h2>

    <?php if ($context['errors'] !== []) : ?>
        <div class="notice notice-error">
            <ul class="hotel-booking-catalog__errors">
                <?php foreach ($context['errors'] as $error) : ?>
                    <li><?php echo esc_html($error); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($context['notice'] !== '') : ?>
        <div class="notice notice-success"><p><?php echo esc_html($context['notice']); ?></p></div>
    <?php endif; ?>

    <?php if ($context['tree'] === []) : ?>
        <p><?php esc_html_e('Chưa có cơ sở nào. Hãy tải lại trang. Nếu vẫn trống, kiểm tra tuỳ chọn hotel_booking_site_seeded trong cơ sở dữ liệu: nếu nó đang mắc ở giá trị "running" thì lần nạp dữ liệu trước đã dừng giữa chừng.', 'homestay-plugin'); ?></p>
    <?php endif; ?>

    <?php foreach ($context['tree'] as $node) : ?>
        <?php $branchActive = (int) $node['branch']['active'] === 1; ?>
        <h2 class="<?php echo esc_attr($branchActive ? '' : 'hotel-booking-inactive'); ?>">
            <?php echo esc_html($node['branch']['name']); ?>
            <?php if (!$branchActive) : ?>
                <span class="hotel-booking-inactive-label"><?php esc_html_e('(Đã tắt)', 'homestay-plugin'); ?></span>
            <?php endif; ?>
        </h2>
        <table class="widefat striped">
            <thead>
                <tr>
                    <th><?php esc_html_e('Phòng', 'homestay-plugin'); ?></th>
                    <th><?php esc_html_e('Số khung giờ', 'homestay-plugin'); ?></th>
                    <th><?php esc_html_e('Mã hạng phòng KiotViet', 'homestay-plugin'); ?></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($node['rooms'] as $room) : ?>
                    <?php $roomActive = (int) $room['active'] === 1; ?>
                    <tr class="<?php echo esc_attr($roomActive ? '' : 'hotel-booking-inactive'); ?>">
                        <td>
                            <strong><?php echo esc_html($room['name']); ?></strong>
                            <?php if (!$roomActive) : ?>
                                <span class="hotel-booking-inactive-label"><?php esc_html_e('(Đã tắt)', 'homestay-plugin'); ?></span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo esc_html((string) count($room['slots'])); ?></td>
                        <td>
                            <?php if ($room['kiotvietRoomClassId'] > 0) : ?>
                                <?php echo esc_html((string) $room['kiotvietRoomClassId']); ?>
                            <?php else : ?>
                                <span class="hotel-booking-warning"><?php esc_html_e('Chưa map — phòng bị ẩn khỏi bảng đặt', 'homestay-plugin'); ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <a href="<?php echo esc_url(add_query_arg('room', $room['id'], $context['catalogUrl'])); ?>" class="button">
                                <?php esc_html_e('Sửa', 'homestay-plugin'); ?>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endforeach; ?>
</div>
