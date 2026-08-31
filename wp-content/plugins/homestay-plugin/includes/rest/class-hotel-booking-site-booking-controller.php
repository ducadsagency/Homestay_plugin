<?php
/**
 * Route đặt phòng từ bảng lịch: POST /site-bookings.
 *
 * Chỉ parse/validate rồi gọi domain. Idempotency-Key đọc từ header; thiếu thì suy ra từ
 * nội dung yêu cầu để một cú bấm đúp không tạo hai đơn.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Site_Booking_Controller extends Hotel_Booking_Rest_Controller {
    private const RATE_LIMIT = 10;
    private const RATE_WINDOW = 60;

    // Gói thời gian thô cho khoá idempotency suy ra khi thiếu header: biến nó thành cửa sổ
    // chống bấm-đúp 5 phút thay vì một khoá vĩnh viễn theo (roomId, date, slotIds, phone).
    // Không có thành phần thời gian thì một đơn 'failed' (KiotViet từ chối, slot đã bị xoá,
    // ô trống trở lại) sẽ khiến find_by_idempotency() cứ trả về đúng đơn hỏng đó mãi mãi —
    // khách không bao giờ đặt lại được tổ hợp (số điện thoại, phòng, ngày, ca) này nữa dù ô
    // đang trống. 300 giây đúng ý định "một cú bấm đúp không tạo hai đơn" mà không khoá
    // chặt vĩnh viễn.
    private const IMPLICIT_KEY_WINDOW_SECONDS = 300;

    public function __construct(private readonly Hotel_Booking_Site_Booking_Service $service) {}

    public static function create(): self {
        return new self(Hotel_Booking_Site_Booking_Service::create());
    }

    public function register_routes(): void {
        register_rest_route(self::REST_NAMESPACE, '/site-bookings', [
            'methods' => WP_REST_Server::CREATABLE,
            'permission_callback' => '__return_true',
            'callback' => [$this, 'book'],
        ]);
    }

    public function book(WP_REST_Request $request): WP_REST_Response {
        return $this->handle(function () use ($request): WP_REST_Response {
            if ($limited = $this->rate_limit('site-booking', self::RATE_LIMIT, self::RATE_WINDOW)) {
                return $limited;
            }

            $body = $request->get_json_params();
            if (!is_array($body)) {
                $body = $request->get_body_params();
            }
            $dto = Hotel_Booking_Site_Booking_Request::from_array(is_array($body) ? $body : []);

            $result = $this->service->book($dto, $this->idempotency_key($request, $dto));

            return $this->ok($result, $this->status_for($result['status']));
        });
    }

    /**
     * Ánh xạ TƯỜNG MINH cả bốn trạng thái database ra mã HTTP — không để nhánh mặc định
     * ngầm quyết, vì present() trả thẳng status đọc từ database và có tới bốn giá trị chứ
     * không phải ba:
     *   - confirmed -> 201: đơn đã tạo xong ở KiotViet.
     *   - pending   -> 202: booking kẹt ở pending nếu tiến trình PHP chết giữa claim_slots()
     *                  và mark() — khách bấm lại cùng khoá idempotency sẽ gặp trạng thái
     *                  này qua present(), xếp cùng nhóm "chưa xong" với unknown.
     *   - unknown   -> 202: đã ghi nhận nhưng chưa xác nhận xong với KiotViet (timeout/5xx).
     *   - failed    -> 200: đã xử lý XONG, kết quả xác định là hỏng — không phải 4xx/5xx vì
     *                  đơn đã chốt và ô đã trả lại, dùng 4xx/5xx ở đây sẽ kích hoạt retry tự
     *                  động vô nghĩa ở tầng HTTP client. Thân phản hồi mang data.status và
     *                  data.code để khách gọi lễ tân.
     *
     * match dưới đây CÓ nhánh `default => 202`, và đó là cố ý. Nếu bỏ nhánh đó thì một giá
     * trị status lạ trong database sẽ ném UnhandledMatchError và thành lỗi 500. Với một
     * trạng thái chưa từng tính tới, coi như "chưa xong" (202) an toàn hơn cả báo lỗi lẫn
     * âm thầm coi là thành công/thất bại.
     *
     * Đánh đổi: thêm một trạng thái mới mà quên sửa hàm này thì nó lặng lẽ trả 202 chứ
     * không có gì báo cho bạn biết. Sửa hàm này mỗi khi thêm STATUS_* mới.
     */
    private function status_for(string $status): int {
        return match ($status) {
            Hotel_Booking_Site_Booking_Repository::STATUS_CONFIRMED => 201,
            Hotel_Booking_Site_Booking_Repository::STATUS_FAILED => 200,
            Hotel_Booking_Site_Booking_Repository::STATUS_PENDING,
            Hotel_Booking_Site_Booking_Repository::STATUS_UNKNOWN => 202,
            default => 202,
        };
    }

    private function idempotency_key(WP_REST_Request $request, Hotel_Booking_Site_Booking_Request $dto): string {
        $header = trim((string) $request->get_header('Idempotency-Key'));
        if ($header !== '') {
            return substr((string) preg_replace('/[^A-Za-z0-9_.:-]/', '', $header), 0, 64);
        }
        // Không có header thì suy ra từ nội dung: cùng khách, cùng phòng, cùng ca, cùng
        // ngày, VÀ cùng gói 5 phút. Nếu cú bấm đúp rơi đúng ranh giới gói (ví dụ giây 299 và
        // 301) thì suy ra hai khoá khác nhau, tạo hai đơn — nhưng UNIQUE KEY (roomId, slotId,
        // slotDate) ở claim_slots() vẫn chặn đơn thứ hai bằng 409, nên chế độ hỏng ở đây vẫn
        // an toàn, chỉ mất tính "gộp làm một" chứ không bao giờ bán trùng ô.
        return substr(hash('sha256', (string) wp_json_encode([
            $dto->roomId,
            $dto->date,
            $dto->slotIds,
            $dto->phone,
            intdiv(time(), self::IMPLICIT_KEY_WINDOW_SECONDS),
        ])), 0, 64);
    }
}
