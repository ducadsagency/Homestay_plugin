<?php
defined('ABSPATH') || exit;

final class Hotel_Booking_Quote_Service {
    public static function quote(array $roomSelection, array $addonSelection, array $rooms, array $products): array {
        $roomSubtotal = 0.0;
        $addonSubtotal = 0.0;
        $roomLines = [];
        $addonLines = [];

        foreach ($roomSelection as $selection) {
            $id = (int) ($selection['id'] ?? 0);
            $quantity = (int) ($selection['quantity'] ?? 0);
            $room = $rooms[$id] ?? null;
            if ($id <= 0 || $quantity <= 0 || !is_array($room) || (int) ($room['totalAvailableRoom'] ?? 0) < $quantity || !isset($room['basePrice'], $room['version'])) {
                throw new InvalidArgumentException('Hạng phòng không còn hợp lệ theo KiotViet.');
            }
            $unitPrice = (float) $room['basePrice'];
            $lineTotal = $unitPrice * $quantity;
            $roomSubtotal += $lineTotal;
            $roomLines[] = ['id' => $id, 'quantity' => $quantity, 'unitPrice' => $unitPrice, 'lineTotal' => $lineTotal, 'version' => (int) $room['version']];
        }

        foreach ($addonSelection as $selection) {
            $productId = (int) ($selection['productId'] ?? 0);
            $quantity = (int) ($selection['quantity'] ?? 0);
            $product = $products[$productId] ?? null;
            if ($productId <= 0 || $quantity <= 0 || !is_array($product) || empty($product['allowsSale']) || !isset($product['basePrice'])) {
                throw new InvalidArgumentException('Sản phẩm mua thêm không còn hợp lệ theo KiotViet.');
            }
            $unitPrice = (float) $product['basePrice'];
            $lineTotal = $unitPrice * $quantity;
            $addonSubtotal += $lineTotal;
            $addonLines[] = ['productId' => $productId, 'quantity' => $quantity, 'unitPrice' => $unitPrice, 'lineTotal' => $lineTotal];
        }

        return [
            'roomSubtotal' => $roomSubtotal,
            'addonSubtotal' => $addonSubtotal,
            'promotionDiscount' => 0.0,
            'total' => $roomSubtotal + $addonSubtotal,
            'roomLines' => $roomLines,
            'addonLines' => $addonLines,
            'expiresAt' => gmdate('c', time() + 300),
        ];
    }
}
