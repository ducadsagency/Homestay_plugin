<?php
/**
 * View trang cấu hình.
 *
 * Đây là màn hình quản trị bắt buộc theo document.md Task 7, KHÔNG phải giao diện
 * frontend. Không thêm CSS/JS riêng — chỉ dùng class có sẵn của WordPress.
 *
 * @var array<string,mixed> $context
 */
defined('ABSPATH') || exit;
?>
<div class="wrap">
    <h1><?php esc_html_e('Homestay Plugin', 'homestay-plugin'); ?></h1>

    <?php if (isset($_GET['hb_synced'])) : ?>
        <div class="notice notice-success is-dismissible">
            <p><?php printf(
                esc_html__('Đã đồng bộ %1$d kênh bán và xử lý %2$d intent treo.', 'homestay-plugin'),
                (int) $_GET['hb_synced'],
                (int) ($_GET['hb_reconciled'] ?? 0)
            ); ?></p>
        </div>
    <?php endif; ?>

    <?php if ($context['dbVersion'] !== $context['targetDbVersion']) : ?>
        <div class="notice notice-warning">
            <p><?php printf(
                esc_html__('DB version hiện tại %1$s, đích %2$s. Migration sẽ tự chạy ở lần tải trang tiếp theo.', 'homestay-plugin'),
                esc_html($context['dbVersion']),
                esc_html($context['targetDbVersion'])
            ); ?></p>
        </div>
    <?php endif; ?>

    <?php if ($context['corsOrigins'] === '') : ?>
        <div class="notice notice-warning">
            <p><?php esc_html_e('Chưa khai báo origin frontend. Khách chưa đăng nhập vẫn đặt phòng được, nhưng nếu frontend nằm ở tên miền khác thì trình duyệt sẽ chặn toàn bộ request — kể cả bước tạo booking. Điền domain ở mục bên dưới.', 'homestay-plugin'); ?></p>
        </div>
    <?php endif; ?>

    <?php if (!$context['hasActionScheduler']) : ?>
        <div class="notice notice-warning">
            <p><?php esc_html_e('Không tìm thấy Action Scheduler. Plugin đang dùng WP-Cron làm phương án dự phòng; hàng đợi có thể chậm trên site ít truy cập.', 'homestay-plugin'); ?></p>
        </div>
    <?php endif; ?>

    <h2><?php esc_html_e('Kết nối KiotViet', 'homestay-plugin'); ?></h2>
    <form method="post" action="options.php">
        <?php settings_fields(Hotel_Booking_Admin::GROUP); ?>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><label for="hb-api-key"><?php esc_html_e('PublicApiKey', 'homestay-plugin'); ?></label></th>
                <td>
                    <?php if ($context['apiKeyFromConstant']) : ?>
                        <p class="description"><?php esc_html_e('Đang lấy từ hằng số HOTEL_BOOKING_PUBLIC_API_KEY trong wp-config.php. Ô bên dưới bị bỏ qua.', 'homestay-plugin'); ?></p>
                    <?php endif; ?>
                    <input id="hb-api-key" class="regular-text" type="password" autocomplete="off"
                        name="<?php echo esc_attr(Hotel_Booking_Settings::OPTION_API_KEY); ?>"
                        value="<?php echo esc_attr((string) get_option(Hotel_Booking_Settings::OPTION_API_KEY, '')); ?>">
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="hb-retailer"><?php esc_html_e('Retailer code', 'homestay-plugin'); ?></label></th>
                <td><input id="hb-retailer" class="regular-text" type="text"
                    name="<?php echo esc_attr(Hotel_Booking_Settings::OPTION_WEBHOOK); ?>[retailerCode]"
                    value="<?php echo esc_attr((string) ($context['webhook']['retailerCode'] ?? '')); ?>"></td>
            </tr>
            <tr>
                <th scope="row"><label for="hb-secret"><?php esc_html_e('Webhook secretKey', 'homestay-plugin'); ?></label></th>
                <td><input id="hb-secret" class="regular-text" type="password" autocomplete="off"
                    name="<?php echo esc_attr(Hotel_Booking_Settings::OPTION_WEBHOOK); ?>[secretKey]"
                    value="<?php echo esc_attr((string) ($context['webhook']['secretKey'] ?? '')); ?>"></td>
            </tr>
            <tr>
                <th scope="row"><label for="hb-cors"><?php esc_html_e('Origin frontend được phép', 'homestay-plugin'); ?></label></th>
                <td>
                    <textarea id="hb-cors" class="large-text code" rows="4"
                        name="<?php echo esc_attr(Hotel_Booking_Settings::OPTION_CORS); ?>"><?php echo esc_textarea($context['corsOrigins']); ?></textarea>
                    <p class="description"><?php esc_html_e('Mỗi dòng một origin, ví dụ https://booking.example.com. Để trống nghĩa là chặn mọi request khác origin.', 'homestay-plugin'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="hb-tz"><?php esc_html_e('Timezone gửi KiotViet', 'homestay-plugin'); ?></label></th>
                <td>
                    <input id="hb-tz" class="regular-text" type="text" placeholder="Asia/Ho_Chi_Minh"
                        name="<?php echo esc_attr(Hotel_Booking_Settings::OPTION_TIMEZONE); ?>"
                        value="<?php echo esc_attr($context['timezone']); ?>">
                    <p class="description"><?php esc_html_e('Bỏ trống để dùng timezone của WordPress. Chưa xác minh được yêu cầu thật của KiotViet — xem docs/missing-kiotviet-docs.md.', 'homestay-plugin'); ?></p>
                </td>
            </tr>
        </table>
        <?php submit_button(); ?>
    </form>

    <h2><?php esc_html_e('Webhook', 'homestay-plugin'); ?></h2>
    <p>
        <?php esc_html_e('URL nhận webhook:', 'homestay-plugin'); ?>
        <code><?php echo esc_html($context['webhookUrl']); ?></code>
    </p>

    <h2><?php esc_html_e('Vận hành', 'homestay-plugin'); ?></h2>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="<?php echo esc_attr($context['syncAction']); ?>">
        <?php wp_nonce_field($context['syncAction']); ?>
        <?php submit_button(__('Sync now', 'homestay-plugin'), 'secondary', 'submit', false); ?>
        <p class="description"><?php esc_html_e('Đồng bộ lại kênh bán, dò lại các booking chưa xác định kết quả và dọn cache catalog.', 'homestay-plugin'); ?></p>
    </form>

    <h3><?php esc_html_e('Trạng thái đồng bộ', 'homestay-plugin'); ?></h3>
    <table class="widefat striped">
        <thead>
            <tr>
                <th><?php esc_html_e('Resource', 'homestay-plugin'); ?></th>
                <th><?php esc_html_e('Lần cuối', 'homestay-plugin'); ?></th>
                <th><?php esc_html_e('Lỗi gần nhất', 'homestay-plugin'); ?></th>
            </tr>
        </thead>
        <tbody>
        <?php if ($context['syncState'] === []) : ?>
            <tr><td colspan="3"><?php esc_html_e('Chưa có lần đồng bộ nào.', 'homestay-plugin'); ?></td></tr>
        <?php else : ?>
            <?php foreach ($context['syncState'] as $state) : ?>
                <tr>
                    <td><?php echo esc_html((string) $state['resource']); ?></td>
                    <td><?php echo esc_html((string) ($state['lastSyncedAt'] ?? '—')); ?></td>
                    <td><?php echo esc_html((string) ($state['lastError'] ?? '—')); ?></td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>

    <?php if ($context['pendingIntents'] !== []) : ?>
        <h3><?php esc_html_e('Booking chưa xác định kết quả', 'homestay-plugin'); ?></h3>
        <p class="description"><?php esc_html_e('Các yêu cầu đã gửi sang KiotViet nhưng mất kết nối trước khi nhận phản hồi. Cần đối chiếu thủ công trên KiotViet trước khi cho khách đặt lại.', 'homestay-plugin'); ?></p>
        <table class="widefat striped">
            <thead>
                <tr>
                    <th><?php esc_html_e('Idempotency-Key', 'homestay-plugin'); ?></th>
                    <th><?php esc_html_e('Số lần thử', 'homestay-plugin'); ?></th>
                    <th><?php esc_html_e('Tạo lúc', 'homestay-plugin'); ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($context['pendingIntents'] as $intent) : ?>
                <tr>
                    <td><code><?php echo esc_html((string) $intent['idempotencyKey']); ?></code></td>
                    <td><?php echo esc_html((string) ($intent['attempts'] ?? 0)); ?></td>
                    <td><?php echo esc_html((string) ($intent['createdAt'] ?? '')); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <?php if ($context['lastError'] !== null) : ?>
        <h3><?php esc_html_e('Lỗi gần nhất', 'homestay-plugin'); ?></h3>
        <p>
            <code><?php echo esc_html((string) $context['lastError']['message']); ?></code><br>
            <span class="description"><?php echo esc_html((string) $context['lastError']['at']); ?></span>
        </p>
    <?php endif; ?>

    <h3><?php esc_html_e('Thông tin hệ thống', 'homestay-plugin'); ?></h3>
    <ul>
        <li><?php printf(esc_html__('DB version: %s', 'homestay-plugin'), esc_html($context['dbVersion'])); ?></li>
        <li><?php printf(esc_html__('Hàng đợi: %s', 'homestay-plugin'), esc_html($context['hasActionScheduler'] ? 'Action Scheduler' : 'WP-Cron')); ?></li>
    </ul>
</div>
