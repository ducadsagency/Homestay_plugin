<?php
/**
 * Yêu cầu đặt phòng gửi từ lưới.
 *
 * Cố ý KHÔNG có trường giá, tổng tiền hay giảm giá: máy chủ đọc giá từ database và tự
 * tính, không bao giờ tin con số nào do trình duyệt gửi lên.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Site_Booking_Request {
    private const MAX_SLOTS = 8;

    // Khớp đúng cột customerName varchar(190): vượt ngưỡng này MySQL strict mode ném lỗi
    // (insert_booking() trả false -> 500), non-strict thì âm thầm cắt chuỗi -> mất dữ liệu
    // không báo. Chặn ở đây để lỗi hiện ra ngay tại ranh giới, không rơi xuống tầng dưới.
    private const MAX_CUSTOMER_NAME_LENGTH = 190;

    // Khớp đúng cột email varchar(190). Không ném lỗi khi vượt ngưỡng — theo cùng cách xử lý
    // như email sai định dạng: email là tuỳ chọn, không đáng làm hỏng cả đơn.
    private const MAX_EMAIL_LENGTH = 190;

    // Cột note là text (tối đa 65535 byte) nên không bắt buộc phải chặn ở đây, nhưng một
    // ghi chú vài nghìn ký tự đã là bất thường và không có lý do hợp lệ nào cần dài hơn.
    // Ném lỗi thay vì cắt âm thầm: cắt sẽ làm mất thông tin của khách mà không ai biết.
    private const MAX_NOTE_LENGTH = 2000;

    /** @param array<int,int> $slotIds */
    private function __construct(
        public readonly int $roomId,
        public readonly string $date,
        public readonly array $slotIds,
        public readonly string $customerName,
        public readonly string $phone,
        public readonly string $email,
        public readonly int $adultQuantity,
        public readonly int $childQuantity,
        public readonly string $note
    ) {}

    /** @param array<string,mixed> $raw */
    public static function from_array(array $raw): self {
        $roomId = absint($raw['roomId'] ?? 0);
        if ($roomId <= 0) {
            throw new InvalidArgumentException(__('Thiếu phòng.', 'homestay-plugin'));
        }

        $date = sanitize_text_field($raw['date'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            throw new InvalidArgumentException(__('Ngày không đúng định dạng YYYY-MM-DD.', 'homestay-plugin'));
        }

        $slotIds = [];
        foreach (is_array($raw['slotIds'] ?? null) ? $raw['slotIds'] : [] as $value) {
            $id = absint($value);
            if ($id > 0 && !in_array($id, $slotIds, true)) {
                $slotIds[] = $id;
            }
        }
        if ($slotIds === []) {
            throw new InvalidArgumentException(__('Chưa chọn khung giờ nào.', 'homestay-plugin'));
        }
        if (count($slotIds) > self::MAX_SLOTS) {
            throw new InvalidArgumentException(__('Chọn quá nhiều khung giờ trong một lượt đặt.', 'homestay-plugin'));
        }

        $customerName = sanitize_text_field($raw['customerName'] ?? '');
        if ($customerName === '') {
            throw new InvalidArgumentException(__('Thiếu tên người đặt.', 'homestay-plugin'));
        }
        // mb_strlen chứ không phải strlen: tên tiếng Việt có dấu chiếm nhiều byte hơn số ký
        // tự thật, đếm theo byte sẽ từ chối oan những cái tên hợp lệ.
        if (mb_strlen($customerName) > self::MAX_CUSTOMER_NAME_LENGTH) {
            throw new InvalidArgumentException(__('Tên người đặt quá dài.', 'homestay-plugin'));
        }

        // Giữ lại chữ số và dấu cộng đầu số; khách hay gõ kèm dấu cách hoặc dấu chấm.
        $phone = preg_replace('/[^0-9+]/', '', sanitize_text_field($raw['phone'] ?? '')) ?? '';
        if (strlen($phone) < 8 || strlen($phone) > 20) {
            throw new InvalidArgumentException(__('Số điện thoại không hợp lệ.', 'homestay-plugin'));
        }

        $email = sanitize_text_field($raw['email'] ?? '');
        // Sai định dạng hoặc quá dài đều xử lý như nhau: email là trường tuỳ chọn, không
        // đáng để hỏng cả đơn chỉ vì một trường phụ không hoàn hảo.
        $email = $email !== '' && is_email($email) !== false && mb_strlen($email) <= self::MAX_EMAIL_LENGTH
            ? $email
            : '';

        $adultQuantity = absint($raw['adultQuantity'] ?? 0);
        if ($adultQuantity < 1) {
            throw new InvalidArgumentException(__('Cần ít nhất một người lớn.', 'homestay-plugin'));
        }

        $note = sanitize_text_field($raw['note'] ?? '');
        if (mb_strlen($note) > self::MAX_NOTE_LENGTH) {
            // Không cắt âm thầm: cắt bớt ghi chú của khách mà không báo là nuốt mất thông
            // tin họ chủ động cung cấp, còn nguy hiểm hơn cả từ chối thẳng.
            throw new InvalidArgumentException(__('Ghi chú quá dài.', 'homestay-plugin'));
        }

        return new self(
            $roomId,
            $date,
            $slotIds,
            $customerName,
            $phone,
            $email,
            $adultQuantity,
            absint($raw['childQuantity'] ?? 0),
            $note
        );
    }
}
