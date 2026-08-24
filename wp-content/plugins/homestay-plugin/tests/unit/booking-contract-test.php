<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap.php';

hotel_booking_assert(class_exists('Hotel_Booking_Quote_Service'), 'Quote service must exist');
hotel_booking_assert(class_exists('Hotel_Booking_Repository'), 'Repository must exist');
$api = new Hotel_Booking_Api();
foreach (['products', 'pricebook', 'order', 'orders', 'sale_channels'] as $method) {
    hotel_booking_assert(method_exists($api, $method), 'KiotViet API adapter must expose ' . $method . '()');
}
hotel_booking_assert(class_exists('Hotel_Booking_Catalog'), 'Catalog mapper must exist');
$availability = Hotel_Booking_Catalog::availability([['id' => 10, 'name' => 'Deluxe', 'basePrice' => 150000, 'totalAvailableRoom' => 2, 'version' => 4]]);
hotel_booking_assert($availability[0]['status'] === 'available' && $availability[0]['availableQuantity'] === 2, 'Availability DTO must expose stable frontend status');

$input = [
    'customerName' => 'Nguyen Van A',
    'phone' => '0901234567',
    'branchId' => 1,
    'counterType' => 1,
    'checkInTime' => '2026-08-24 10:00:00',
    'checkOutTime' => '2026-08-24 12:00:00',
    'roomClasses' => [['id' => 10, 'quantity' => 2]],
    'addonItems' => [['productId' => 99, 'quantity' => 3]],
];

$withoutName = $input;
unset($withoutName['customerName']);
hotel_booking_assert_throws(
    static fn() => Hotel_Booking_Booking_Request::from_array($withoutName),
    InvalidArgumentException::class,
    'customerName is required by Homestay REST API'
);
hotel_booking_assert(
    Hotel_Booking_Booking_Request::from_array($withoutName, false) instanceof Hotel_Booking_Booking_Request,
    'Quote request may omit customer information before checkout'
);

$quote = Hotel_Booking_Quote_Service::quote(
    $input['roomClasses'], $input['addonItems'],
    [10 => ['id' => 10, 'basePrice' => 150000, 'totalAvailableRoom' => 2, 'version' => 4]],
    [99 => ['productId' => 99, 'basePrice' => 20000, 'allowsSale' => true]]
);
hotel_booking_assert($quote['roomSubtotal'] === 300000.0, 'Room total must use KiotViet price');
hotel_booking_assert($quote['addonSubtotal'] === 60000.0, 'Addon total must use KiotViet price');
hotel_booking_assert($quote['total'] === 360000.0, 'Total must be server calculated');

$forged = $input + ['price' => 1, 'total' => 1, 'discount' => 1, 'status' => 3, 'version' => 99];
hotel_booking_assert(Hotel_Booking_Repository::request_hash($input) === Hotel_Booking_Repository::request_hash($forged), 'Client money/status must not affect idempotency intent');

$payload = Hotel_Booking_Order_Builder::build(
    new Hotel_Booking_Cart(1, 1, '2026-08-24 10:00:00', '2026-08-24 12:00:00'),
    ['phone' => '0901234567', 'customerName' => 'Nguyen Van A'],
    []
);
hotel_booking_assert(!array_key_exists('addonItems', $payload), 'KiotViet order payload must not contain addonItems');

hotel_booking_assert(
    Hotel_Booking_Webhook::is_fresh('2026-08-23T00:00:00+00:00', strtotime('2026-08-23T00:03:00+00:00'), 300),
    'Webhook timestamp must accept UTC ISO-8601'
);

echo "booking-contract-test: OK\n";
