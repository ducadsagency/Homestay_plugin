<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class AdminBookingPageTest extends TestCase {
    public function test_booking_view_exposes_scoped_period_popover_without_inline_script(): void {
        $view = file_get_contents(HOTEL_BOOKING_DIR . 'admin/views/bookings-list.php');

        self::assertNotFalse($view);
        self::assertStringContainsString('data-hb-period', $view);
        self::assertStringContainsString('name="createdPreset"', $view);
        self::assertStringContainsString('name="createdFrom"', $view);
        self::assertStringContainsString('name="createdTo"', $view);
        self::assertStringNotContainsString('<script', $view);
    }

    public function test_export_columns_only_expose_allowlisted_booking_fields(): void {
        $columns = Hotel_Booking_Bookings_Page::export_columns();

        self::assertSame([
            'code' => 'Mã đặt phòng',
            'createdDate' => 'Thời gian đặt',
            'customerName' => 'Khách hàng',
            'status' => 'Trạng thái',
            'saleChannelName' => 'Kênh bán',
            'checkInTime' => 'Thời gian nhận',
            'checkOutTime' => 'Thời gian trả',
            'total' => 'Tổng tiền',
            'isCompletedPayment' => 'Đã thanh toán',
        ], $columns);
        self::assertArrayNotHasKey('rawPayload', $columns);
        self::assertArrayNotHasKey('uuid', $columns);
    }

    public function test_export_neutralizes_spreadsheet_formula_cells(): void {
        $method = new ReflectionMethod(Hotel_Booking_Bookings_Page::class, 'csv_cell');
        $method->setAccessible(true);

        self::assertSame("'=SUM(1,1)", $method->invoke(null, '=SUM(1,1)'));
        self::assertSame("'+123", $method->invoke(null, '+123'));
        self::assertSame("'-123", $method->invoke(null, '-123'));
        self::assertSame("'@cmd", $method->invoke(null, '@cmd'));
        self::assertSame('DP001', $method->invoke(null, 'DP001'));
    }

    public function test_list_urls_keep_stay_ranges_as_date_inputs(): void {
        $method = new ReflectionMethod(Hotel_Booking_Bookings_Page::class, 'list_url_args');
        $method->setAccessible(true);
        $args = $method->invoke(null, [
            'page' => 1,
            'branchId' => null,
            'status' => null,
            'saleChannelId' => null,
            'payment' => null,
            'search' => '',
            'createdPreset' => 'all',
            'createdFrom' => null,
            'createdTo' => null,
            'checkInFrom' => '2026-09-01 00:00:00',
            'checkInTo' => '2026-09-02 23:59:59',
            'checkOutFrom' => '2026-09-03 00:00:00',
            'checkOutTo' => '2026-09-04 23:59:59',
            'orderby' => 'createdDate',
            'order' => 'DESC',
        ]);

        self::assertSame('2026-09-01', $args['checkInFrom']);
        self::assertSame('2026-09-02', $args['checkInTo']);
        self::assertSame('2026-09-03', $args['checkOutFrom']);
        self::assertSame('2026-09-04', $args['checkOutTo']);
    }

    public function test_dashboard_assets_support_a_closed_period_popover_and_operations_order_sync(): void {
        $css = file_get_contents(HOTEL_BOOKING_DIR . 'assets/admin.css');
        $operations = file_get_contents(HOTEL_BOOKING_DIR . 'admin/class-hotel-booking-operations-page.php');

        self::assertStringContainsString('.hotel-booking-admin .hb-period-popover[hidden]', (string) $css);
        self::assertStringContainsString('ACTION_SYNC_ORDERS', (string) $operations);
        self::assertStringContainsString('sync_all_orders()', (string) $operations);
    }
}
