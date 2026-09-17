<?php
/**
 * Normalizes untrusted dashboard query parameters into local-mirror filters.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Admin_Booking_Query {
    private const ORDER_BY = [
        'code' => 'o.code', 'createdDate' => 'o.createdDate', 'customerName' => 'o.customerName',
        'saleChannel' => 'o.saleChannelId', 'checkInTime' => 'stay.checkInTime',
        'checkOutTime' => 'stay.checkOutTime', 'total' => 'o.total',
    ];

    private const CREATED_PRESETS = [
        'all', 'today', 'yesterday', 'this_week', 'last_week', 'this_month', 'last_month',
        'this_quarter', 'last_quarter', 'custom',
    ];

    /**
     * @param array<string,mixed> $request
     * @return array{branchId:int|null,status:int|null,saleChannelId:int|null,payment:string|null,search:string,createdPreset:string,createdFrom:string|null,createdTo:string|null,checkInFrom:string|null,checkInTo:string|null,checkOutFrom:string|null,checkOutTo:string|null,orderby:string,order:string,page:int,perPage:int}
     */
    public static function from_request(array $request, DateTimeImmutable $now): array {
        $preset = self::enum($request['createdPreset'] ?? null, self::CREATED_PRESETS, 'all');
        [$createdFrom, $createdTo] = self::created_bounds($preset, $request, $now);

        return [
            'branchId' => self::positive_int($request['branchId'] ?? null),
            'status' => self::status($request['status'] ?? null),
            'saleChannelId' => self::positive_int($request['saleChannelId'] ?? null),
            'payment' => self::enum($request['payment'] ?? null, ['paid', 'unpaid'], null),
            'search' => self::text($request['search'] ?? $request['s'] ?? null),
            'createdPreset' => $preset,
            'createdFrom' => $createdFrom,
            'createdTo' => $createdTo,
            'checkInFrom' => self::day_boundary($request['checkInFrom'] ?? null, $now->getTimezone(), false),
            'checkInTo' => self::day_boundary($request['checkInTo'] ?? null, $now->getTimezone(), true),
            'checkOutFrom' => self::day_boundary($request['checkOutFrom'] ?? null, $now->getTimezone(), false),
            'checkOutTo' => self::day_boundary($request['checkOutTo'] ?? null, $now->getTimezone(), true),
            'orderby' => self::enum($request['orderby'] ?? null, array_keys(self::ORDER_BY), 'createdDate'),
            'order' => strtolower((string) ($request['order'] ?? '')) === 'asc' ? 'ASC' : 'DESC',
            'page' => max(1, self::integer($request['page'] ?? null, 1)),
            'perPage' => min(100, max(1, self::integer($request['perPage'] ?? null, 20))),
        ];
    }

    /**
     * @param array<string,mixed> $request
     * @return array{0:string|null,1:string|null}
     */
    private static function created_bounds(string $preset, array $request, DateTimeImmutable $now): array {
        $today = $now->setTime(0, 0, 0);
        if ($preset === 'all') {
            return [null, null];
        }
        if ($preset === 'custom') {
            return [
                self::day_boundary($request['createdFrom'] ?? null, $now->getTimezone(), false),
                self::day_boundary($request['createdTo'] ?? null, $now->getTimezone(), true),
            ];
        }

        $weekStart = $today->modify('-' . ((int) $today->format('N') - 1) . ' days');
        $monthStart = $today->setDate((int) $today->format('Y'), (int) $today->format('m'), 1);
        $quarterMonth = ((int) floor(((int) $today->format('n') - 1) / 3) * 3) + 1;
        $quarterStart = $today->setDate((int) $today->format('Y'), $quarterMonth, 1);

        [$from, $to] = match ($preset) {
            'today' => [$today, $today],
            'yesterday' => [$today->modify('-1 day'), $today->modify('-1 day')],
            'this_week' => [$weekStart, $weekStart->modify('+6 days')],
            'last_week' => [$weekStart->modify('-7 days'), $weekStart->modify('-1 day')],
            'this_month' => [$monthStart, $monthStart->modify('+1 month')->modify('-1 day')],
            'last_month' => [$monthStart->modify('-1 month'), $monthStart->modify('-1 day')],
            'this_quarter' => [$quarterStart, $quarterStart->modify('+3 months')->modify('-1 day')],
            'last_quarter' => [$quarterStart->modify('-3 months'), $quarterStart->modify('-1 day')],
            default => [$today, $today],
        };

        return [$from->format('Y-m-d 00:00:00'), $to->format('Y-m-d 23:59:59')];
    }

    private static function day_boundary(mixed $value, DateTimeZone $timezone, bool $endOfDay): ?string {
        if (!is_scalar($value) || !is_string($value) || $value === '') {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $timezone);
        $errors = DateTimeImmutable::getLastErrors();
        if ($date === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            return null;
        }
        return $date->format('Y-m-d') . ($endOfDay ? ' 23:59:59' : ' 00:00:00');
    }

    /** @param string[] $allowed */
    private static function enum(mixed $value, array $allowed, ?string $fallback): ?string {
        return is_string($value) && in_array($value, $allowed, true) ? $value : $fallback;
    }

    private static function positive_int(mixed $value): ?int {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }

    private static function status(mixed $value): ?int {
        $status = self::positive_int($value);
        return in_array($status, [1, 2, 3, 4], true) ? $status : null;
    }

    private static function text(mixed $value): string {
        return is_scalar($value) ? trim(strip_tags((string) $value)) : '';
    }

    private static function integer(mixed $value, int $fallback): int {
        return is_numeric($value) ? (int) $value : $fallback;
    }
}
