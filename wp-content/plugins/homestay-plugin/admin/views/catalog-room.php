<?php
/**
 * Sửa một phòng và bảng ca của nó.
 *
 * $context['room'] tới từ Hotel_Booking_Site_Catalog_Admin_Repository nên chứa cả ca đã
 * tắt (kèm cột active) — không thì ô "Đang bán" không có gì để đọc, và bấm Lưu một cái là
 * tắt sạch toàn bộ ca của phòng (task-12-addendum.md mục A11, liên quan trực tiếp A1).
 *
 * Cột "Thứ tự" cho sửa được sortOrder: đây là cột quyết định "liền kề", không phải giờ
 * giấc (task-12-addendum.md mục A5) — save_slots() sắp lại theo giá trị này rồi đánh số
 * 1..N liên tục.
 *
 * @var array<string,mixed> $context
 */
defined('ABSPATH') || exit;

$room = $context['room'];
if (!is_array($room)) {
    echo '<div class="wrap"><p>' . esc_html__('Không tìm thấy phòng.', 'homestay-plugin') . '</p></div>';
    return;
}
$clock = static fn(int $minute): string => sprintf('%02d:%02d', intdiv($minute, 60) % 24, $minute % 60);
$roomActive = (int) $room['active'] === 1;
?>
<div class="wrap hotel-booking-catalog">
    <h1>
        <?php echo esc_html($room['name']); ?>
        <?php if (!$roomActive) : ?>
            <span class="hotel-booking-inactive-label"><?php esc_html_e('(Đã tắt)', 'homestay-plugin'); ?></span>
        <?php endif; ?>
    </h1>
    <p><a href="<?php echo esc_url($context['catalogUrl']); ?>">&larr; <?php esc_html_e('Quay lại danh mục', 'homestay-plugin'); ?></a></p>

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

    <form method="post" action="<?php echo esc_url($context['actionUrl']); ?>">
        <input type="hidden" name="action" value="<?php echo esc_attr(Hotel_Booking_Catalog_Page::ACTION_SAVE_ROOM); ?>">
        <input type="hidden" name="roomId" value="<?php echo esc_attr((string) $room['id']); ?>">
        <?php wp_nonce_field(Hotel_Booking_Catalog_Page::ACTION_SAVE_ROOM, $context['nonce']); ?>

        <table class="form-table">
            <tr>
                <th><label for="hb-room-name"><?php esc_html_e('Tên phòng', 'homestay-plugin'); ?></label></th>
                <td><input id="hb-room-name" name="name" type="text" class="regular-text" value="<?php echo esc_attr($room['name']); ?>"></td>
            </tr>
            <tr>
                <th><label for="hb-room-accent"><?php esc_html_e('Màu nhận diện', 'homestay-plugin'); ?></label></th>
                <td>
                    <input id="hb-room-accent" name="accentColor" type="text" placeholder="#1a73e8" value="<?php echo esc_attr((string) $room['accentColor']); ?>">
                    <p class="description"><?php esc_html_e('Mã màu hex, ví dụ #1a73e8. Để trống nếu không cần màu riêng.', 'homestay-plugin'); ?></p>
                </td>
            </tr>
            <tr>
                <th><label for="hb-room-kv"><?php esc_html_e('Mã hạng phòng KiotViet', 'homestay-plugin'); ?></label></th>
                <td>
                    <input id="hb-room-kv" name="kiotvietRoomClassId" type="number" min="0" value="<?php echo esc_attr((string) $room['kiotvietRoomClassId']); ?>">
                    <p class="description"><?php esc_html_e('Để trống thì phòng không xuất hiện trên bảng đặt phòng — thà không bán còn hơn bán rồi không đẩy được đơn.', 'homestay-plugin'); ?></p>
                </td>
            </tr>
            <tr>
                <th><label for="hb-room-order"><?php esc_html_e('Thứ tự hiển thị', 'homestay-plugin'); ?></label></th>
                <td><input id="hb-room-order" name="sortOrder" type="number" value="<?php echo esc_attr((string) $room['sortOrder']); ?>"></td>
            </tr>
            <tr>
                <th><?php esc_html_e('Đang bán', 'homestay-plugin'); ?></th>
                <td><label><input name="active" type="checkbox" value="1" <?php checked($room['active'], 1); ?>> <?php esc_html_e('Nhận đặt phòng', 'homestay-plugin'); ?></label></td>
            </tr>
        </table>
        <?php submit_button(__('Lưu phòng', 'homestay-plugin')); ?>
    </form>

    <h2><?php esc_html_e('Khung giờ', 'homestay-plugin'); ?></h2>
    <p class="description"><?php esc_html_e('Cột "Thứ tự" quyết định thế nào là "liền kề". Hai khung giờ chỉ được tính combo khi đứng cạnh nhau theo thứ tự này, bất kể giờ giấc. Lưu sẽ đánh số lại toàn bộ theo đúng thứ tự bạn nhập.', 'homestay-plugin'); ?></p>

    <form method="post" action="<?php echo esc_url($context['actionUrl']); ?>">
        <input type="hidden" name="action" value="<?php echo esc_attr(Hotel_Booking_Catalog_Page::ACTION_SAVE_SLOTS); ?>">
        <input type="hidden" name="roomId" value="<?php echo esc_attr((string) $room['id']); ?>">
        <?php wp_nonce_field(Hotel_Booking_Catalog_Page::ACTION_SAVE_SLOTS, $context['nonce']); ?>

        <table class="widefat striped">
            <thead>
                <tr>
                    <th><?php esc_html_e('Thứ tự', 'homestay-plugin'); ?></th>
                    <th><?php esc_html_e('Nhãn', 'homestay-plugin'); ?></th>
                    <th><?php esc_html_e('Bắt đầu (phút từ 00:00)', 'homestay-plugin'); ?></th>
                    <th><?php esc_html_e('Kết thúc (phút từ 00:00)', 'homestay-plugin'); ?></th>
                    <th><?php esc_html_e('Giá', 'homestay-plugin'); ?></th>
                    <th><?php esc_html_e('Qua đêm', 'homestay-plugin'); ?></th>
                    <th><?php esc_html_e('Đang bán', 'homestay-plugin'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($room['slots'] as $slot) : ?>
                    <?php $id = (string) $slot['id']; ?>
                    <tr class="<?php echo esc_attr((int) $slot['active'] === 1 ? '' : 'hotel-booking-inactive'); ?>">
                        <td><input name="slots[<?php echo esc_attr($id); ?>][sortOrder]" type="number" value="<?php echo esc_attr((string) $slot['sortOrder']); ?>"></td>
                        <td><input name="slots[<?php echo esc_attr($id); ?>][label]" type="text" value="<?php echo esc_attr($slot['label']); ?>"></td>
                        <td>
                            <input name="slots[<?php echo esc_attr($id); ?>][startMinute]" type="number" min="0" max="1439" value="<?php echo esc_attr((string) $slot['startMinute']); ?>">
                            <code><?php echo esc_html($clock($slot['startMinute'])); ?></code>
                        </td>
                        <td>
                            <input name="slots[<?php echo esc_attr($id); ?>][endMinute]" type="number" min="0" max="1439" value="<?php echo esc_attr((string) $slot['endMinute']); ?>">
                            <code><?php echo esc_html($clock($slot['endMinute'])); ?></code>
                        </td>
                        <td><input name="slots[<?php echo esc_attr($id); ?>][price]" type="text" value="<?php echo esc_attr($slot['price']); ?>"></td>
                        <td><input name="slots[<?php echo esc_attr($id); ?>][isOvernight]" type="checkbox" value="1" <?php checked($slot['isOvernight'], 1); ?>></td>
                        <td>
                            <input name="slots[<?php echo esc_attr($id); ?>][active]" type="checkbox" value="1" <?php checked($slot['active'], 1); ?>>
                            <?php if ((int) $slot['active'] !== 1) : ?>
                                <span class="hotel-booking-inactive-label"><?php esc_html_e('(Đã tắt)', 'homestay-plugin'); ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php submit_button(__('Lưu khung giờ', 'homestay-plugin')); ?>
    </form>
</div>
