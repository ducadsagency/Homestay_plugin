<?php
/**
 * Xử lý thời gian chặt chẽ.
 *
 * Lý do tồn tại: strtotime() chấp nhận cả "now", "+1 day", "tomorrow" nên nếu dùng nó để
 * validate input của frontend thì mọi chuỗi rác đều lọt. Ở đây chỉ chấp nhận đúng các
 * format ISO-8601 liệt kê bên dưới.
 *
 * Timezone: xem docs/missing-kiotviet-docs.md §4 (Q8 chưa chốt). Mặc định dùng timezone
 * WordPress; giá trị lưu DB được chuẩn hoá về timezone KiotViet để mirror khớp nguồn.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_DateTime {
    private const FORMATS = [
        'Y-m-d\TH:i:sP',
        'Y-m-d\TH:i:s',
        'Y-m-d\TH:iP',
        'Y-m-d\TH:i',
        'Y-m-d H:i:sP',
        'Y-m-d H:i:s',
        'Y-m-d H:i',
    ];

    /**
     * @throws InvalidArgumentException nếu chuỗi không đúng ISO-8601.
     */
    public static function parse(string $value): DateTimeImmutable {
        $value = self::normalize(trim($value));
        if ($value === '') {
            throw new InvalidArgumentException('Thời gian không được để trống.');
        }
        $zone = Hotel_Booking_Settings::kiotviet_timezone();
        foreach (self::FORMATS as $format) {
            $parsed = DateTimeImmutable::createFromFormat($format, $value, $zone);
            // createFromFormat vẫn trả object khi chuỗi thừa ký tự, nên phải so lại.
            if ($parsed instanceof DateTimeImmutable && $parsed->format($format) === $value) {
                return $parsed;
            }
        }
        throw new InvalidArgumentException('Thời gian phải theo định dạng ISO-8601.');
    }

    /**
     * Chuẩn hoá hai biến thể ISO-8601 hợp lệ mà createFromFormat không xử lý đúng:
     *
     * - Hậu tố `Z` nghĩa là UTC. Nếu để nguyên, ký tự Z bị coi là chữ thường và giá trị
     *   sẽ bị hiểu nhầm thành giờ địa phương — lệch đúng 7 tiếng với GMT+7.
     * - Phần lẻ giây (`.000`) không ảnh hưởng nghiệp vụ đặt phòng nhưng làm phép so khớp
     *   nghiêm ngặt thất bại, nên cắt bỏ.
     */
    private static function normalize(string $value): string {
        $value = (string) preg_replace('/\.\d+(?=(Z|[+-]\d{2}:?\d{2})?$)/', '', $value);
        if (str_ends_with($value, 'Z') || str_ends_with($value, 'z')) {
            return substr($value, 0, -1) . '+00:00';
        }
        // Offset dạng +0700 -> +07:00 để khớp với ký tự định dạng P.
        return (string) preg_replace('/([+-]\d{2})(\d{2})$/', '$1:$2', $value);
    }

    public static function try_parse(string $value): ?DateTimeImmutable {
        try {
            return self::parse($value);
        } catch (InvalidArgumentException $error) {
            return null;
        }
    }

    /**
     * Chuỗi thời gian gửi sang KiotViet.
     *
     * Tài liệu mục 9.1 quy định đúng dạng `2024-04-20 00:00:00` — không có ký tự `T`,
     * không có offset. Trước đây plugin gửi ISO-8601 kèm `+07:00`, không khớp tài liệu.
     * Giá trị luôn được quy về timezone cấu hình cho KiotViet trước khi format.
     */
    public static function for_kiotviet(DateTimeImmutable $value): string {
        return $value->setTimezone(Hotel_Booking_Settings::kiotviet_timezone())->format('Y-m-d H:i:s');
    }

    /** Dạng dùng cho tham số query datetime của KiotViet (createdDateFrom/startDate...). */
    public static function for_kiotviet_query(DateTimeImmutable $value): string {
        return self::for_kiotviet($value);
    }

    /**
     * Chuẩn hoá giá trị KiotViet trả về thành DATETIME của MySQL.
     * Trả null khi không parse được để không ghi rác vào mirror.
     */
    public static function for_storage(mixed $value): ?string {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        $parsed = self::try_parse($value);
        if ($parsed === null) {
            Hotel_Booking_Logger::debug('Không parse được thời gian từ KiotViet: ' . $value);
            return null;
        }
        return $parsed->setTimezone(Hotel_Booking_Settings::kiotviet_timezone())->format('Y-m-d H:i:s');
    }

    public static function now(): DateTimeImmutable {
        return new DateTimeImmutable('now', Hotel_Booking_Settings::kiotviet_timezone());
    }

    /** Dấu thời gian UTC cho các cột kỹ thuật của plugin (createdAt, syncedAt...). */
    public static function utc_now(): string {
        return gmdate('Y-m-d H:i:s');
    }
}
