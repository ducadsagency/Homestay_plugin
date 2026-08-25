<?php
/**
 * Catalog giả cho test quote/booking.
 */
declare(strict_types=1);

final class Hotel_Booking_Fake_Catalog implements Hotel_Booking_Catalog_Source {
    /**
     * @param array<int,array<string,mixed>> $availability
     * @param array<int,array<string,mixed>> $products
     * @param array<int,string> $pricebook
     */
    public function __construct(
        private array $availability = [],
        private array $products = [],
        private array $pricebook = []
    ) {}

    public function branches(): array {
        return [['id' => 1, 'name' => 'Chi nhánh 1', 'isActive' => true]];
    }

    public function room_classes(int $branchId): array {
        return $this->availability;
    }

    public function availability(int $branchId, DateTimeImmutable $checkInTime, DateTimeImmutable $checkOutTime): array {
        return $this->availability;
    }

    public function products(int $branchId, array $filters = []): array {
        return $this->products;
    }

    public function pricebook(int $branchId): array {
        return $this->pricebook;
    }
}
