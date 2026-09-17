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
        <h2><?php esc_html_e('Promotions by time slots', 'homestay-plugin'); ?></h2>
        <p class="description"><?php esc_html_e('Rules belong to a single branch. When several rules match, only the highest percentage applies.', 'homestay-plugin'); ?></p>

        <?php if ($context['promotionError'] !== null) : ?>
            <div class="notice notice-warning inline"><p><?php echo esc_html($context['promotionError']); ?></p></div>
        <?php elseif ($context['promotionBranches'] === []) : ?>
            <div class="notice notice-warning inline"><p><?php esc_html_e('No branches are available for promotion configuration.', 'homestay-plugin'); ?></p></div>
        <?php else : ?>
            <p>
                <label for="hb-promotion-branch"><?php esc_html_e('Branch to view', 'homestay-plugin'); ?></label><br>
                <select id="hb-promotion-branch">
                    <?php foreach ($context['promotionBranches'] as $branch) : ?>
                        <option value="<?php echo esc_attr((string) $branch['id']); ?>"><?php echo esc_html($branch['name'] !== '' ? $branch['name'] : $branch['code']); ?></option>
                    <?php endforeach; ?>
                </select>
            </p>

            <?php foreach ($context['promotionBranches'] as $branch) : ?>
                <?php $branchId = (int) $branch['id']; ?>
                <fieldset class="hb-promotion-branch" data-branch-id="<?php echo esc_attr((string) $branchId); ?>">
                    <legend><?php echo esc_html($branch['name'] !== '' ? $branch['name'] : $branch['code']); ?></legend>
                    <table class="widefat striped" role="presentation">
                        <thead><tr>
                            <th scope="col"><?php esc_html_e('Active', 'homestay-plugin'); ?></th>
                            <th scope="col"><?php esc_html_e('Minimum consecutive slots', 'homestay-plugin'); ?></th>
                            <th scope="col"><?php esc_html_e('Minimum rooms', 'homestay-plugin'); ?></th>
                            <th scope="col"><?php esc_html_e('Discount (%)', 'homestay-plugin'); ?></th>
                            <th scope="col"><span class="screen-reader-text"><?php esc_html_e('Actions', 'homestay-plugin'); ?></span></th>
                        </tr></thead>
                        <tbody data-promotion-rules>
                            <?php foreach ($context['promotionRules'][$branchId] ?? [] as $index => $rule) : ?>
                                <tr data-promotion-rule>
                                    <td>
                                        <input type="hidden" name="hotel_booking_branch_promotion_rules[<?php echo esc_attr((string) $branchId); ?>][<?php echo esc_attr((string) $index); ?>][id]" value="<?php echo esc_attr($rule['id']); ?>">
                                        <input type="hidden" name="hotel_booking_branch_promotion_rules[<?php echo esc_attr((string) $branchId); ?>][<?php echo esc_attr((string) $index); ?>][active]" value="0">
                                        <label><input type="checkbox" name="hotel_booking_branch_promotion_rules[<?php echo esc_attr((string) $branchId); ?>][<?php echo esc_attr((string) $index); ?>][active]" value="1" <?php checked($rule['active']); ?>> <span class="screen-reader-text"><?php esc_html_e('Active rule', 'homestay-plugin'); ?></span></label>
                                    </td>
                                    <td><input type="number" min="1" step="1" required name="hotel_booking_branch_promotion_rules[<?php echo esc_attr((string) $branchId); ?>][<?php echo esc_attr((string) $index); ?>][minimumConsecutiveSlots]" value="<?php echo esc_attr((string) $rule['minimumConsecutiveSlots']); ?>"></td>
                                    <td><input type="number" min="1" step="1" required name="hotel_booking_branch_promotion_rules[<?php echo esc_attr((string) $branchId); ?>][<?php echo esc_attr((string) $index); ?>][minimumRooms]" value="<?php echo esc_attr((string) $rule['minimumRooms']); ?>"></td>
                                    <td><input type="number" min="1" max="100" step="1" required name="hotel_booking_branch_promotion_rules[<?php echo esc_attr((string) $branchId); ?>][<?php echo esc_attr((string) $index); ?>][percent]" value="<?php echo esc_attr((string) $rule['percent']); ?>"></td>
                                    <td><button class="button-link-delete" type="button" data-remove-promotion-rule><?php esc_html_e('Delete', 'homestay-plugin'); ?></button></td>
                                </tr>
                                <tr class="description"><td colspan="5"><?php printf(esc_html__('From %1$d consecutive slots and %2$d rooms: discount %3$d%%.', 'homestay-plugin'), (int) $rule['minimumConsecutiveSlots'], (int) $rule['minimumRooms'], (int) $rule['percent']); ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p><button class="button" type="button" data-add-promotion-rule><?php esc_html_e('Add rule', 'homestay-plugin'); ?></button></p>
                </fieldset>
            <?php endforeach; ?>
            <template id="hb-promotion-rule-template">
                <tr data-promotion-rule>
                    <td><input type="hidden" data-rule-field="id"><input type="hidden" data-rule-field="active" value="0"><label><input type="checkbox" data-rule-field="active" value="1" checked> <span class="screen-reader-text"><?php esc_html_e('Active rule', 'homestay-plugin'); ?></span></label></td>
                    <td><input type="number" min="1" step="1" required value="1" data-rule-field="minimumConsecutiveSlots"></td>
                    <td><input type="number" min="1" step="1" required value="1" data-rule-field="minimumRooms"></td>
                    <td><input type="number" min="1" max="100" step="1" required value="1" data-rule-field="percent"></td>
                    <td><button class="button-link-delete" type="button" data-remove-promotion-rule><?php esc_html_e('Delete', 'homestay-plugin'); ?></button></td>
                </tr>
            </template>
        <?php endif; ?>
        <?php submit_button(); ?>
    </form>

    <h2><?php esc_html_e('Webhook', 'homestay-plugin'); ?></h2>
    <p>
        <?php esc_html_e('URL nhận webhook:', 'homestay-plugin'); ?>
        <code><?php echo esc_html($context['webhookUrl']); ?></code>
    </p>

    <h2><?php esc_html_e('Giao diện đặt phòng thử', 'homestay-plugin'); ?></h2>
    <p>
        <?php esc_html_e('Dán shortcode sau vào một trang bất kỳ để có giao diện đặt phòng dành cho khách:', 'homestay-plugin'); ?>
        <code><?php echo esc_html($context['demoShortcode']); ?></code>
    </p>
    <p class="description">
        <?php esc_html_e('Đây là bản demo dùng để nghiệm thu API, không phải giao diện bán hàng hoàn chỉnh. Nó gọi đúng những route công khai mà một frontend độc lập sẽ dùng.', 'homestay-plugin'); ?>
    </p>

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
