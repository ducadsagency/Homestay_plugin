<?php
/**
 * Chuẩn hoá payload KiotViet thành DTO công khai.
 *
 * document.md §5: "Frontend không đọc trực tiếp database table hoặc raw KiotViet payload."
 * Vì vậy mọi field trả ra ngoài đều đi qua whitelist ở đây.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Catalog_Dto {
    public const STATUS_AVAILABLE = 'available';
    public const STATUS_BOOKED = 'booked';
    public const STATUS_UNAVAILABLE = 'unavailable';

    /**
     * @param array<int,array<string,mixed>> $rows
     * @return array<int,array<string,mixed>>
     */
    public static function branches(array $rows): array {
        $items = [];
        foreach ($rows as $row) {
            $id = isset($row['id']) ? (int) $row['id'] : 0;
            if ($id <= 0) {
                continue;
            }
            $items[] = [
                'id' => $id,
                'name' => (string) ($row['branchName'] ?? $row['name'] ?? ''),
                'code' => (string) ($row['branchCode'] ?? $row['code'] ?? ''),
                'address' => (string) ($row['address'] ?? ''),
                'isActive' => (bool) ($row['isActive'] ?? true),
            ];
        }
        return $items;
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @return array<int,array<string,mixed>>
     */
    public static function room_classes(array $rows): array {
        $items = [];
        foreach ($rows as $row) {
            $id = isset($row['id']) ? (int) $row['id'] : 0;
            if ($id <= 0) {
                continue;
            }
            $items[] = [
                'id' => $id,
                'name' => (string) ($row['name'] ?? ''),
                'description' => (string) ($row['description'] ?? ''),
                'images' => self::images($row['productImages'] ?? []),
                'basePrice' => self::price($row['basePrice'] ?? null),
                'productType' => (int) ($row['productType'] ?? 6),
            ];
        }
        return $items;
    }

    /**
     * DTO availability với đủ 3 trạng thái theo document.md §5.1.
     *
     * Cách suy ra:
     *   unavailable = KiotViet không cho bán hạng phòng này, hoặc không trả về số phòng
     *                 trống nên plugin KHÔNG thể khẳng định là còn hay hết;
     *   booked      = còn bán nhưng số phòng trống = 0;
     *   available   = số phòng trống > 0.
     *
     * `selected` cố ý không có mặt: document.md §5.1 quy định đó là state của frontend.
     *
     * @param array<int,array<string,mixed>> $rows
     * @param array<int,array<string,mixed>|null> $promotions roomClassId => promotion|null
     * @return array<int,array<string,mixed>>
     */
    public static function availability(array $rows, array $promotions = [], int $counterType = 0): array {
        $items = [];
        foreach ($rows as $row) {
            $id = isset($row['id']) ? (int) $row['id'] : 0;
            if ($id <= 0) {
                continue;
            }
            $sellable = !array_key_exists('allowsSale', $row) || (bool) $row['allowsSale'];
            $hasCount = isset($row['totalAvailableRoom']) && is_numeric($row['totalAvailableRoom']);
            $quantity = $hasCount ? max(0, (int) $row['totalAvailableRoom']) : 0;

            if (!$sellable || !$hasCount) {
                $status = self::STATUS_UNAVAILABLE;
            } elseif ($quantity > 0) {
                $status = self::STATUS_AVAILABLE;
            } else {
                $status = self::STATUS_BOOKED;
            }

            $items[] = [
                'roomClassId' => $id,
                'name' => (string) ($row['name'] ?? ''),
                'images' => self::images($row['productImages'] ?? []),
                'availableQuantity' => $status === self::STATUS_UNAVAILABLE ? 0 : $quantity,
                'price' => self::price(self::room_price($row, $counterType)),
                'version' => (int) ($row['version'] ?? 0),
                'status' => $status,
                'promotion' => $promotions[$id] ?? null,
            ];
        }
        return $items;
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @param array<int,string> $pricebook productId => giá đã áp bảng giá
     * @return array<int,array<string,mixed>>
     */
    public static function products(array $rows, array $pricebook = []): array {
        $items = [];
        foreach ($rows as $row) {
            // Tài liệu mục 4: response hàng hóa dùng khoá `id`. Vẫn chấp nhận `productId`
            // vì Order Detail (mục 9.1) lại gọi cùng thực thể đó là `productId`.
            $productId = self::product_id($row);
            if ($productId <= 0) {
                continue;
            }
            $items[] = [
                'productId' => $productId,
                'code' => (string) ($row['code'] ?? ''),
                'name' => (string) ($row['name'] ?? ''),
                'description' => (string) ($row['description'] ?? ''),
                'unit' => (string) ($row['unit'] ?? ''),
                'images' => self::images($row['productImages'] ?? []),
                'price' => self::price($pricebook[$productId] ?? ($row['basePrice'] ?? null)),
                'available' => (bool) ($row['allowsSale'] ?? false),
                'productType' => (int) ($row['productType'] ?? 0),
            ];
        }
        return $items;
    }

    /**
     * GIẢ ĐỊNH: tài liệu chưa xác nhận cấu trúc phần tử của `productImages`. Chấp nhận
     * cả `Image` (chữ I hoa như code cũ dùng) lẫn vài biến thể thường gặp để không mất
     * ảnh nếu đoán sai — xem docs/missing-kiotviet-docs.md §2.
     *
     * @return string[]
     */
    private static function images(mixed $images): array {
        if (!is_array($images)) {
            return [];
        }
        $urls = [];
        foreach ($images as $image) {
            if (is_string($image) && $image !== '') {
                $urls[] = $image;
                continue;
            }
            if (!is_array($image)) {
                continue;
            }
            foreach (['Image', 'image', 'url', 'Url'] as $field) {
                if (!empty($image[$field]) && is_string($image[$field])) {
                    $urls[] = $image[$field];
                    break;
                }
            }
        }
        return array_values(array_unique($urls));
    }

    /**
     * Đơn giá hạng phòng theo hình thức lưu trú.
     *
     * Tài liệu mục 8.1 trả về `pricePerHour`, `pricePerDay`, `pricePerNight`,
     * `pricePerMonth` bên cạnh `basePrice`. Lấy thẳng `basePrice` cho mọi counterType là
     * sai giá — ví dụ trong tài liệu basePrice là 100.000 nhưng giá đêm là 700.000.
     *
     * Giá theo hình thức lưu trú bằng 0 coi như chưa cấu hình và rơi về `basePrice`.
     * Đây là nguồn duy nhất quyết định đơn giá phòng, dùng chung cho cả DTO lẫn báo giá,
     * để giá hiển thị và giá tính tiền không lệch nhau.
     *
     * @param array<string,mixed> $room
     */
    public static function room_price(array $room, int $counterType): int|float|string|null {
        $field = match ($counterType) {
            1 => 'pricePerHour',
            2 => 'pricePerDay',
            3 => 'pricePerNight',
            4 => 'pricePerMonth',
            default => null,
        };
        if ($field !== null && isset($room[$field]) && is_numeric($room[$field]) && (float) $room[$field] > 0) {
            return $room[$field];
        }
        return isset($room['basePrice']) && is_numeric($room['basePrice']) ? $room['basePrice'] : null;
    }

    /**
     * Id hàng hóa, chấp nhận cả hai tên khoá mà tài liệu dùng ở hai chỗ khác nhau.
     *
     * @param array<string,mixed> $row
     */
    public static function product_id(array $row): int {
        foreach (['productId', 'id'] as $field) {
            if (isset($row[$field]) && is_numeric($row[$field])) {
                return (int) $row[$field];
            }
        }
        return 0;
    }

    /** Giá trả ra ngoài luôn đi qua Money để không lệch số. */
    private static function price(mixed $value): float {
        if (!is_numeric($value)) {
            return 0.0;
        }
        try {
            return Hotel_Booking_Money::from($value)->to_number();
        } catch (InvalidArgumentException $error) {
            return 0.0;
        }
    }
}
