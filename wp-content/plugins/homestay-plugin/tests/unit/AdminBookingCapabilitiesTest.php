<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class AdminBookingCapabilitiesTest extends TestCase {
    protected function setUp(): void {
        $GLOBALS['hb_test_roles'] = [];
        $GLOBALS['hb_test_current_user_caps'] = [];
    }

    public function test_administrator_receives_only_dashboard_capabilities_idempotently(): void {
        $administrator = new Hotel_Booking_Test_Role();
        $GLOBALS['hb_test_roles']['administrator'] = $administrator;

        Hotel_Booking_Admin_Capabilities::ensure_administrator_caps();
        Hotel_Booking_Admin_Capabilities::ensure_administrator_caps();

        self::assertSame([
            'view_hotel_bookings' => true,
            'export_hotel_bookings' => true,
        ], $administrator->caps());
    }

    public function test_export_requires_both_view_and_export_capabilities(): void {
        $GLOBALS['hb_test_current_user_caps'] = [
            'view_hotel_bookings' => true,
            'export_hotel_bookings' => true,
        ];

        self::assertTrue(Hotel_Booking_Admin_Capabilities::can_view());
        self::assertTrue(Hotel_Booking_Admin_Capabilities::can_export());

        $GLOBALS['hb_test_current_user_caps'] = [
            'export_hotel_bookings' => true,
        ];

        self::assertFalse(Hotel_Booking_Admin_Capabilities::can_view());
        self::assertFalse(Hotel_Booking_Admin_Capabilities::can_export());
    }
}
