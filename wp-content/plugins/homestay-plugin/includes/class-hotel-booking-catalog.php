<?php
defined('ABSPATH') || exit;

final class Hotel_Booking_Catalog {
    public static function branches(array $rows): array {
        return array_values(array_filter(array_map(static fn($row) => is_array($row) && isset($row['id']) ? [
            'id' => (int) $row['id'], 'name' => (string) ($row['branchName'] ?? $row['name'] ?? ''), 'code' => (string) ($row['branchCode'] ?? $row['code'] ?? ''),
            'address' => (string) ($row['address'] ?? ''), 'isActive' => (bool) ($row['isActive'] ?? true),
        ] : null, $rows)));
    }

    public static function room_classes(array $rows): array {
        return array_values(array_filter(array_map(static fn($row) => is_array($row) && isset($row['id']) ? [
            'id' => (int) $row['id'], 'name' => (string) ($row['name'] ?? ''), 'description' => (string) ($row['description'] ?? ''),
            'images' => self::images($row['productImages'] ?? []), 'basePrice' => (float) ($row['basePrice'] ?? 0), 'productType' => (int) ($row['productType'] ?? 6),
        ] : null, $rows)));
    }

    public static function availability(array $rows): array {
        return array_values(array_filter(array_map(static function ($row) {
            if (!is_array($row) || !isset($row['id'])) return null;
            $available = max(0, (int) ($row['totalAvailableRoom'] ?? 0));
            return [
                'roomClassId' => (int) $row['id'], 'name' => (string) ($row['name'] ?? ''), 'images' => self::images($row['productImages'] ?? []),
                'availableQuantity' => $available, 'price' => (float) ($row['basePrice'] ?? 0), 'version' => (int) ($row['version'] ?? 0),
                'status' => $available > 0 ? 'available' : 'booked', 'promotion' => null,
            ];
        }, $rows)));
    }

    public static function products(array $rows): array {
        return array_values(array_filter(array_map(static fn($row) => is_array($row) && isset($row['productId']) ? [
            'productId' => (int) $row['productId'], 'code' => (string) ($row['code'] ?? ''), 'name' => (string) ($row['name'] ?? ''),
            'description' => (string) ($row['description'] ?? ''), 'unit' => (string) ($row['unit'] ?? ''), 'images' => self::images($row['productImages'] ?? []),
            'price' => (float) ($row['basePrice'] ?? 0), 'available' => (bool) ($row['allowsSale'] ?? false), 'productType' => (int) ($row['productType'] ?? 0),
        ] : null, $rows)));
    }

    private static function images(mixed $images): array {
        if (!is_array($images)) return [];
        return array_values(array_filter(array_map(static fn($image) => is_array($image) && !empty($image['Image']) ? (string) $image['Image'] : null, $images)));
    }
}
