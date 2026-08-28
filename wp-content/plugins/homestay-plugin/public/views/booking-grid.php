<?php
/**
 * Khung HTML của bảng lịch đặt phòng.
 *
 * View chỉ dựng phần vỏ và các điểm neo (data-hb-*). Toàn bộ nội dung bên trong do các
 * component JavaScript render từ schema, vì bảng phải dựng lại được khi khách đổi chi
 * nhánh mà không tải lại trang.
 *
 * Payload lần đầu được nhúng thẳng vào HTML để bảng hiện ngay, không phải chờ một vòng
 * request. Các lần sau JS gọi REST /grid.
 *
 * @var array<string,mixed> $context
 */
defined('ABSPATH') || exit;

$hb_id = (string) $context['domId'];
$hb_schema = (string) wp_json_encode(
    $context['schema'],
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
);
// Cờ xem thử đi theo ĐÚNG root này qua data-attribute, không qua config toàn trang: một
// trang có thể có nhiều bảng lịch, mỗi bảng phải tự mang cờ của chính nó khi JS gọi lại
// /grid. Tắt xem thử thì in thuộc tính rỗng — request() phía JS tự bỏ khoá rỗng.
$hb_preview = !empty($context['preview']);
?>
<div class="hb-grid"
     id="<?php echo esc_attr($hb_id); ?>"
     data-hb-grid
     data-from="<?php echo esc_attr((string) $context['from']); ?>"
     data-days="<?php echo esc_attr((string) $context['days']); ?>"
     data-preview="<?php echo esc_attr($hb_preview ? '1' : ''); ?>"
     data-preview-rooms="<?php echo esc_attr($hb_preview ? (string) $context['previewRooms'] : ''); ?>"
     data-preview-slots="<?php echo esc_attr($hb_preview ? (string) $context['previewSlots'] : ''); ?>"
     data-preview-seed="<?php echo esc_attr($hb_preview ? (string) $context['previewSeed'] : ''); ?>">

    <?php // JSON đã escape < > & ' " thành \u00XX nên không thoát ra khỏi thẻ script được. ?>
    <script type="application/json" data-hb-grid-schema><?php echo $hb_schema; ?></script>

    <noscript>
        <p class="hb-grid__notice hb-grid__notice--warning">
            <?php esc_html_e('Bảng đặt phòng cần JavaScript để hoạt động.', 'homestay-plugin'); ?>
        </p>
    </noscript>

    <?php if ($context['title'] !== '') : ?>
        <h2 class="hb-grid__title"><?php echo esc_html((string) $context['title']); ?></h2>
    <?php endif; ?>

    <div class="hb-grid__alert" data-hb-alert hidden role="alert"></div>

    <?php
    /**
     * SỬA P: kết quả đặt phòng (confirmed/pending/unknown), hiện được với MẮT THƯỜNG.
     *
     * KHÔNG dùng [data-hb-alert] ở trên: phần tử đó ràng buộc vào state.error của store
     * (booking-grid.js), nên mỗi lần reload() chạy xong mà không lỗi thì bị xoá trắng
     * ngay lập tức — đúng lúc bảng tải lại sau khi đặt phòng thành công. Phần tử dưới đây
     * KHÔNG do store quản lý, JS tự set/xoá nội dung của nó nên sống sót qua reload().
     *
     * role="status" để trình đọc màn hình đọc được luôn, không cần đi qua vùng sr-only
     * riêng (.hb-grid__sr) nữa — xem announce()/showBookingResult() trong booking-grid.js.
     */
    ?>
    <div class="hb-grid__result" data-hb-result hidden role="status"></div>

    <?php // BranchTabs ?>
    <nav class="hb-grid__branches" data-hb-branches></nav>

    <?php // BookingLegend ?>
    <div class="hb-grid__legend" data-hb-legend></div>

    <?php // BookingGrid: RoomGroup > TimeSlot > BookingCell ?>
    <?php // Để trống: BookingGrid tự dựng bảng, hoặc câu thông báo khi chưa có dữ liệu. ?>
    <div class="hb-grid__board" data-hb-board></div>

    <?php // BookingSummary ?>
    <div class="hb-grid__summary" data-hb-summary></div>

    <?php // PromotionBanner ?>
    <div class="hb-grid__promotions" data-hb-promotions></div>
</div>
