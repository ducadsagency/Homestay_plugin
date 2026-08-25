<?php
/**
 * Shortcode demo đặt phòng cho khách.
 *
 * PHẠM VI: đây là bản DEMO để nghiệm thu REST API, không phải giao diện bán hàng hoàn
 * chỉnh. Nó gọi đúng các route công khai mà frontend thật sẽ dùng, nên nếu demo chạy được
 * thì contract API đã đúng.
 *
 * Toàn bộ CSS/JS chỉ được nạp khi shortcode thực sự xuất hiện trên trang, để không làm
 * nặng các trang khác của site.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Shortcode {
    public const TAG = 'homestay_booking_demo';
    private const HANDLE = 'hotel-booking-demo';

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
            plugins_url('public/css/booking-demo.css', HOTEL_BOOKING_FILE),
            [],
            HOTEL_BOOKING_VERSION
        );
        wp_register_script(
            self::HANDLE,
            plugins_url('public/js/booking-demo.js', HOTEL_BOOKING_FILE),
            [],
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
            'title' => __('Đặt phòng', 'homestay-plugin'),
        ], is_array($atts) ? $atts : [], self::TAG);

        $this->enqueue();

        ob_start();
        $context = [
            'title' => (string) $atts['title'],
            'presetBranch' => absint($atts['branch']),
            'domId' => 'hb-demo-' . wp_unique_id(),
        ];
        require HOTEL_BOOKING_DIR . 'public/views/booking-demo.php';
        return (string) ob_get_clean();
    }

    private function enqueue(): void {
        if ($this->enqueued) {
            return;
        }
        $this->enqueued = true;
        wp_enqueue_style(self::HANDLE);
        wp_enqueue_script(self::HANDLE);
        wp_localize_script(self::HANDLE, 'hotelBookingDemo', $this->config());
    }

    /**
     * Cấu hình truyền sang JavaScript.
     *
     * Cố ý KHÔNG truyền bất cứ thứ gì liên quan tới KiotViet: không URL, không khoá.
     * Frontend chỉ biết tới REST API của WordPress (document.md §11).
     *
     * @return array<string,mixed>
     */
    private function config(): array {
        return [
            'restUrl' => esc_url_raw(trailingslashit(hotel_booking_rest_url())),
            // Guest cũng nhận được nonce; WordPress chỉ kiểm khi request có cookie đăng nhập.
            'nonce' => wp_create_nonce('wp_rest'),
            'locale' => str_replace('_', '-', get_locale()),
            'currency' => 'VND',
            'strings' => self::strings(),
        ];
    }

    /** @return array<string,string> */
    private static function strings(): array {
        return [
            'networkError' => __('Không kết nối được máy chủ. Vui lòng thử lại.', 'homestay-plugin'),
            'noBranches' => __('Chưa có chi nhánh nào. Kiểm tra cấu hình kết nối KiotViet.', 'homestay-plugin'),
            'noRooms' => __('Không có hạng phòng nào cho khoảng thời gian này.', 'homestay-plugin'),
            'available' => __('Còn phòng', 'homestay-plugin'),
            'booked' => __('Hết phòng', 'homestay-plugin'),
            'unavailable' => __('Không khả dụng', 'homestay-plugin'),
            'checkOutAfterCheckIn' => __('Thời gian trả phòng phải sau thời gian nhận phòng.', 'homestay-plugin'),
            'selectRoom' => __('Hãy chọn ít nhất một phòng.', 'homestay-plugin'),
            'quoteFailed' => __('Không tính được giá. Vui lòng chọn lại.', 'homestay-plugin'),
            'roomsChanged' => __('Một số lựa chọn không còn khả dụng. Danh sách đã được cập nhật.', 'homestay-plugin'),
            'bookingFailed' => __('Không tạo được đặt phòng.', 'homestay-plugin'),
            'retrySameKey' => __('Yêu cầu trước chưa rõ kết quả. Bấm gửi lại để hệ thống kiểm tra, sẽ không tạo trùng đặt phòng.', 'homestay-plugin'),
            'addonPending' => __('Món mua thêm đã được ghi nhận phía website nhưng chưa nằm trong đặt phòng KiotViet. Lễ tân sẽ xác nhận lại.', 'homestay-plugin'),
            'continueLabel' => __('Tiếp tục', 'homestay-plugin'),
            'back' => __('Quay lại', 'homestay-plugin'),
            'quantity' => __('Số lượng', 'homestay-plugin'),
            'remaining' => __('Còn trống:', 'homestay-plugin'),
            'chooseRooms' => __('Chọn hạng phòng và số lượng', 'homestay-plugin'),
            'chooseExtras' => __('Chọn thêm đồ ăn, thức uống và dịch vụ', 'homestay-plugin'),
            'noProducts' => __('Chi nhánh này chưa có món nào để bán thêm.', 'homestay-plugin'),
            'summary' => __('Tạm tính', 'homestay-plugin'),
            'discount' => __('Giảm giá', 'homestay-plugin'),
            'total' => __('Tổng cộng', 'homestay-plugin'),
            'paid' => __('Đã thanh toán', 'homestay-plugin'),
            'guestTitle' => __('Thông tin liên hệ', 'homestay-plugin'),
            'customerName' => __('Họ và tên', 'homestay-plugin'),
            'phone' => __('Số điện thoại', 'homestay-plugin'),
            'email' => __('Email', 'homestay-plugin'),
            'adults' => __('Người lớn', 'homestay-plugin'),
            'children' => __('Trẻ em', 'homestay-plugin'),
            'note' => __('Ghi chú', 'homestay-plugin'),
            'confirm' => __('Xác nhận đặt phòng', 'homestay-plugin'),
            'nameAndPhoneRequired' => __('Vui lòng nhập họ tên và số điện thoại.', 'homestay-plugin'),
            'doneTitle' => __('Đã nhận yêu cầu đặt phòng', 'homestay-plugin'),
            'bookingCode' => __('Mã đặt phòng', 'homestay-plugin'),
            'bookAgain' => __('Đặt phòng khác', 'homestay-plugin'),
        ];
    }
}
