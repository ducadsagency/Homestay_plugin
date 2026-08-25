<?php
/**
 * Khung HTML của demo đặt phòng.
 *
 * Chỉ render phần vỏ và bước đầu tiên. Toàn bộ phần còn lại do JavaScript dựng sau khi
 * gọi REST API, đúng như cách một frontend độc lập sẽ làm.
 *
 * @var array<string,mixed> $context
 */
defined('ABSPATH') || exit;
?>
<div class="hb-demo" id="<?php echo esc_attr($context['domId']); ?>"
     data-preset-branch="<?php echo esc_attr((string) $context['presetBranch']); ?>">

    <noscript>
        <p class="hb-demo__notice hb-demo__notice--warning">
            <?php esc_html_e('Phần đặt phòng cần JavaScript để hoạt động.', 'homestay-plugin'); ?>
        </p>
    </noscript>

    <h2 class="hb-demo__title"><?php echo esc_html($context['title']); ?></h2>

    <ol class="hb-demo__steps" data-hb-steps>
        <li class="hb-demo__step is-current" data-step="context"><?php esc_html_e('Chọn thời gian', 'homestay-plugin'); ?></li>
        <li class="hb-demo__step" data-step="rooms"><?php esc_html_e('Chọn phòng', 'homestay-plugin'); ?></li>
        <li class="hb-demo__step" data-step="extras"><?php esc_html_e('Món thêm', 'homestay-plugin'); ?></li>
        <li class="hb-demo__step" data-step="guest"><?php esc_html_e('Thông tin', 'homestay-plugin'); ?></li>
        <li class="hb-demo__step" data-step="done"><?php esc_html_e('Xác nhận', 'homestay-plugin'); ?></li>
    </ol>

    <div class="hb-demo__alert" data-hb-alert hidden role="alert"></div>

    <section class="hb-demo__panel" data-hb-panel="context">
        <div class="hb-demo__grid">
            <p class="hb-demo__field">
                <label for="<?php echo esc_attr($context['domId']); ?>-branch"><?php esc_html_e('Chi nhánh', 'homestay-plugin'); ?></label>
                <select id="<?php echo esc_attr($context['domId']); ?>-branch" data-hb-branch>
                    <option value=""><?php esc_html_e('Đang tải…', 'homestay-plugin'); ?></option>
                </select>
            </p>
            <p class="hb-demo__field">
                <label for="<?php echo esc_attr($context['domId']); ?>-counter"><?php esc_html_e('Hình thức lưu trú', 'homestay-plugin'); ?></label>
                <select id="<?php echo esc_attr($context['domId']); ?>-counter" data-hb-counter>
                    <option value="2"><?php esc_html_e('Theo ngày', 'homestay-plugin'); ?></option>
                    <option value="3"><?php esc_html_e('Theo đêm', 'homestay-plugin'); ?></option>
                    <option value="1"><?php esc_html_e('Theo giờ', 'homestay-plugin'); ?></option>
                </select>
            </p>
            <p class="hb-demo__field">
                <label for="<?php echo esc_attr($context['domId']); ?>-checkin"><?php esc_html_e('Nhận phòng', 'homestay-plugin'); ?></label>
                <input type="datetime-local" id="<?php echo esc_attr($context['domId']); ?>-checkin" data-hb-checkin>
            </p>
            <p class="hb-demo__field">
                <label for="<?php echo esc_attr($context['domId']); ?>-checkout"><?php esc_html_e('Trả phòng', 'homestay-plugin'); ?></label>
                <input type="datetime-local" id="<?php echo esc_attr($context['domId']); ?>-checkout" data-hb-checkout>
            </p>
        </div>
        <p class="hb-demo__actions">
            <button type="button" class="hb-demo__button" data-hb-search>
                <?php esc_html_e('Tìm phòng trống', 'homestay-plugin'); ?>
            </button>
        </p>
    </section>

    <section class="hb-demo__panel" data-hb-panel="rooms" hidden></section>
    <section class="hb-demo__panel" data-hb-panel="extras" hidden></section>
    <section class="hb-demo__panel" data-hb-panel="guest" hidden></section>
    <section class="hb-demo__panel" data-hb-panel="done" hidden></section>

    <aside class="hb-demo__summary" data-hb-summary hidden></aside>
</div>
