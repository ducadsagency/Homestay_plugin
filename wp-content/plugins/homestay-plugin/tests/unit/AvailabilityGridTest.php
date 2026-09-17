<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class AvailabilityGridTest extends TestCase {
    public function test_dung_grid_tu_lich_va_du_lieu_kiotviet(): void {
        $catalog = new class implements Hotel_Booking_Catalog_Source {
            public array $requests = [];

            public function branches(): array {
                return [['id' => 10, 'branchName' => 'HOME 2', 'isActive' => true]];
            }

            public function room_classes(int $branchId): array {
                return [];
            }

            public function availability(int $branchId, DateTimeImmutable $checkInTime, DateTimeImmutable $checkOutTime): array {
                $this->requests[] = [$branchId, $checkInTime, $checkOutTime];
                return [[
                    'id' => 50,
                    'name' => 'Phòng Xanh',
                    'totalAvailableRoom' => 1,
                    'pricePerHour' => '240000',
                ]];
            }

            public function products(int $branchId, array $filters = []): array {
                return [];
            }

            public function pricebook(int $branchId): array {
                return [];
            }
        };

        $grid = new Hotel_Booking_Availability_Grid($catalog, [[
            'branchName' => 'HOME 2',
            'rooms' => [[
                'name' => 'Phòng Xanh',
                'slots' => [
                    ['start' => '09:00', 'end' => '12:00'],
                    ['start' => '21:00', 'end' => '08:00'],
                ],
            ]],
        ]]);

        $result = $grid->for_branch(10, new DateTimeImmutable('2030-01-10T00:00:00+07:00'), 1);

        self::assertSame('HOME 2', $result['branch']['name']);
        self::assertCount(1, $result['rooms']);
        self::assertSame(50, $result['rooms'][0]['roomClassId']);
        self::assertSame(240000.0, $result['rooms'][0]['slots'][0]['price']);
        self::assertSame('available', $result['rooms'][0]['slots'][0]['status']);
        self::assertSame('2030-01-10T09:00:00+07:00', $result['rooms'][0]['slots'][0]['checkInTime']);
        self::assertSame('2030-01-11T08:00:00+07:00', $result['rooms'][0]['slots'][1]['checkOutTime']);
        self::assertCount(2, $catalog->requests);
    }

    public function test_tra_grid_rong_khi_chi_nhanh_chua_co_lich_cau_hinh(): void {
        $catalog = new Hotel_Booking_Fake_Catalog();
        $grid = new Hotel_Booking_Availability_Grid($catalog, [[
            'branchName' => 'HOME 2',
            'rooms' => [],
        ]]);

        $result = $grid->for_branch(1, new DateTimeImmutable('2030-01-10T00:00:00+07:00'), 1);

        self::assertSame([], $result['rooms']);
    }
}
