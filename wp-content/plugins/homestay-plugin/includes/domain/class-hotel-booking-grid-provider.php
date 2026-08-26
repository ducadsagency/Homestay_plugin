<?php
/**
 * Nguồn dữ liệu cho bảng lịch đặt phòng.
 *
 * Lớp này KHÔNG biết dữ liệu thật nằm ở đâu. Nó chỉ dựng khung (khoảng ngày, trạng thái
 * mặc định, cấu hình hiển thị) rồi mở filter cho backend đổ dữ liệu vào:
 *
 *   add_filter('hotel_booking_grid_branches',   fn($items, $ctx) => ..., 10, 2);
 *   add_filter('hotel_booking_grid_rooms',      fn($items, $ctx) => ..., 10, 2);
 *   add_filter('hotel_booking_grid_cells',      fn($cells, $ctx) => ..., 10, 2);
 *   add_filter('hotel_booking_grid_promotions', fn($items, $ctx) => ..., 10, 2);
 *
 * Nhờ vậy đổi số chi nhánh / phòng / khung giờ / khuyến mại chỉ là đổi dữ liệu trả về,
 * không phải sửa CSS/JS. Chưa cắm nguồn nào thì trả về rỗng — cố ý KHÔNG bịa dữ liệu,
 * cùng nguyên tắc với Hotel_Booking_Promotion_Engine.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Grid_Provider {
    /**
     * Giới hạn số ngày để một request không dựng ra bảng khổng lồ.
     *
     * Công khai vì route /grid phải validate theo đúng ngưỡng này. Trước đây mỗi nơi
     * giữ một bản sao riêng, và chỉ cần hai bản sao đó lệch nhau là bảng render được
     * lần đầu nhưng hỏng ở lần tải lại.
     */
    public const MAX_DAYS = 62;
    public const DEFAULT_DAYS = 7;

    /**
     * @param array<string,mixed> $context branchId, from, days, currency, locale
     * @return array<string,mixed> schema đã chuẩn hoá, sẵn sàng cho JSON
     */
    public function schema(array $context = []): array {
        $context = $this->context($context);

        $raw = [
            'currency' => $context['currency'],
            'locale' => $context['locale'],
            'branches' => $this->filter('branches', [], $context),
            'activeBranchId' => $context['branchId'],
            'statuses' => $this->filter('statuses', Hotel_Booking_Grid_Schema::default_statuses(), $context),
            'legend' => $this->filter('legend', [], $context),
            'days' => $this->filter('days', $this->days($context), $context),
            'rooms' => $this->filter('rooms', [], $context),
            'cells' => $this->filter('cells', [], $context),
            'defaults' => ['status' => $this->filter('default_status', 'available', $context)],
            'promotions' => $this->filter('promotions', [], $context),
            'summary' => $this->filter('summary', $this->summary(), $context),
            'display' => $this->filter('display', [], $context),
        ];

        /**
         * Chốt hạ: sửa toàn bộ view-model trước khi chuẩn hoá.
         *
         * @param array<string,mixed> $raw
         * @param array<string,mixed> $context
         */
        $raw = apply_filters('hotel_booking_grid_schema', $raw, $context);

        $schema = Hotel_Booking_Grid_Schema::normalize(is_array($raw) ? $raw : []);

        // Không ai chỉ định chi nhánh đang mở thì mở chi nhánh đầu tiên còn hoạt động.
        if ($schema['activeBranchId'] === '') {
            $schema['activeBranchId'] = $this->first_enabled_branch($schema['branches']);
        }

        return $schema;
    }

    /**
     * Chuẩn hoá tham số đầu vào. Ngày sai định dạng lùi về hôm nay theo giờ của site.
     *
     * @param array<string,mixed> $context
     * @return array<string,mixed>
     */
    private function context(array $context): array {
        $range = self::normalize_range(
            isset($context['from']) ? (string) $context['from'] : '',
            (int) ($context['days'] ?? self::DEFAULT_DAYS)
        );

        return [
            'branchId' => isset($context['branchId']) ? (string) $context['branchId'] : '',
            'from' => $range['from'],
            'days' => $range['days'],
            'currency' => (string) ($context['currency'] ?? 'VND'),
            'locale' => (string) ($context['locale'] ?? str_replace('_', '-', get_locale())),
        ];
    }

    /**
     * Chuẩn hoá khoảng thời gian về đúng giá trị mà bảng thực sự dựng.
     *
     * Public vì shortcode phải ghi CHÍNH giá trị này vào data-attribute. Nếu shortcode
     * ghi giá trị thô của người dùng (days="90", from="2026-13-40") thì lần render đầu
     * vẫn đúng — provider đã kẹp lại — nhưng lần đổi chi nhánh sau đó gửi giá trị thô
     * lên route /grid và bị validate từ chối, làm bảng đứng im kèm lỗi.
     *
     * @return array{from:string,days:int}
     */
    public static function normalize_range(string $from, int $days): array {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) !== 1) {
            $from = (string) wp_date('Y-m-d');
        }

        return [
            'from' => $from,
            'days' => max(1, min(self::MAX_DAYS, $days === 0 ? self::DEFAULT_DAYS : $days)),
        ];
    }

    /**
     * Cột ngày: sinh từ khoảng thời gian, nhãn thứ lấy theo ngôn ngữ của site.
     *
     * Đây là dữ liệu suy ra từ tham số, không phải dữ liệu viết cứng: đổi `from`/`days`
     * là đổi toàn bộ cột bên trái.
     *
     * @param array<string,mixed> $context
     * @return array<int,array<string,mixed>>
     */
    private function days(array $context): array {
        $timezone = wp_timezone();
        $today = (string) wp_date('Y-m-d');

        try {
            $cursor = new DateTimeImmutable($context['from'] . ' 00:00:00', $timezone);
        } catch (Exception $error) {
            return [];
        }

        $out = [];
        for ($index = 0; $index < (int) $context['days']; $index++) {
            $date = $cursor->modify('+' . $index . ' day');
            if (!$date instanceof DateTimeImmutable) {
                break;
            }
            $stamp = $date->getTimestamp();
            $weekday = (int) wp_date('N', $stamp);
            $out[] = [
                'date' => $date->format('Y-m-d'),
                'weekday' => (string) wp_date('D', $stamp),
                'label' => (string) wp_date('d/m', $stamp),
                'badge' => '',
                'isWeekend' => $weekday >= 6,
                'isToday' => $date->format('Y-m-d') === $today,
                'disabled' => false,
            ];
        }
        return $out;
    }

    /**
     * Nhãn mặc định của khối tổng tiền. Chỉ là chuỗi giao diện, không phải dữ liệu giá.
     *
     * @return array<string,mixed>
     */
    private function summary(): array {
        return [
            'fees' => [],
            'ctaLabel' => __('Đặt phòng', 'homestay-plugin'),
            'note' => __('Giá hiển thị là tạm tính. Máy chủ xác nhận giá cuối cùng khi đặt phòng.', 'homestay-plugin'),
            'minSlots' => 1,
        ];
    }

    /**
     * @param array<int,array<string,mixed>> $branches
     */
    private function first_enabled_branch(array $branches): string {
        foreach ($branches as $branch) {
            if (empty($branch['disabled'])) {
                return (string) $branch['id'];
            }
        }
        return '';
    }

    /**
     * @param array<string,mixed> $context
     */
    private function filter(string $name, mixed $value, array $context): mixed {
        return apply_filters('hotel_booking_grid_' . $name, $value, $context);
    }
}
