<?php
/**
 * Quy tắc combo: mặc định toàn hệ thống và các override.
 *
 * @var array<string,mixed> $context
 */
defined('ABSPATH') || exit;

/** Nhãn phạm vi đã dịch — cột "Phạm vi" không được hiện slug thô (task-12-addendum.md A9). */
$scopeLabel = static fn(string $scope): string => match ($scope) {
    Hotel_Booking_Combo_Pricer::SCOPE_GLOBAL => __('Toàn hệ thống', 'homestay-plugin'),
    Hotel_Booking_Combo_Pricer::SCOPE_BRANCH => __('Cơ sở', 'homestay-plugin'),
    Hotel_Booking_Combo_Pricer::SCOPE_ROOM => __('Phòng', 'homestay-plugin'),
    default => $scope,
};

/**
 * Cắt số 0 thừa ở phần thập phân, KHÔNG dựa vào việc chuỗi có dấu chấm hay không — nếu một
 * ngày nào đó giá trị tới không có dấu chấm thì rtrim("100","0") sẽ ra "1" (task-12-addendum.md A10).
 */
$formatPercent = static function (string $value): string {
    if (!str_contains($value, '.')) {
        return $value;
    }
    return rtrim(rtrim($value, '0'), '.');
};
?>
<div class="wrap hotel-booking-catalog">
    <h1><?php esc_html_e('Cơ sở & Phòng', 'homestay-plugin'); ?></h1>

    <h2 class="nav-tab-wrapper">
        <a href="<?php echo esc_url($context['catalogUrl']); ?>" class="nav-tab"><?php esc_html_e('Danh mục', 'homestay-plugin'); ?></a>
        <a href="<?php echo esc_url($context['comboUrl']); ?>" class="nav-tab nav-tab-active"><?php esc_html_e('Quy tắc combo', 'homestay-plugin'); ?></a>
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

    <p class="description">
        <?php esc_html_e('Tra theo tầng: tìm mức của phòng trước, hết mới xuống cơ sở, rồi mới tới mặc định. Trong mỗi tầng lấy dòng có số khung giờ lớn nhất mà không vượt quá số ca khách chọn.', 'homestay-plugin'); ?>
    </p>

    <table class="widefat striped">
        <thead>
            <tr>
                <th><?php esc_html_e('Phạm vi', 'homestay-plugin'); ?></th>
                <th><?php esc_html_e('Áp cho', 'homestay-plugin'); ?></th>
                <th><?php esc_html_e('Số khung giờ', 'homestay-plugin'); ?></th>
                <th><?php esc_html_e('Giảm (%)', 'homestay-plugin'); ?></th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($context['rules'] as $rule) : ?>
                <tr>
                    <td><?php echo esc_html($scopeLabel($rule['scope'])); ?></td>
                    <td><?php echo esc_html($rule['refId'] === 0 ? __('Toàn hệ thống', 'homestay-plugin') : '#' . $rule['refId']); ?></td>
                    <td><?php echo esc_html((string) $rule['slotCount']); ?></td>
                    <td><?php echo esc_html($formatPercent($rule['discountPercent'])); ?></td>
                    <td>
                        <form method="post" action="<?php echo esc_url($context['actionUrl']); ?>" class="hotel-booking-catalog__inline-form">
                            <input type="hidden" name="action" value="<?php echo esc_attr(Hotel_Booking_Catalog_Page::ACTION_DELETE_COMBO); ?>">
                            <input type="hidden" name="id" value="<?php echo esc_attr((string) $rule['id']); ?>">
                            <?php wp_nonce_field(Hotel_Booking_Catalog_Page::ACTION_DELETE_COMBO, $context['deleteNonce']); ?>
                            <button type="submit" class="button-link-delete"><?php esc_html_e('Xoá', 'homestay-plugin'); ?></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <h2><?php esc_html_e('Thêm hoặc sửa một mức', 'homestay-plugin'); ?></h2>
    <form method="post" action="<?php echo esc_url($context['actionUrl']); ?>">
        <input type="hidden" name="action" value="<?php echo esc_attr(Hotel_Booking_Catalog_Page::ACTION_SAVE_COMBO); ?>">
        <?php wp_nonce_field(Hotel_Booking_Catalog_Page::ACTION_SAVE_COMBO, $context['nonce']); ?>
        <table class="form-table">
            <tr>
                <th><label for="hb-combo-scope"><?php esc_html_e('Phạm vi', 'homestay-plugin'); ?></label></th>
                <td>
                    <select id="hb-combo-scope" name="rules[0][scope]">
                        <option value="<?php echo esc_attr(Hotel_Booking_Combo_Pricer::SCOPE_GLOBAL); ?>"><?php esc_html_e('Toàn hệ thống', 'homestay-plugin'); ?></option>
                        <option value="<?php echo esc_attr(Hotel_Booking_Combo_Pricer::SCOPE_BRANCH); ?>"><?php esc_html_e('Một cơ sở', 'homestay-plugin'); ?></option>
                        <option value="<?php echo esc_attr(Hotel_Booking_Combo_Pricer::SCOPE_ROOM); ?>"><?php esc_html_e('Một phòng', 'homestay-plugin'); ?></option>
                    </select>
                </td>
            </tr>
            <tr>
                <th><label for="hb-combo-ref"><?php esc_html_e('Mã cơ sở hoặc phòng', 'homestay-plugin'); ?></label></th>
                <td>
                    <input id="hb-combo-ref" name="rules[0][refId]" type="number" min="0" value="0">
                    <p class="description"><?php esc_html_e('Bỏ qua khi chọn phạm vi toàn hệ thống. Phải là mã cơ sở/phòng có thật, mã sai sẽ bị từ chối.', 'homestay-plugin'); ?></p>
                </td>
            </tr>
            <tr>
                <th><label for="hb-combo-count"><?php esc_html_e('Số khung giờ liền kề', 'homestay-plugin'); ?></label></th>
                <td><input id="hb-combo-count" name="rules[0][slotCount]" type="number" min="2" max="8" value="2"></td>
            </tr>
            <tr>
                <th><label for="hb-combo-percent"><?php esc_html_e('Phần trăm giảm', 'homestay-plugin'); ?></label></th>
                <td><input id="hb-combo-percent" name="rules[0][discountPercent]" type="text" inputmode="decimal" min="0" max="100" step="0.01" value="25">
                <p class="description"><?php esc_html_e('Từ 0 đến 100. HTML chỉ là tiện nghi — máy chủ vẫn kiểm lại.', 'homestay-plugin'); ?></p>
                </td>
            </tr>
        </table>
        <?php submit_button(__('Lưu quy tắc', 'homestay-plugin')); ?>
    </form>
</div>
