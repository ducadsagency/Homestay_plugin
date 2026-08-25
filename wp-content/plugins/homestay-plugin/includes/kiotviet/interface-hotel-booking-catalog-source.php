<?php
/**
 * Nguồn dữ liệu catalog.
 *
 * Tồn tại vì lý do giống Hotel_Booking_Transport: domain layer phải test được mà không
 * cần HTTP thật lẫn $wpdb. document.md Task 4 yêu cầu test quote với nhiều Room Class và
 * với sản phẩm inactive — bất khả thi nếu Quote_Service buộc phải dùng gateway thật.
 */
defined('ABSPATH') || exit;

interface Hotel_Booking_Catalog_Source {
    /** @return array<int,array<string,mixed>> */
    public function branches(): array;

    /** @return array<int,array<string,mixed>> */
    public function room_classes(int $branchId): array;

    /** @return array<int,array<string,mixed>> */
    public function availability(int $branchId, DateTimeImmutable $checkInTime, DateTimeImmutable $checkOutTime): array;

    /**
     * @param array<string,mixed> $filters
     * @return array<int,array<string,mixed>>
     */
    public function products(int $branchId, array $filters = []): array;

    /** @return array<int,string> productId => chuỗi DECIMAL */
    public function pricebook(int $branchId): array;
}
