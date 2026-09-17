<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if (!class_exists('wpdb')) {
    class wpdb {
        public string $prefix = 'wp_';
        /** @var array<int,array{0:string,1:array<int,mixed>}> */
        public array $prepared = [];
        /** @var array<int,array<string,mixed>> */
        public array $results = [];
        public mixed $countResult = 0;

        public function prepare(string $sql, mixed ...$args): string {
            $this->prepared[] = [$sql, $args];
            return $sql;
        }

        /** @return array<int,array<string,mixed>> */
        public function get_results(string $sql, mixed $output): array {
            return $this->results;
        }

        public function get_var(string $sql): mixed {
            return $this->countResult;
        }

        public function esc_like(string $value): string {
            return addcslashes($value, '_%\\');
        }

        public function reset_queries(): void {
            $this->prepared = [];
        }
    }
}

if (!defined('ARRAY_A')) {
    define('ARRAY_A', 'ARRAY_A');
}

final class AdminBookingQueryTest extends TestCase {
    public function test_this_month_preset_becomes_local_day_boundaries(): void {
        $filters = Hotel_Booking_Admin_Booking_Query::from_request(
            ['createdPreset' => 'this_month', 'orderby' => 'total', 'order' => 'asc'],
            new DateTimeImmutable('2026-09-12 10:00:00', new DateTimeZone('Asia/Ho_Chi_Minh'))
        );

        self::assertSame('2026-09-01 00:00:00', $filters['createdFrom']);
        self::assertSame('2026-09-30 23:59:59', $filters['createdTo']);
        self::assertSame('total', $filters['orderby']);
        self::assertSame('ASC', $filters['order']);
    }

    public function test_unknown_sort_and_payment_fall_back_safely(): void {
        $filters = Hotel_Booking_Admin_Booking_Query::from_request(
            ['orderby' => 'total;DROP', 'payment' => 'paid-ish'],
            new DateTimeImmutable('2026-09-12')
        );

        self::assertSame('createdDate', $filters['orderby']);
        self::assertSame('DESC', $filters['order']);
        self::assertNull($filters['payment']);
    }

    public function test_paginate_keeps_legacy_rest_cursor_query_and_tie_break(): void {
        $db = new wpdb();
        $repository = new Hotel_Booking_Order_Repository($db);
        $cursor = base64_encode('2026-09-10 09:00:00|11111111-1111-1111-1111-111111111111');

        $repository->paginate([
            'branchId' => 9,
            'status' => 3,
            'createdFrom' => '2026-09-01 00:00:00',
            'createdTo' => '2026-09-30 23:59:59',
            'cursor' => $cursor,
        ], 20);

        [$sql, $args] = $db->prepared[0];
        self::assertStringContainsString('FROM `wp_hotel_orders` WHERE 1=1', $sql);
        self::assertStringContainsString('branchId = %d', $sql);
        self::assertStringContainsString('status = %d', $sql);
        self::assertStringContainsString('createdDate >= %s', $sql);
        self::assertStringContainsString('createdDate <= %s', $sql);
        self::assertStringContainsString('(createdDate < %s OR (createdDate = %s AND uuid < %s))', $sql);
        self::assertStringContainsString('ORDER BY createdDate DESC, uuid DESC LIMIT %d', $sql);
        self::assertStringNotContainsString('kiotviet', strtolower($sql));
        self::assertSame([
            9,
            3,
            '2026-09-01 00:00:00',
            '2026-09-30 23:59:59',
            '2026-09-10 09:00:00',
            '2026-09-10 09:00:00',
            '11111111-1111-1111-1111-111111111111',
            21,
        ], $args);
    }

    public function test_search_and_count_keep_legacy_offset_filters_and_ordering(): void {
        $db = new wpdb();
        $db->countResult = '17';
        $repository = new Hotel_Booking_Order_Repository($db);
        $filters = [
            'branchId' => 9,
            'status' => 3,
            'createdFrom' => '2026-09-01 00:00:00',
            'createdTo' => '2026-09-30 23:59:59',
        ];

        $repository->search($filters, 20, 40);
        [$searchSql, $searchArgs] = $db->prepared[0];
        self::assertStringContainsString('FROM `wp_hotel_orders` WHERE 1=1', $searchSql);
        self::assertStringContainsString('branchId = %d', $searchSql);
        self::assertStringContainsString('status = %d', $searchSql);
        self::assertStringContainsString('createdDate >= %s', $searchSql);
        self::assertStringContainsString('createdDate <= %s', $searchSql);
        self::assertStringContainsString('ORDER BY createdDate DESC, uuid DESC LIMIT %d OFFSET %d', $searchSql);
        self::assertSame([9, 3, '2026-09-01 00:00:00', '2026-09-30 23:59:59', 20, 40], $searchArgs);

        $db->reset_queries();
        self::assertSame(17, $repository->count($filters));
        [$countSql, $countArgs] = $db->prepared[0];
        self::assertStringContainsString('SELECT COUNT(*) FROM `wp_hotel_orders` WHERE 1=1', $countSql);
        self::assertStringContainsString('branchId = %d', $countSql);
        self::assertStringContainsString('status = %d', $countSql);
        self::assertStringContainsString('createdDate >= %s', $countSql);
        self::assertStringContainsString('createdDate <= %s', $countSql);
        self::assertSame([9, 3, '2026-09-01 00:00:00', '2026-09-30 23:59:59'], $countArgs);
    }
}
