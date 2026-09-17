<?php
/**
 * Trang vận hành.
 *
 * @var array<string,mixed> $context
 */
defined('ABSPATH') || exit;
?>
<div class="wrap hotel-booking-admin">
    <h1><?php esc_html_e('Vận hành', 'homestay-plugin'); ?></h1>

    <?php if (isset($_GET['hb_synced'])) : ?>
        <div class="notice notice-success is-dismissible">
            <p><?php echo esc_html(sprintf(
                /* translators: 1: số kênh bán, 2: số intent */
                __('Đã đồng bộ %1$d kênh bán và xử lý %2$d yêu cầu chưa xác định kết quả.', 'homestay-plugin'),
                (int) $_GET['hb_synced'],
                (int) ($_GET['hb_reconciled'] ?? 0)
            )); ?></p>
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['hb_orders_total'])) : ?>
        <?php $ordersNoticeType = ($_GET['hb_orders_list_failed'] ?? '') === '1' ? 'error' : ((int) ($_GET['hb_orders_failed'] ?? 0) > 0 ? 'warning' : 'success'); ?>
        <div class="notice notice-<?php echo esc_attr($ordersNoticeType); ?> is-dismissible">
            <p><?php echo esc_html(sprintf(
                __('Đã đọc %1$d đặt phòng: đồng bộ %2$d, lỗi %3$d.', 'homestay-plugin'),
                (int) $_GET['hb_orders_total'],
                (int) ($_GET['hb_orders_synced'] ?? 0),
                (int) ($_GET['hb_orders_failed'] ?? 0)
            )); ?></p>
        </div>
    <?php endif; ?>

    <?php if (!$context['isConfigured']) : ?>
        <div class="notice notice-error">
            <p>
                <?php esc_html_e('Chưa cấu hình PublicApiKey nên mọi thao tác đồng bộ sẽ thất bại.', 'homestay-plugin'); ?>
                <a href="<?php echo esc_url(Hotel_Booking_Admin::url(Hotel_Booking_Admin::PAGE_SETTINGS)); ?>">
                    <?php esc_html_e('Mở trang cấu hình', 'homestay-plugin'); ?>
                </a>
            </p>
        </div>
    <?php endif; ?>

    <?php if (!$context['hasActionScheduler']) : ?>
        <div class="notice notice-warning">
            <p><?php esc_html_e('Không tìm thấy Action Scheduler. Plugin đang dùng WP-Cron làm phương án dự phòng; hàng đợi có thể chậm trên site ít truy cập.', 'homestay-plugin'); ?></p>
        </div>
    <?php endif; ?>

    <h2><?php esc_html_e('Đồng bộ thủ công', 'homestay-plugin'); ?></h2>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="<?php echo esc_attr($context['syncAction']); ?>">
        <?php wp_nonce_field($context['syncAction']); ?>
        <?php submit_button(__('Đồng bộ ngay', 'homestay-plugin'), 'primary', 'submit', false); ?>
        <p class="description">
            <?php esc_html_e('Đọc lại danh sách kênh bán, dò lại các yêu cầu đặt phòng chưa rõ kết quả và xoá bộ nhớ đệm danh mục. Không thay đổi gì trên KiotViet.', 'homestay-plugin'); ?>
        </p>
    </form>

    <h2><?php esc_html_e('Đồng bộ danh sách đặt phòng', 'homestay-plugin'); ?></h2>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="<?php echo esc_attr($context['syncOrdersAction']); ?>">
        <?php wp_nonce_field($context['syncOrdersAction']); ?>
        <?php submit_button(__('Đồng bộ đặt phòng', 'homestay-plugin'), 'secondary', 'submit', false); ?>
        <p class="description">
            <?php esc_html_e('Đọc danh sách đặt phòng từ KiotViet và cập nhật bản sao WordPress. Không thay đổi dữ liệu trên KiotViet.', 'homestay-plugin'); ?>
        </p>
    </form>

    <h2><?php esc_html_e('Trạng thái đồng bộ', 'homestay-plugin'); ?></h2>
    <table class="wp-list-table widefat striped">
        <thead>
            <tr>
                <th><?php esc_html_e('Nguồn dữ liệu', 'homestay-plugin'); ?></th>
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
                    <td><code><?php echo esc_html((string) $state['resource']); ?></code></td>
                    <td><?php echo esc_html((string) ($state['lastSyncedAt'] ?? '—')); ?></td>
                    <td><?php echo esc_html((string) ($state['lastError'] ?? '—')); ?></td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>

    <h2><?php esc_html_e('Đặt phòng chưa xác định kết quả', 'homestay-plugin'); ?></h2>
    <p class="description">
        <?php esc_html_e('Những yêu cầu đã gửi sang KiotViet nhưng mất kết nối trước khi nhận phản hồi, nên plugin không biết đặt phòng đã được tạo hay chưa. Hãy đối chiếu trên KiotViet trước khi cho khách đặt lại.', 'homestay-plugin'); ?>
    </p>
    <?php if ($context['pendingIntents'] === []) : ?>
        <p><?php esc_html_e('Không có yêu cầu nào đang treo.', 'homestay-plugin'); ?></p>
    <?php else : ?>
        <table class="wp-list-table widefat striped">
            <thead>
                <tr>
                    <th><?php esc_html_e('Idempotency-Key', 'homestay-plugin'); ?></th>
                    <th><?php esc_html_e('Số lần dò lại', 'homestay-plugin'); ?></th>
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

    <h2><?php esc_html_e('Kênh bán', 'homestay-plugin'); ?></h2>
    <?php if ($context['saleChannels'] === []) : ?>
        <p><?php esc_html_e('Chưa có kênh bán nào. Bấm đồng bộ ngay để đọc từ KiotViet.', 'homestay-plugin'); ?></p>
    <?php else : ?>
        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th style="width:80px"><?php esc_html_e('Id', 'homestay-plugin'); ?></th>
                    <th><?php esc_html_e('Tên', 'homestay-plugin'); ?></th>
                    <th style="width:120px"><?php esc_html_e('Hoạt động', 'homestay-plugin'); ?></th>
                    <th><?php esc_html_e('Mô tả', 'homestay-plugin'); ?></th>
                    <th style="width:180px"><?php esc_html_e('Ngày tạo', 'homestay-plugin'); ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($context['saleChannels'] as $channel) : ?>
                <tr>
                    <td><?php echo esc_html((string) $channel['id']); ?></td>
                    <td><strong><?php echo esc_html((string) ($channel['name'] ?? '')); ?></strong></td>
                    <td>
                        <?php echo empty($channel['isActive'])
                            ? esc_html__('Không', 'homestay-plugin')
                            : esc_html__('Có', 'homestay-plugin'); ?>
                    </td>
                    <td><?php echo esc_html((string) ($channel['Description'] ?? '')); ?></td>
                    <td><?php echo esc_html((string) ($channel['createdDate'] ?? '—')); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <?php if ($context['lastError'] !== null) : ?>
        <h2><?php esc_html_e('Lỗi gần nhất', 'homestay-plugin'); ?></h2>
        <p>
            <code><?php echo esc_html((string) $context['lastError']['message']); ?></code><br>
            <span class="description"><?php echo esc_html((string) $context['lastError']['at']); ?></span>
        </p>
    <?php endif; ?>
</div>
