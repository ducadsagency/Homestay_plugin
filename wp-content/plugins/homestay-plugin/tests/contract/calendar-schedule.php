<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

/** @param mixed $actual @param mixed $expected */
function hb_contract_same(mixed $expected, mixed $actual, string $message): void {
    if ($expected !== $actual) {
        throw new RuntimeException($message . '\nExpected: ' . var_export($expected, true) . '\nActual: ' . var_export($actual, true));
    }
}

function hb_contract_slot(string $checkIn, string $checkOut): array {
    return [
        'checkInTime' => new DateTimeImmutable($checkIn),
        'checkOutTime' => new DateTimeImmutable($checkOut),
    ];
}

$schedule = new Hotel_Booking_Calendar_Schedule([[
    'branchName' => 'Branch A',
    'rooms' => [[
        'name' => 'Room A',
        'slots' => [
            ['start' => '09:00', 'end' => '12:00'],
            ['start' => '13:00', 'end' => '16:00'],
            ['start' => '17:00', 'end' => '20:00'],
            ['start' => '21:00', 'end' => '08:00'],
        ],
    ]],
]]);

$twoAdjacent = $schedule->selected_range('Branch A', 'Room A', [
    hb_contract_slot('2030-01-10T09:00:00+07:00', '2030-01-10T12:00:00+07:00'),
    hb_contract_slot('2030-01-10T13:00:00+07:00', '2030-01-10T16:00:00+07:00'),
]);
hb_contract_same(2, $twoAdjacent['slotCount'] ?? null, 'Hai ô kề nhau có gap vận hành phải được tính là 2 khung.');

$skipped = $schedule->selected_range('Branch A', 'Room A', [
    hb_contract_slot('2030-01-10T09:00:00+07:00', '2030-01-10T12:00:00+07:00'),
    hb_contract_slot('2030-01-10T17:00:00+07:00', '2030-01-10T20:00:00+07:00'),
]);
hb_contract_same(null, $skipped, 'Bỏ qua ô ở giữa phải bị từ chối.');

$foreignOffset = $schedule->selected_range('Branch A', 'Room A', [
    hb_contract_slot('2030-01-10T09:00:00+00:00', '2030-01-10T12:00:00+00:00'),
    hb_contract_slot('2030-01-10T13:00:00+00:00', '2030-01-10T16:00:00+00:00'),
]);
hb_contract_same(null, $foreignOffset, 'Timezone khác timezone KiotViet không được map theo giờ tường vào schedule.');

hb_contract_same([], $schedule->slots_for_room('Branch A', 'Room A', new DateTimeImmutable('2030-01-10T00:00:00+07:00'), 33), 'Không được sinh schedule vượt quá giới hạn ngày dùng chung.');

$centralSchedule = new Hotel_Booking_Calendar_Schedule();
$centralSlots = $centralSchedule->slots_for_room('Chi nhánh trung tâm', 'Chung', new DateTimeImmutable('2030-01-10T00:00:00+07:00'), 1);
hb_contract_same(13, count($centralSlots), 'Chi nhánh trung tâm phải có 13 ô đặt một giờ từ 09:00 đến 22:00.');
hb_contract_same('09:00', $centralSlots[0]['checkInTime']->format('H:i') ?? null, 'Ô đầu của Chi nhánh trung tâm phải bắt đầu lúc 09:00.');
hb_contract_same('22:00', $centralSlots[12]['checkOutTime']->format('H:i') ?? null, 'Ô cuối của Chi nhánh trung tâm phải kết thúc lúc 22:00.');
$centralTwoHours = $centralSchedule->selected_range('Chi nhánh trung tâm', 'Chung', [$centralSlots[0], $centralSlots[1]]);
hb_contract_same(2, $centralTwoHours['slotCount'] ?? null, 'Hai ô một giờ liền nhau của Chi nhánh trung tâm phải là một selection hợp lệ.');

$overnight = $schedule->selected_range('Branch A', 'Room A', [
    hb_contract_slot('2030-01-10T21:00:00+07:00', '2030-01-11T08:00:00+07:00'),
    hb_contract_slot('2030-01-11T09:00:00+07:00', '2030-01-11T12:00:00+07:00'),
]);
hb_contract_same(2, $overnight['slotCount'] ?? null, 'Ô cuối ngày và ô đầu ngày sau phải kề nhau theo schedule.');

$catalog = new class implements Hotel_Booking_Catalog_Source {
    public function branches(): array {
        return [['id' => 7, 'branchName' => 'Branch A']];
    }
    public function room_classes(int $branchId): array { return []; }
    public function availability(int $branchId, DateTimeImmutable $checkInTime, DateTimeImmutable $checkOutTime): array {
        return [[
            'id' => 70,
            'name' => 'Room A',
            'totalAvailableRoom' => 1,
            'pricePerHour' => '120000',
        ]];
    }
    public function products(int $branchId, array $filters = []): array { return []; }
    public function pricebook(int $branchId): array { return []; }
};
$grid = new Hotel_Booking_Availability_Grid($catalog, [[
    'branchName' => 'Branch A',
    'rooms' => [[
        'name' => 'Room A',
        'slots' => [['start' => '09:00', 'end' => '12:00']],
    ]],
]]);
$gridResult = $grid->for_branch(7, new DateTimeImmutable('2030-01-10T00:00:00+07:00'), 1);
hb_contract_same(70, $gridResult['rooms'][0]['roomClassId'] ?? null, 'Grid phải giữ room class KiotViet sau khi dùng schedule chung.');
hb_contract_same('09:00–12:00', $gridResult['rooms'][0]['slots'][0]['displayTime'] ?? null, 'Grid phải giữ shape hiển thị slot.');
hb_contract_same(true, array_key_exists('promotion', $gridResult['rooms'][0]['slots'][0]), 'Grid phải giữ field promotion để tương thích contract.');
hb_contract_same(null, $gridResult['rooms'][0]['slots'][0]['promotion'], 'Grid không được tự áp khuyến mãi theo room class.');

echo "PASS: calendar schedule accepts adjacent cells and rejects skipped cells\n";
