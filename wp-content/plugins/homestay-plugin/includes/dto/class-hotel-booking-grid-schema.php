<?php
/**
 * Hợp đồng dữ liệu của bảng lịch đặt phòng.
 *
 * Đây là DTO duy nhất mà giao diện lịch hiểu được. Mọi nguồn dữ liệu (REST, KiotViet,
 * bảng riêng, filter của theme...) chỉ cần trả về đúng hình dạng này là giao diện chạy
 * được, KHÔNG phải sửa một dòng CSS/JS nào.
 *
 * Nguyên tắc giống các DTO khác của plugin:
 *   - whitelist field, bỏ hết field lạ;
 *   - sanitize tại biên, vì dữ liệu có thể đến từ API bên ngoài;
 *   - không bịa dữ liệu: thiếu thì trả mảng rỗng để giao diện hiện trạng thái trống.
 *
 * Không có bất kỳ tên chi nhánh, tên phòng, khung giờ hay khuyến mại nào viết cứng ở đây.
 * Chỉ có 5 trạng thái mặc định theo yêu cầu nghiệp vụ, và chúng cũng ghi đè được.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Grid_Schema {
    /** Ký tự nối khoá ô. Id chứa ký tự này sẽ bị loại bỏ để khoá không nhập nhằng. */
    public const KEY_SEPARATOR = '|';

    /** Màu hợp lệ: hex hoặc rgb()/rgba()/hsl()/hsla(). Chặn CSS injection qua inline style. */
    private const COLOR_PATTERN = '/^(#[0-9a-f]{3,8}|(rgb|hsl)a?\([0-9%.,\s\/deg]+\))$/i';

    /**
     * Chuẩn hoá toàn bộ view-model.
     *
     * @param array<string,mixed> $raw
     * @return array<string,mixed>
     */
    public static function normalize(array $raw): array {
        $statuses = self::statuses($raw['statuses'] ?? []);

        return [
            'currency' => self::text($raw['currency'] ?? 'VND', 8),
            'locale' => self::text($raw['locale'] ?? '', 16),
            'branches' => self::branches($raw['branches'] ?? []),
            'activeBranchId' => self::id($raw['activeBranchId'] ?? ''),
            'statuses' => $statuses,
            'legend' => self::legend($raw['legend'] ?? [], $statuses),
            'days' => self::days($raw['days'] ?? []),
            'rooms' => self::rooms($raw['rooms'] ?? []),
            'cells' => self::cells($raw['cells'] ?? [], $statuses),
            'defaults' => [
                'status' => self::status_key($raw['defaults']['status'] ?? '', $statuses),
            ],
            'promotions' => self::promotions($raw['promotions'] ?? []),
            'summary' => self::summary($raw['summary'] ?? []),
            'display' => self::display($raw['display'] ?? []),
        ];
    }

    /**
     * 5 trạng thái mặc định theo yêu cầu nghiệp vụ. Backend thêm/bớt/đổi màu qua filter
     * `hotel_booking_grid_statuses` mà không cần đụng tới giao diện.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function default_statuses(): array {
        return [
            [
                'key' => 'available',
                'label' => __('Còn trống', 'homestay-plugin'),
                'selectable' => true,
                'icon' => '',
                'colors' => ['bg' => '#ffffff', 'border' => '#1f5f8b', 'text' => '#1f5f8b'],
            ],
            [
                'key' => 'booked',
                'label' => __('Đã đặt', 'homestay-plugin'),
                'selectable' => false,
                'icon' => 'lock',
                'colors' => ['bg' => '#1f5f8b', 'border' => '#1f5f8b', 'text' => '#ffffff'],
            ],
            [
                'key' => 'selected',
                'label' => __('Đang chọn', 'homestay-plugin'),
                'selectable' => true,
                'icon' => 'check',
                'colors' => ['bg' => '#17694a', 'border' => '#0f4c34', 'text' => '#ffffff'],
            ],
            [
                'key' => 'promotion',
                'label' => __('Khuyến mãi', 'homestay-plugin'),
                'selectable' => true,
                'icon' => 'spark',
                'colors' => ['bg' => '#fdf6e3', 'border' => '#d9a300', 'text' => '#7a5b00', 'accent' => '#f0b400'],
            ],
            [
                'key' => 'disabled',
                'label' => __('Không thể đặt', 'homestay-plugin'),
                'selectable' => false,
                'icon' => 'ban',
                'colors' => ['bg' => '#f1f3f5', 'border' => '#d7dbe0', 'text' => '#8b949e'],
            ],
        ];
    }

    /** Khoá tra cứu một ô: phòng | khung giờ | ngày. */
    public static function cell_key(string $roomId, string $slotId, string $date): string {
        return $roomId . self::KEY_SEPARATOR . $slotId . self::KEY_SEPARATOR . $date;
    }

    /* ------------------------------------------------------------ từng khối */

    /** @return array<int,array<string,mixed>> */
    private static function branches(mixed $raw): array {
        $out = [];
        foreach (self::rows($raw) as $row) {
            $id = self::id($row['id'] ?? '');
            if ($id === '') {
                continue;
            }
            $out[] = [
                'id' => $id,
                'name' => self::text($row['name'] ?? '', 120),
                'subtitle' => self::text($row['subtitle'] ?? '', 160),
                'badge' => self::text($row['badge'] ?? '', 40),
                'disabled' => self::flag($row['disabled'] ?? false),
            ];
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private static function statuses(mixed $raw): array {
        $rows = self::rows($raw);
        if ($rows === []) {
            $rows = self::default_statuses();
        }
        $out = [];
        foreach ($rows as $row) {
            $key = sanitize_key((string) ($row['key'] ?? ''));
            if ($key === '' || isset($out[$key])) {
                continue;
            }
            $out[$key] = [
                'key' => $key,
                'label' => self::text($row['label'] ?? $key, 80),
                'description' => self::text($row['description'] ?? '', 200),
                'selectable' => self::flag($row['selectable'] ?? false),
                'icon' => sanitize_key((string) ($row['icon'] ?? '')),
                'colors' => self::colors($row['colors'] ?? []),
            ];
        }
        return array_values($out);
    }

    /**
     * Thứ tự chú thích. Không cấu hình thì lấy đúng thứ tự trạng thái.
     *
     * @param array<int,array<string,mixed>> $statuses
     * @return array<int,string>
     */
    private static function legend(mixed $raw, array $statuses): array {
        $known = array_column($statuses, 'key');
        $keys = [];
        foreach (is_array($raw) ? $raw : [] as $item) {
            $key = sanitize_key(is_array($item) ? (string) ($item['key'] ?? '') : (string) $item);
            if ($key !== '' && in_array($key, $known, true) && !in_array($key, $keys, true)) {
                $keys[] = $key;
            }
        }
        return $keys === [] ? $known : $keys;
    }

    /** @return array<int,array<string,mixed>> */
    private static function days(mixed $raw): array {
        $out = [];
        foreach (self::rows($raw) as $row) {
            $date = self::date($row['date'] ?? '');
            if ($date === '') {
                continue;
            }
            $out[] = [
                'date' => $date,
                'weekday' => self::text($row['weekday'] ?? '', 40),
                'label' => self::text($row['label'] ?? '', 40),
                'badge' => self::text($row['badge'] ?? '', 40),
                'isWeekend' => self::flag($row['isWeekend'] ?? false),
                'isToday' => self::flag($row['isToday'] ?? false),
                'disabled' => self::flag($row['disabled'] ?? false),
            ];
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private static function rooms(mixed $raw): array {
        $out = [];
        foreach (self::rows($raw) as $row) {
            $id = self::id($row['id'] ?? '');
            if ($id === '') {
                continue;
            }
            $out[] = [
                'id' => $id,
                'name' => self::text($row['name'] ?? '', 120),
                'subtitle' => self::text($row['subtitle'] ?? '', 160),
                'colors' => self::colors($row['colors'] ?? []),
                'slots' => self::slots($row['slots'] ?? []),
            ];
        }
        return $out;
    }

    /**
     * Chuẩn hoá danh sách khung giờ của một phòng.
     *
     * sortOrder BẮT BUỘC phải có mặt trong payload gửi trình duyệt. JS định nghĩa "liền kề"
     * bằng đúng số này; trước đây nó suy ra từ vị trí trong mảng, và vị trí mảng chỉ trùng
     * sortOrder khi không ca nào bị lọc bỏ. Repository của trang khách lọc `active = 1`, nên
     * quản trị viên chỉ cần tắt một ca ở giữa là mảng co lại còn sortOrder thật thì không —
     * JS cho chọn hai ca mà máy chủ luôn từ chối. Xem Site_Booking_Service::assert_adjacent().
     *
     * Nguồn nào không cấp sortOrder (ví dụ dữ liệu xem thử) thì đánh số theo thứ tự xuất
     * hiện, giữ nguyên hành vi cũ cho nguồn đó.
     *
     * @return array<int,array<string,mixed>>
     */
    private static function slots(mixed $raw): array {
        $out = [];
        $position = 0;
        foreach (self::rows($raw) as $row) {
            $id = self::id($row['id'] ?? '');
            if ($id === '') {
                continue;
            }
            $position++;
            // Phân biệt "nguồn không cấp khoá" với "giá trị bằng 0". Dùng $order > 0 sẽ âm
            // thầm thay một sortOrder 0 hợp lệ bằng vị trí đoán được — đúng loại suy đoán
            // mà cột này sinh ra để chấm dứt.
            $out[] = [
                'id' => $id,
                'sortOrder' => array_key_exists('sortOrder', $row) ? (int) $row['sortOrder'] : $position,
                'label' => self::text($row['label'] ?? '', 60),
                'start' => self::text($row['start'] ?? '', 20),
                'end' => self::text($row['end'] ?? '', 20),
                'duration' => self::text($row['duration'] ?? '', 40),
                'durationMinutes' => max(0, (int) ($row['durationMinutes'] ?? 0)),
                'overnight' => self::flag($row['overnight'] ?? false),
                'icon' => sanitize_key((string) ($row['icon'] ?? '')),
                'price' => self::amount($row['price'] ?? null),
                'note' => self::text($row['note'] ?? '', 120),
            ];
        }
        return $out;
    }

    /**
     * Ma trận ô. Dùng map thay vì mảng 3 chiều để payload nhỏ: ô nào không gửi thì lấy
     * trạng thái mặc định.
     *
     * @param array<int,array<string,mixed>> $statuses
     * @return array<string,array<string,mixed>>
     */
    private static function cells(mixed $raw, array $statuses): array {
        $out = [];
        foreach (is_array($raw) ? $raw : [] as $key => $cell) {
            if (!is_array($cell)) {
                continue;
            }
            $key = self::cell_key_from(is_string($key) ? $key : '', $cell);
            if ($key === '') {
                continue;
            }
            $out[$key] = [
                'status' => self::status_key($cell['status'] ?? '', $statuses),
                'price' => self::amount($cell['price'] ?? null),
                'promotionId' => self::id($cell['promotionId'] ?? ''),
                'label' => self::text($cell['label'] ?? '', 40),
                'note' => self::text($cell['note'] ?? '', 160),
            ];
        }
        return $out;
    }

    /**
     * Chấp nhận cả map "room|slot|date" lẫn list có roomId/slotId/date.
     *
     * @param array<string,mixed> $cell
     */
    private static function cell_key_from(string $key, array $cell): string {
        if ($key !== '' && substr_count($key, self::KEY_SEPARATOR) === 2) {
            $parts = explode(self::KEY_SEPARATOR, $key);
            return self::compose(self::id($parts[0]), self::id($parts[1]), self::date($parts[2]));
        }
        return self::compose(
            self::id($cell['roomId'] ?? ''),
            self::id($cell['slotId'] ?? ''),
            self::date($cell['date'] ?? '')
        );
    }

    private static function compose(string $room, string $slot, string $date): string {
        if ($room === '' || $slot === '' || $date === '') {
            return '';
        }
        return self::cell_key($room, $slot, $date);
    }

    /** @return array<int,array<string,mixed>> */
    private static function promotions(mixed $raw): array {
        $out = [];
        foreach (self::rows($raw) as $row) {
            $id = self::id($row['id'] ?? '');
            if ($id === '') {
                continue;
            }
            $applies = is_array($row['appliesTo'] ?? null) ? $row['appliesTo'] : [];
            $out[] = [
                'id' => $id,
                'title' => self::text($row['title'] ?? '', 160),
                'description' => self::text($row['description'] ?? '', 400),
                'conditions' => self::lines($row['conditions'] ?? []),
                'percent' => max(0.0, min(100.0, (float) ($row['percent'] ?? 0))),
                'tiers' => self::tiers($row['tiers'] ?? []),
                'amount' => self::amount($row['amount'] ?? null) ?? 0.0,
                'bonusMinutes' => max(0, (int) ($row['bonusMinutes'] ?? 0)),
                'startsAt' => self::text($row['startsAt'] ?? '', 40),
                'endsAt' => self::text($row['endsAt'] ?? '', 40),
                'status' => sanitize_key((string) ($row['status'] ?? 'active')),
                'badge' => self::text($row['badge'] ?? '', 40),
                'highlight' => self::flag($row['highlight'] ?? false),
                'appliesTo' => [
                    'rooms' => self::ids($applies['rooms'] ?? []),
                    'slots' => self::ids($applies['slots'] ?? []),
                    'dates' => self::ids($applies['dates'] ?? []),
                    'minSlots' => max(0, (int) ($applies['minSlots'] ?? 0)),
                ],
            ];
        }
        return $out;
    }

    /** @return array<string,mixed> */
    private static function summary(mixed $raw): array {
        $raw = is_array($raw) ? $raw : [];
        $fees = [];
        foreach (self::rows($raw['fees'] ?? []) as $fee) {
            $id = self::id($fee['id'] ?? '');
            if ($id === '') {
                continue;
            }
            $fees[] = [
                'id' => $id,
                'label' => self::text($fee['label'] ?? '', 120),
                'percent' => (float) ($fee['percent'] ?? 0),
                'amount' => self::amount($fee['amount'] ?? null) ?? 0.0,
            ];
        }
        return [
            'fees' => $fees,
            'ctaLabel' => self::text($raw['ctaLabel'] ?? '', 60),
            'ctaUrl' => esc_url_raw((string) ($raw['ctaUrl'] ?? '')),
            'note' => self::text($raw['note'] ?? '', 300),
            'minSlots' => max(0, (int) ($raw['minSlots'] ?? 0)),
        ];
    }

    /**
     * Tham số trình bày. Đây là cấu hình giao diện, không phải dữ liệu nghiệp vụ.
     *
     * @return array<string,mixed>
     */
    private static function display(mixed $raw): array {
        $raw = is_array($raw) ? $raw : [];
        return [
            'showCellPrice' => self::flag($raw['showCellPrice'] ?? true),
            'showSlotPrice' => self::flag($raw['showSlotPrice'] ?? true),
            'multiSelect' => self::flag($raw['multiSelect'] ?? true),
            'cellWidth' => self::clamp($raw['cellWidth'] ?? 104, 64, 320),
            'dayColumnWidth' => self::clamp($raw['dayColumnWidth'] ?? 104, 64, 320),
            'maxHeight' => self::clamp($raw['maxHeight'] ?? 560, 240, 2000),
        ];
    }

    /* ------------------------------------------------------------ tiện ích */

    /** @return array<int,array<string,mixed>> */
    private static function rows(mixed $raw): array {
        if (!is_array($raw)) {
            return [];
        }
        return array_values(array_filter($raw, 'is_array'));
    }

    /** Id an toàn cho khoá ô và cho class CSS. */
    private static function id(mixed $value): string {
        $value = is_scalar($value) ? (string) $value : '';
        $value = preg_replace('/[^A-Za-z0-9_.:-]/', '', $value) ?? '';
        return substr($value, 0, 64);
    }

    /** @return array<int,string> */
    private static function ids(mixed $raw): array {
        $out = [];
        foreach (is_array($raw) ? $raw : [] as $item) {
            $id = self::id($item);
            if ($id !== '' && !in_array($id, $out, true)) {
                $out[] = $id;
            }
        }
        return $out;
    }

    private static function text(mixed $value, int $max): string {
        $value = is_scalar($value) ? (string) $value : '';
        return substr(sanitize_text_field($value), 0, $max);
    }

    /** @return array<int,string> */
    private static function lines(mixed $raw): array {
        $out = [];
        foreach (is_array($raw) ? $raw : [] as $line) {
            $text = self::text($line, 200);
            if ($text !== '') {
                $out[] = $text;
            }
        }
        return $out;
    }

    /**
     * Bảng phần trăm giảm theo số ca liền kề: {"2": 25.0, "3": 30.0}.
     *
     * Khoá là số ca (>= 2), giá trị là phần trăm 0..100.
     *
     * Trình duyệt chỉ cần tra thẳng theo số ca đang chọn, KHÔNG phải cài lại luật "lấy bậc
     * lớn nhất không vượt quá": nguồn đã chạy sẵn luật đó qua chính Combo_Pricer cho từng
     * số ca rồi mới dựng bảng.
     *
     * Bảng có thể THIẾU khoá: tiers_for() bỏ qua những số ca ra 0%. Thiếu khoá là ĐÚNG chứ
     * không phải lỗ hổng — trình duyệt rơi về percent phẳng (0) và máy chủ cũng tính 0% cho
     * đúng số ca đó, hai bên vẫn khớp. Với dữ liệu mẫu thì bảng đặc từ số ca 2 trở lên, vì
     * DEFAULT_COMBO có sẵn bậc 2 áp cho mọi phòng — nhưng đó là tính chất của DỮ LIỆU, mã
     * không bảo đảm điều đó. Đừng viết thêm bất cứ thứ gì dựa trên giả định bảng luôn đặc.
     *
     * @return array<int,float>
     */
    private static function tiers(mixed $raw): array {
        $out = [];
        foreach (is_array($raw) ? $raw : [] as $count => $percent) {
            $count = (int) $count;
            if ($count < 2 || !is_numeric($percent)) {
                continue;
            }
            $out[$count] = max(0.0, min(100.0, (float) $percent));
        }
        return $out;
    }

    private static function date(mixed $value): string {
        $value = is_scalar($value) ? (string) $value : '';
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : '';
    }

    private static function amount(mixed $value): ?float {
        if ($value === null || $value === '' || !is_numeric($value)) {
            return null;
        }
        return round((float) $value, 2);
    }

    private static function flag(mixed $value): bool {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? (bool) $value;
    }

    private static function clamp(mixed $value, int $min, int $max): int {
        return max($min, min($max, (int) $value));
    }

    /** @param array<int,array<string,mixed>> $statuses */
    private static function status_key(mixed $value, array $statuses): string {
        $key = sanitize_key((string) (is_scalar($value) ? $value : ''));
        $known = array_column($statuses, 'key');
        if ($key !== '' && in_array($key, $known, true)) {
            return $key;
        }
        return in_array('available', $known, true) ? 'available' : (string) ($known[0] ?? '');
    }

    /** @return array<string,string> */
    private static function colors(mixed $raw): array {
        $out = [];
        foreach (['bg', 'border', 'text', 'accent'] as $slot) {
            $value = is_array($raw) ? (string) ($raw[$slot] ?? '') : '';
            if ($value !== '' && preg_match(self::COLOR_PATTERN, $value) === 1) {
                $out[$slot] = $value;
            }
        }
        return $out;
    }
}
