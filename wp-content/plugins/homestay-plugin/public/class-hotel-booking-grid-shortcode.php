<?php
/**
 * Shortcode bảng lịch đặt phòng: [homestay_booking_grid].
 *
 * Đây là GIAO DIỆN TỔNG QUÁT, không phải bản demo. Nó không biết gì về nội dung: bao
 * nhiêu chi nhánh, phòng tên gì, khung giờ ra sao, giá bao nhiêu — tất cả do
 * Hotel_Booking_Grid_Provider cấp qua filter hoặc do REST /grid trả về.
 *
 * Thuộc tính:
 *   [homestay_booking_grid branch="1" from="2026-09-01" days="7" title="Đặt phòng"]
 *
 * Thuộc tính preview="1" bật nguồn dữ liệu XEM THỬ sinh bằng thuật toán (không phải dữ
 * liệu thật, cũng không phải dữ liệu chép từ bản thiết kế) để dựng giao diện khi chưa
 * cắm backend.
 *
 * CSS/JS chỉ nạp khi shortcode thực sự xuất hiện trên trang.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Grid_Shortcode {
    public const TAG = 'homestay_booking_grid';
    private const HANDLE = 'hotel-booking-grid';
    private const HANDLE_STORE = 'hotel-booking-grid-store';
    private const HANDLE_COMPONENTS = 'hotel-booking-grid-components';
    private const HANDLE_GUEST = 'hotel-booking-grid-guest';

    private static ?self $instance = null;
    private bool $enqueued = false;

    public static function instance(): self {
        return self::$instance ??= new self();
    }

    public function register(): void {
        add_shortcode(self::TAG, [$this, 'render']);
        add_action('wp_enqueue_scripts', [$this, 'register_assets']);
    }

    /** Chỉ đăng ký, chưa nạp. Việc nạp do render() quyết định. */
    public function register_assets(): void {
        wp_register_style(
            self::HANDLE,
            plugins_url('public/css/booking-grid.css', HOTEL_BOOKING_FILE),
            [],
            HOTEL_BOOKING_VERSION
        );

        // Tách 3 tệp theo trách nhiệm: state -> component -> lắp ráp.
        wp_register_script(
            self::HANDLE_STORE,
            plugins_url('public/js/booking-grid-store.js', HOTEL_BOOKING_FILE),
            [],
            HOTEL_BOOKING_VERSION,
            true
        );
        wp_register_script(
            self::HANDLE_COMPONENTS,
            plugins_url('public/js/booking-grid-components.js', HOTEL_BOOKING_FILE),
            [self::HANDLE_STORE],
            HOTEL_BOOKING_VERSION,
            true
        );
        // Panel khách chỉ cần state của store (text, format), không cần components — tách
        // riêng để không kéo theo toàn bộ mã vẽ bảng chỉ vì cần một cái form.
        wp_register_script(
            self::HANDLE_GUEST,
            plugins_url('public/js/booking-grid-guest.js', HOTEL_BOOKING_FILE),
            [self::HANDLE_STORE],
            HOTEL_BOOKING_VERSION,
            true
        );
        wp_register_script(
            self::HANDLE,
            plugins_url('public/js/booking-grid.js', HOTEL_BOOKING_FILE),
            [self::HANDLE_COMPONENTS, self::HANDLE_GUEST],
            HOTEL_BOOKING_VERSION,
            true
        );
    }

    /**
     * @param array<string,mixed>|string $atts
     */
    public function render(mixed $atts = []): string {
        $atts = shortcode_atts([
            'branch' => '',
            'from' => '',
            'days' => '7',
            'title' => '',
            'preview' => '',
            'preview_rooms' => '4',
            'preview_slots' => '3',
            'preview_seed' => '1',
        ], is_array($atts) ? $atts : [], self::TAG);

        // Nguồn xem thử là tuỳ chọn và tự gỡ hook ngay sau khi dựng xong schema. Gỡ
        // trong finally: nếu schema() ném lỗi, hook xem thử vẫn phải tháo ra ngay, nếu
        // không nó nằm lại suốt phần đời còn lại của request và làm rò rỉ dữ liệu bịa
        // vào bất cứ thứ gì render sau đó (cùng lỗi đã chặn ở Grid_Controller::grid()).
        $preview = self::flag($atts['preview']);
        if ($preview) {
            Hotel_Booking_Grid_Preview_Source::attach([
                'rooms' => (int) $atts['preview_rooms'],
                'slots' => (int) $atts['preview_slots'],
                'seed' => (int) $atts['preview_seed'],
            ]);
        }

        try {
            // Kẹp một lần rồi dùng chung cho cả provider lẫn data-attribute. Trước đây view
            // in ra giá trị thô của người dùng, nên days="90" hoặc from sai định dạng vẫn
            // render đúng lần đầu nhưng lần đổi chi nhánh sau lại bị route /grid từ chối.
            $range = Hotel_Booking_Grid_Provider::normalize_range(
                (string) $atts['from'],
                (int) $atts['days']
            );

            $schema = (new Hotel_Booking_Grid_Provider())->schema([
                'branchId' => (string) $atts['branch'],
                'from' => $range['from'],
                'days' => $range['days'],
            ]);
        } finally {
            if ($preview) {
                Hotel_Booking_Grid_Preview_Source::detach();
            }
        }

        $this->enqueue();

        $context = [
            'title' => (string) $atts['title'],
            'domId' => 'hb-grid-' . wp_unique_id(),
            'schema' => $schema,
            'days' => $range['days'],
            'from' => $range['from'],
            // Cờ xem thử là thuộc tính riêng của LẦN RENDER này, không phải cấu hình
            // toàn trang: một trang có thể có nhiều bảng lịch (một bảng thật, một bảng
            // xem thử), và config toàn cục chỉ nạp MỘT LẦN cho cả trang (xem enqueue()).
            // Nhét cờ xem thử vào đó khiến bảng render sau cùng đè cờ của mọi bảng khác
            // trên cùng trang. Đi qua data-attribute của chính root này, giống hệt
            // data-from/data-days, để mỗi bảng tự mang đúng cờ của nó khi gọi lại /grid.
            'preview' => $preview,
            'previewRooms' => (int) $atts['preview_rooms'],
            'previewSlots' => (int) $atts['preview_slots'],
            'previewSeed' => (int) $atts['preview_seed'],
        ];

        ob_start();
        require HOTEL_BOOKING_DIR . 'public/views/booking-grid.php';
        return (string) ob_get_clean();
    }

    private function enqueue(): void {
        if ($this->enqueued) {
            return;
        }
        $this->enqueued = true;
        wp_enqueue_style(self::HANDLE);
        wp_enqueue_script(self::HANDLE);
        wp_localize_script(self::HANDLE_STORE, 'hotelBookingGrid', $this->config());
    }

    /**
     * Cấu hình dùng chung cho mọi bảng lịch trên trang.
     *
     * Giống shortcode demo: frontend chỉ biết REST API của WordPress, không biết KiotViet.
     *
     * @return array<string,mixed>
     */
    private function config(): array {
        return [
            'restUrl' => esc_url_raw(trailingslashit(hotel_booking_rest_url())),
            'nonce' => wp_create_nonce('wp_rest'),
            'locale' => str_replace('_', '-', get_locale()),
            'strings' => self::strings(),
        ];
    }

    /**
     * Chuỗi hiển thị. JS không viết cứng chuỗi nào, để dịch được và để đổi lời văn mà
     * không phải sửa mã. Chuỗi có tham số dùng token dạng {name}.
     *
     * @return array<string,string>
     */
    private static function strings(): array {
        return [
            'loading' => __('Đang tải bảng lịch…', 'homestay-plugin'),
            'networkError' => __('Không kết nối được máy chủ. Vui lòng thử lại.', 'homestay-plugin'),
            'retry' => __('Thử lại', 'homestay-plugin'),
            'noBranches' => __('Chưa có chi nhánh nào để hiển thị.', 'homestay-plugin'),
            'noRooms' => __('Chi nhánh này chưa có phòng nào trong khoảng thời gian đã chọn.', 'homestay-plugin'),
            'noDays' => __('Chưa có ngày nào để hiển thị.', 'homestay-plugin'),
            'branchesLabel' => __('Chọn chi nhánh', 'homestay-plugin'),
            'legendTitle' => __('Chú thích', 'homestay-plugin'),
            'gridLabel' => __('Bảng đặt phòng theo ngày và khung giờ', 'homestay-plugin'),
            'dayColumnLabel' => __('Ngày', 'homestay-plugin'),
            'overnight' => __('Ca qua đêm', 'homestay-plugin'),
            'today' => __('Hôm nay', 'homestay-plugin'),
            'cellLabel' => __('{room} · {slot} · {day}', 'homestay-plugin'),
            'cellSelected' => __('Đang chọn', 'homestay-plugin'),
            'cellNotSelectable' => __('Không chọn được', 'homestay-plugin'),
            'adjacentOnly' => __('Chỉ chọn được các khung giờ liền kề trong cùng một phòng, cùng một ngày.', 'homestay-plugin'),
            'edgeOnly' => __('Chỉ bỏ chọn được khung giờ đầu hoặc cuối của dải đang chọn.', 'homestay-plugin'),
            'selectionReset' => __('Đã chuyển sang phòng khác, lựa chọn cũ được xoá.', 'homestay-plugin'),
            'singleSelectOnly' => __('Chỉ chọn được từng khung giờ một, không kéo chọn được nhiều ô cùng lúc.', 'homestay-plugin'),
            'summaryTitle' => __('Tạm tính', 'homestay-plugin'),
            'selectedCount' => __('{count} khung giờ đã chọn', 'homestay-plugin'),
            'emptySelection' => __('Chọn một ô còn trống trên bảng để bắt đầu.', 'homestay-plugin'),
            'subtotal' => __('Tổng tiền tạm tính', 'homestay-plugin'),
            'discount' => __('Giảm giá', 'homestay-plugin'),
            'total' => __('Tổng cộng', 'homestay-plugin'),
            'bonusMinutes' => __('Tặng thêm {minutes} phút', 'homestay-plugin'),
            'clearSelection' => __('Bỏ chọn tất cả', 'homestay-plugin'),
            'minSlotsHint' => __('Cần chọn tối thiểu {count} khung giờ.', 'homestay-plugin'),
            'book' => __('Đặt phòng', 'homestay-plugin'),
            'promotionsTitle' => __('Chương trình khuyến mãi', 'homestay-plugin'),
            'promotionConditions' => __('Điều kiện áp dụng', 'homestay-plugin'),
            'promotionPercent' => __('Giảm {percent}%', 'homestay-plugin'),
            'promotionAmount' => __('Giảm {amount}', 'homestay-plugin'),
            'promotionPeriod' => __('Áp dụng {from} – {to}', 'homestay-plugin'),
            'promotionActive' => __('Đang áp dụng', 'homestay-plugin'),
            'promotionUpcoming' => __('Sắp diễn ra', 'homestay-plugin'),
            'promotionExpired' => __('Đã kết thúc', 'homestay-plugin'),
            'noPromotions' => __('Hiện chưa có chương trình khuyến mãi nào.', 'homestay-plugin'),
            'guestTitle' => __('Thông tin người đặt', 'homestay-plugin'),
            'guestName' => __('Họ và tên', 'homestay-plugin'),
            'guestPhone' => __('Số điện thoại', 'homestay-plugin'),
            'guestEmail' => __('Email (không bắt buộc)', 'homestay-plugin'),
            'guestAdults' => __('Người lớn', 'homestay-plugin'),
            'guestChildren' => __('Trẻ em', 'homestay-plugin'),
            'guestNote' => __('Ghi chú', 'homestay-plugin'),
            'guestSubmit' => __('Xác nhận đặt phòng', 'homestay-plugin'),
            'guestCancel' => __('Huỷ', 'homestay-plugin'),
            'guestRequired' => __('Vui lòng nhập họ tên và số điện thoại.', 'homestay-plugin'),
            // SỬA N: nhãn mã đơn hiện TÁCH RIÊNG khỏi lời văn message (xem
            // bookingCodeLabel() trong booking-grid.js) — khách cần đọc/chép mã cho lễ
            // tân, không phải một mệnh đề nội suy giữa câu. Hiện mọi khi data.code có
            // giá trị, không riêng trạng thái 'failed'.
            'bookingCodeLabel' => __('Mã đơn: {code}', 'homestay-plugin'),
            // Ba chuỗi dưới đây chỉ là ĐƯỜNG LUI CHO LỜI VĂN: máy chủ luôn trả sẵn
            // message riêng cho từng trạng thái (đã dịch, đúng ngữ cảnh) trong
            // data.message, giao diện ưu tiên dùng chuỗi đó, những chuỗi này chỉ dùng
            // khi phản hồi thiếu message. Token {code} trong ba chuỗi này chỉ còn ý
            // nghĩa ở chính đường lui đó — đường CHÍNH để khách nhìn thấy mã đơn là
            // bookingCodeLabel ở trên, hiện tách riêng nên không phụ thuộc data.message
            // có mặt hay không.
            'bookingSuccess' => __('Đặt phòng thành công. Mã đơn của bạn là {code}.', 'homestay-plugin'),
            'bookingPending' => __('Đơn đang chờ xác nhận. Mã đơn của bạn là {code}.', 'homestay-plugin'),
            // failed KHÔNG được dùng chung chuỗi với bookingPending: đơn đã xử lý xong và
            // hỏng hẳn, ô đã trả lại cho người khác — khách không có đơn nào để chờ.
            'bookingFailed' => __('Đặt phòng không thành công. Mã đơn {code}, vui lòng liên hệ trực tiếp lễ tân để được hỗ trợ.', 'homestay-plugin'),
            'bookingConflict' => __('Một số khung giờ vừa được người khác đặt mất. Bảng đã được cập nhật.', 'homestay-plugin'),
        ];
    }

    private static function flag(mixed $value): bool {
        return in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'on'], true);
    }
}
