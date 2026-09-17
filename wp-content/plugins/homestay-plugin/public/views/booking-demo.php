<?php
defined('ABSPATH') || exit;
?>
<section class="hb-demo" id="<?php echo esc_attr($context['domId']); ?>"
         data-preset-branch="<?php echo esc_attr((string) $context['presetBranch']); ?>">
    <noscript><p class="hb-demo__alert"><?php esc_html_e('Phần đặt phòng cần JavaScript để hoạt động.', 'homestay-plugin'); ?></p></noscript>
    <h2 class="hb-demo__title"><?php echo esc_html($context['title']); ?></h2>
    <p class="hb-demo__subtitle"><?php esc_html_e('Check-in tự động • Không cần lễ tân', 'homestay-plugin'); ?></p>
    <div class="hb-demo__alert" data-hb-alert hidden role="alert"></div>
    <div data-hb-app aria-live="polite"></div>
</section>
