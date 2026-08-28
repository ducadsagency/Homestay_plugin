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
            throw new InvalidArgumentException('Thiếu phòng.');
        }

        $date = sanitize_text_field($raw['date'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            throw new InvalidArgumentException('Ngày không đúng định dạng YYYY-MM-DD.');
        }

        $slotIds = [];
        foreach (is_array($raw['slotIds'] ?? null) ? $raw['slotIds'] : [] as $value) {
            $id = absint($value);
            if ($id > 0 && !in_array($id, $slotIds, true)) {
                $slotIds[] = $id;
            }
        }
        if ($slotIds === []) {
            throw new InvalidArgumentException('Chưa chọn khung giờ nào.');
        }
        if (count($slotIds) > self::MAX_SLOTS) {
            throw new InvalidArgumentException('Chọn quá nhiều khung giờ trong một lượt đặt.');
        }

        $customerName = sanitize_text_field($raw['customerName'] ?? '');
        if ($customerName === '') {
            throw new InvalidArgumentException('Thiếu tên người đặt.');
        }

        // Giữ lại chữ số và dấu cộng đầu số; khách hay gõ kèm dấu cách hoặc dấu chấm.
        $phone = preg_replace('/[^0-9+]/', '', sanitize_text_field($raw['phone'] ?? '')) ?? '';
        if (strlen($phone) < 8 || strlen($phone) > 20) {
            throw new InvalidArgumentException('Số điện thoại không hợp lệ.');
        }

        $email = sanitize_text_field($raw['email'] ?? '');
        $email = $email !== '' && is_email($email) !== false ? $email : '';

        $adultQuantity = absint($raw['adultQuantity'] ?? 0);
        if ($adultQuantity < 1) {
            throw new InvalidArgumentException('Cần ít nhất một người lớn.');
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
            sanitize_text_field($raw['note'] ?? '')
        );
    }
}
