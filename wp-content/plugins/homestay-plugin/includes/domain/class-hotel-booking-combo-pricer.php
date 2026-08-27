<?php
/**
 * Tính tiền cho các ô khách đã chọn.
 *
 * Lớp thuần: không $wpdb, không hàm WordPress, nhận mảng trả mảng. Nhờ vậy PHPUnit phủ
 * được toàn bộ bảng giá thật mà không phải dựng WordPress.
 *
 * "Liền kề" ở đây là sortOrder LIÊN TIẾP, không phải giờ sát nhau. Mọi phòng đều chừa ít
 * nhất một tiếng dọn phòng giữa hai ca, nên so sánh endMinute với startMinute sẽ không
 * bao giờ khớp và mọi combo sẽ mất giảm giá.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Combo_Pricer {
    public const SCOPE_GLOBAL = 'global';
    public const SCOPE_BRANCH = 'branch';
    public const SCOPE_ROOM = 'room';

    /** Thứ tự tra quy tắc: hết tầng này mới xuống tầng sau. */
    private const SCOPE_ORDER = [self::SCOPE_ROOM, self::SCOPE_BRANCH, self::SCOPE_GLOBAL];

    /**
     * @param array<int,array<string,mixed>> $lines roomId, branchId, slotId, slotDate, sortOrder, price
     * @param array<int,array<string,mixed>> $rules scope, refId, slotCount, discountPercent
     * @return array<string,mixed> subtotal, discount, total, runs
     */
    public static function price(array $lines, array $rules): array {
        $runs = [];
        $subtotal = Hotel_Booking_Money::zero();
        $total = Hotel_Booking_Money::zero();

        foreach (self::runs($lines) as $run) {
            $base = Hotel_Booking_Money::zero();
            $slotIds = [];
            foreach ($run as $line) {
                $base = $base->plus(Hotel_Booking_Money::from($line['price']));
                $slotIds[] = (int) $line['slotId'];
            }
            $count = count($run);
            $percent = $count < 2 ? '0' : self::percent_for($run[0], $count, $rules);
            $discount = self::apply_percent($base, $percent);
            $runTotal = $base->minus($discount);

            $runs[] = [
                'roomId' => (int) $run[0]['roomId'],
                'slotDate' => (string) $run[0]['slotDate'],
                'slotIds' => $slotIds,
                'count' => $count,
                'percent' => $percent,
                'base' => $base->to_decimal(),
                'discount' => $discount->to_decimal(),
                'total' => $runTotal->to_decimal(),
            ];
            $subtotal = $subtotal->plus($base);
            $total = $total->plus($runTotal);
        }

        return [
            'subtotal' => $subtotal->to_decimal(),
            'discount' => $subtotal->minus($total)->to_decimal(),
            'total' => $total->to_decimal(),
            'runs' => $runs,
        ];
    }

    /**
     * Gom theo (phòng, ngày) rồi cắt thành các dải có sortOrder liên tiếp.
     *
     * @param array<int,array<string,mixed>> $lines
     * @return array<int,array<int,array<string,mixed>>>
     */
    private static function runs(array $lines): array {
        $groups = [];
        foreach ($lines as $line) {
            $key = (int) $line['roomId'] . '|' . (string) $line['slotDate'];
            $groups[$key][] = $line;
        }

        $out = [];
        foreach ($groups as $group) {
            usort($group, static fn(array $a, array $b): int => (int) $a['sortOrder'] <=> (int) $b['sortOrder']);
            $current = [];
            $previous = null;
            foreach ($group as $line) {
                $order = (int) $line['sortOrder'];
                if ($previous !== null && $order !== $previous + 1) {
                    $out[] = $current;
                    $current = [];
                }
                $current[] = $line;
                $previous = $order;
            }
            if ($current !== []) {
                $out[] = $current;
            }
        }
        return $out;
    }

    /**
     * Tra phần trăm giảm: tầng phòng trước, hết mới xuống cơ sở, rồi mới tới mặc định.
     *
     * Gộp chung các tầng rồi lấy dòng lớn nhất <= n sẽ ra sai. Ví dụ phòng CAM chỉ có
     * dòng slotCount=4; chọn 3 ca phải rơi xuống mặc định 30%, không phải giữ nguyên 42%.
     *
     * @param array<string,mixed> $line
     * @param array<int,array<string,mixed>> $rules
     */
    private static function percent_for(array $line, int $count, array $rules): string {
        foreach (self::SCOPE_ORDER as $scope) {
            $refId = match ($scope) {
                self::SCOPE_ROOM => (int) $line['roomId'],
                self::SCOPE_BRANCH => (int) $line['branchId'],
                default => 0,
            };
            $best = null;
            $bestCount = 0;
            foreach ($rules as $rule) {
                if ((string) $rule['scope'] !== $scope || (int) $rule['refId'] !== $refId) {
                    continue;
                }
                $slotCount = (int) $rule['slotCount'];
                if ($slotCount > $count || $slotCount < $bestCount) {
                    continue;
                }
                $best = (string) $rule['discountPercent'];
                $bestCount = $slotCount;
            }
            if ($best !== null) {
                return $best;
            }
        }
        return '0';
    }

    /** Nhân phần trăm bằng số nguyên đơn vị nhỏ nhất, làm tròn nửa lên. */
    private static function apply_percent(Hotel_Booking_Money $base, string $percent): Hotel_Booking_Money {
        $rate = Hotel_Booking_Money::from($percent)->units();
        if ($rate === 0) {
            return Hotel_Booking_Money::zero();
        }
        $divisor = 100 * (10 ** Hotel_Booking_Money::SCALE);
        $product = $base->units() * $rate;
        $units = intdiv($product, $divisor);
        if ($product % $divisor >= intdiv($divisor, 2)) {
            $units++;
        }
        return Hotel_Booking_Money::from_units($units);
    }
}
