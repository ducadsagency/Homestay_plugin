<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap.php';

/** @param mixed $expected @param mixed $actual */
function hb_quote_same(mixed $expected, mixed $actual, string $message): void {
    if ($expected !== $actual) {
        throw new RuntimeException($message . "\nExpected: " . var_export($expected, true) . "\nActual: " . var_export($actual, true));
    }
}

function hb_quote_throws(callable $callback, string $message): void {
    try {
        $callback();
    } catch (InvalidArgumentException $error) {
        return;
    }
    throw new RuntimeException($message);
}

final class Hotel_Booking_Promotion_Quote_Catalog implements Hotel_Booking_Catalog_Source {
    /** @param array<int,array<string,mixed>> $availability */
    public function __construct(private array $availability) {}

    public function branches(): array {
        return [['id' => 7, 'branchName' => 'Branch A', 'isActive' => true]];
    }

    public function room_classes(int $branchId): array {
        return $this->availability;
    }

    public function availability(int $branchId, DateTimeImmutable $checkInTime, DateTimeImmutable $checkOutTime): array {
        return $this->availability;
    }

    public function products(int $branchId, array $filters = []): array {
        return [['id' => 99, 'name' => 'Nước', 'basePrice' => '20000', 'allowsSale' => true]];
    }

    public function pricebook(int $branchId): array {
        return [];
    }
}

/** @return array<int,array<string,string>> */
function hb_quote_slots(int $fromIndex, int $count, string $offset = '+07:00'): array {
    $times = [
        ['09:00:00', '12:00:00'],
        ['13:00:00', '16:00:00'],
        ['17:00:00', '20:00:00'],
    ];
    $slots = [];
    foreach (array_slice($times, $fromIndex, $count) as [$checkIn, $checkOut]) {
        $slots[] = [
            'checkInTime' => '2030-01-10T' . $checkIn . $offset,
            'checkOutTime' => '2030-01-10T' . $checkOut . $offset,
            // Dữ liệu client giả phải bị bỏ qua.
            'percent' => '99',
        ];
    }
    return $slots;
}

/** @param array<int,array<string,mixed>>|null $slotSelection @param array<string,mixed> $overrides */
function hb_quote_request(?array $slotSelection, array $overrides = []): Hotel_Booking_Booking_Request {
    $input = array_merge([
        'customerName' => 'Khách test',
        'phone' => '0900000000',
        'branchId' => 7,
        'counterType' => 1,
        'checkInTime' => '2030-01-10T09:00:00+07:00',
        'checkOutTime' => '2030-01-10T16:00:00+07:00',
        'roomClasses' => [['id' => 70, 'quantity' => 1, 'price' => 1]],
        'percent' => 99,
        'discount' => 999999,
        'slotCount' => 99,
        'total' => 1,
    ], $overrides);
    if ($slotSelection !== null) {
        $input['slotSelection'] = $slotSelection;
    }
    return Hotel_Booking_Booking_Request::from_array($input, true);
}

/** @param array<int,array<string,mixed>> $availability */
function hb_quote_service(array $availability): Hotel_Booking_Quote_Service {
    $schedule = new Hotel_Booking_Calendar_Schedule([[
        'branchName' => 'Branch A',
        'rooms' => [
            ['name' => 'Room A', 'slots' => [
                ['start' => '09:00', 'end' => '12:00'],
                ['start' => '13:00', 'end' => '16:00'],
                ['start' => '17:00', 'end' => '20:00'],
            ]],
            ['name' => 'Room B', 'slots' => [
                ['start' => '09:00', 'end' => '12:00'],
                ['start' => '13:00', 'end' => '16:00'],
                ['start' => '17:00', 'end' => '20:00'],
            ]],
        ],
    ]]);
    return new Hotel_Booking_Quote_Service(
        new Hotel_Booking_Promotion_Quote_Catalog($availability),
        new Hotel_Booking_Promotion_Engine(),
        $schedule
    );
}

function promotion_quote_contract_test(): void {
    hotel_booking_test_reset();
    update_option(Hotel_Booking_Branch_Promotion_Rules::OPTION, [
        7 => [
            ['id' => 'two-cells', 'active' => true, 'minimumConsecutiveSlots' => 2, 'minimumRooms' => 1, 'percent' => 25],
            ['id' => 'three-cells', 'active' => true, 'minimumConsecutiveSlots' => 3, 'minimumRooms' => 1, 'percent' => 30],
            ['id' => 'two-rooms', 'active' => true, 'minimumConsecutiveSlots' => 2, 'minimumRooms' => 2, 'percent' => 35],
        ],
    ]);

    $availability = [
        ['id' => 70, 'name' => 'Room A', 'pricePerHour' => '500000', 'version' => 3, 'totalAvailableRoom' => 3],
        ['id' => 71, 'name' => 'Room B', 'pricePerHour' => '300000', 'version' => 4, 'totalAvailableRoom' => 3],
    ];
    $service = hb_quote_service($availability);

    $twoCellRequest = hb_quote_request([['roomClassId' => 70, 'slots' => hb_quote_slots(0, 2)]]);
    $twoCellQuote = $service->quote($twoCellRequest);
    hb_quote_same('125000.0000', $twoCellQuote->promotion_discount()->to_decimal(), 'Hai ô liên tiếp phải giảm 25%.');
    hb_quote_same('375000.0000', $twoCellQuote->verified_room_classes()[0]['price'], 'Giá verified phải là giá server đã giảm.');
    hb_quote_same('two-cells', $twoCellQuote->promotion()['ruleId'] ?? null, 'Quote phải công bố đúng một rule do server chọn.');
    hb_quote_same(25, $twoCellQuote->to_public_array()['promotion']['percent'] ?? null, 'Response phải có phần trăm đã xác minh.');
    hb_quote_same('375000', Hotel_Booking_Order_Builder::build($twoCellRequest, $twoCellQuote)['roomClasses'][0]['price'], 'Order Builder phải dùng đúng giá verified sau giảm.');

    $threeCellRequest = hb_quote_request(
        [['roomClassId' => 70, 'slots' => hb_quote_slots(0, 3)]],
        ['checkOutTime' => '2030-01-10T20:00:00+07:00', 'addonItems' => [['productId' => 99, 'quantity' => 2]]]
    );
    $threeCellQuote = $service->quote($threeCellRequest);
    hb_quote_same('150000.0000', $threeCellQuote->promotion_discount()->to_decimal(), 'Ba ô phải chọn rule cao hơn là 30%.');
    hb_quote_same('350000.0000', $threeCellQuote->verified_room_classes()[0]['price'], 'Đơn giá 30% phải được giảm trước khi sang Order Builder.');
    hb_quote_same('40000.0000', $threeCellQuote->addon_subtotal()->to_decimal(), 'Addon phải giữ nguyên giá.');
    hb_quote_same('390000.0000', $threeCellQuote->total()->to_decimal(), 'Tổng chỉ được trừ promotion khỏi tiền phòng.');
    hb_quote_same('150000.0000', $threeCellQuote->applied_promotions()[0]['amount'] ?? null, 'Discount history phải nhận số tiền server tính.');

    $insufficientRooms = $service->quote(hb_quote_request(
        [['roomClassId' => 70, 'slots' => hb_quote_slots(0, 2)]],
        ['roomClasses' => [['id' => 70, 'quantity' => 1]]]
    ));
    hb_quote_same(25, $insufficientRooms->promotion()['percent'] ?? null, 'Rule yêu cầu hai phòng không được áp khi quantity chỉ là một.');

    $legacyQuote = $service->quote(hb_quote_request(null));
    hb_quote_same(null, $legacyQuote->promotion(), 'Request cũ thiếu slotSelection phải giữ giá nguyên và không promotion.');
    hb_quote_same('500000.0000', $legacyQuote->verified_room_classes()[0]['price'], 'Request cũ phải giữ giá KiotViet.');

    $roundingService = hb_quote_service([[
        'id' => 70, 'name' => 'Room A', 'pricePerHour' => '100001', 'version' => 5, 'totalAvailableRoom' => 2,
    ]]);
    $roundingRequest = hb_quote_request([['roomClassId' => 70, 'slots' => hb_quote_slots(0, 2)]]);
    $roundingQuote = $roundingService->quote($roundingRequest);
    hb_quote_same('75001.0000', $roundingQuote->verified_room_classes()[0]['price'], 'Giá lẻ phải làm tròn một lần về đơn vị KiotViet.');
    hb_quote_same('75001', Hotel_Booking_Order_Builder::build($roundingRequest, $roundingQuote)['roomClasses'][0]['price'], 'Quote và payload phải thống nhất sau làm tròn.');
    hb_quote_same('25000.0000', $roundingQuote->promotion_discount()->to_decimal(), 'Discount phải suy ra từ giá gốc trừ giá đã làm tròn.');

    hb_quote_throws(static fn() => $service->quote(hb_quote_request([[
        'roomClassId' => 70,
        'slots' => [hb_quote_slots(0, 1)[0], hb_quote_slots(2, 1)[0]],
    ]], ['checkOutTime' => '2030-01-10T20:00:00+07:00'])), 'Không được chấp nhận selection bỏ qua ô giữa.');

    hb_quote_throws(static fn() => $service->quote(hb_quote_request([[
        'roomClassId' => 70,
        'slots' => hb_quote_slots(0, 2, '+00:00'),
    ]])), 'Không được chấp nhận timestamp có offset làm lệch ô schedule.');

    hb_quote_throws(static fn() => $service->quote(hb_quote_request([
        ['roomClassId' => 70, 'slots' => hb_quote_slots(0, 2)],
        ['roomClassId' => 71, 'slots' => hb_quote_slots(1, 2)],
    ], [
        'roomClasses' => [['id' => 70, 'quantity' => 1], ['id' => 71, 'quantity' => 1]],
    ])), 'Mọi room class phải có cùng dải ô lịch.');

    hb_quote_throws(static fn() => Hotel_Booking_Booking_Request::from_array([
        'branchId' => 7,
        'counterType' => 1,
        'checkInTime' => '2030-01-10T09:00:00+07:00',
        'checkOutTime' => '2030-01-10T16:00:00+07:00',
        'roomClasses' => [['id' => 70, 'quantity' => 1]],
        'slotSelection' => [['roomClassId' => 999, 'slots' => hb_quote_slots(0, 2)]],
    ], false), 'slotSelection không được chứa room class ngoài cart.');

    echo "PASS: promotion quote validates schedule and keeps quote/order prices consistent\n";
}

promotion_quote_contract_test();
