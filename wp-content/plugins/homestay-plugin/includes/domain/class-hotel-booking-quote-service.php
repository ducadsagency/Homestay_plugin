<?php
/**
 * Báo giá server-side (document.md §6 bước 3-5, Task 4).
 *
 * Nguyên tắc: mọi con số tiền đều tính lại từ dữ liệu KiotViet vừa đọc. Giá trị
 * price/total/discount/version do frontend gửi lên KHÔNG bao giờ tới được đây — chúng
 * đã bị Hotel_Booking_Booking_Request loại bỏ.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Quote_Service {
    private const QUOTE_TTL = 300;

    public function __construct(
        private readonly Hotel_Booking_Catalog_Source $catalog,
        private readonly Hotel_Booking_Promotion_Engine $promotions
    ) {}

    public static function create(): self {
        return new self(Hotel_Booking_Catalog_Gateway::create(), new Hotel_Booking_Promotion_Engine());
    }

    /**
     * @throws Hotel_Booking_Conflict_Exception khi hết phòng hoặc sản phẩm không bán được.
     */
    public function quote(Hotel_Booking_Booking_Request $request): Hotel_Booking_Quote_Result {
        $cart = $request->cart();
        $branchId = $cart->branchId();

        $available = self::index(
            $this->catalog->availability($branchId, $cart->checkInTime(), $cart->checkOutTime()),
            'id'
        );
        $conflicts = [];
        $roomSubtotal = Hotel_Booking_Money::zero();
        $lines = [];
        $verified = [];
        $promotionInput = [];

        foreach ($cart->room_classes() as $selection) {
            $id = $selection['id'];
            $quantity = $selection['quantity'];
            $room = $available[$id] ?? null;

            if (!is_array($room)) {
                $conflicts[] = Hotel_Booking_Conflict_Exception::room_class_unavailable($id);
                continue;
            }
            $rawPrice = Hotel_Booking_Catalog_Dto::room_price($room, $cart->counterType());
            if ($rawPrice === null) {
                $conflicts[] = Hotel_Booking_Conflict_Exception::room_class_unavailable($id);
                continue;
            }
            if (array_key_exists('allowsSale', $room) && !$room['allowsSale']) {
                $conflicts[] = Hotel_Booking_Conflict_Exception::room_class_unavailable($id);
                continue;
            }
            if (!isset($room['totalAvailableRoom']) || !is_numeric($room['totalAvailableRoom'])) {
                // Không xác định được số phòng trống thì KHÔNG được đoán là còn phòng.
                $conflicts[] = Hotel_Booking_Conflict_Exception::room_class_unavailable($id);
                continue;
            }
            $availableQuantity = max(0, (int) $room['totalAvailableRoom']);
            if ($availableQuantity < $quantity) {
                $conflicts[] = Hotel_Booking_Conflict_Exception::room_class_quantity($id, $quantity, $availableQuantity);
                continue;
            }

            $unitPrice = Hotel_Booking_Money::from($rawPrice);
            $lineTotal = $unitPrice->times($quantity);
            $roomSubtotal = $roomSubtotal->plus($lineTotal);
            $version = (int) ($room['version'] ?? 0);

            $lines[] = [
                'type' => 'roomClass',
                'id' => $id,
                'name' => (string) ($room['name'] ?? ''),
                'quantity' => $quantity,
                'unitPrice' => $unitPrice->to_number(),
                'lineTotal' => $lineTotal->to_number(),
            ];
            // Giữ nguyên đúng 5 field mà db.md §5 quy định cho phần tử roomClasses.
            $verified[] = [
                'id' => $id,
                'quantity' => $quantity,
                'price' => $unitPrice->to_decimal(),
                'note' => $selection['note'],
                'version' => $version,
            ];
            $promotionInput[] = ['id' => $id, 'quantity' => $quantity, 'lineTotal' => $lineTotal];
        }

        [$addonSubtotal, $addonLines, $addonDisplayLines, $addonConflicts] = $this->quote_addons($request->addons(), $branchId);
        $conflicts = array_merge($conflicts, $addonConflicts);

        if ($conflicts !== []) {
            throw Hotel_Booking_Conflict_Exception::from($conflicts);
        }

        $promotion = $this->promotions->apply($promotionInput);

        return new Hotel_Booking_Quote_Result(
            $roomSubtotal,
            $addonSubtotal,
            $promotion['discount'],
            array_merge($lines, $addonDisplayLines),
            $verified,
            $addonLines,
            $promotion['applied'],
            self::QUOTE_TTL
        );
    }

    /**
     * @param array<int,array{productId:int,quantity:int}> $addons
     * @return array{0:Hotel_Booking_Money,1:array<int,array<string,mixed>>,2:array<int,array<string,mixed>>,3:array<int,array<string,mixed>>}
     */
    private function quote_addons(array $addons, int $branchId): array {
        $subtotal = Hotel_Booking_Money::zero();
        $lines = [];
        $displayLines = [];
        $conflicts = [];
        if ($addons === []) {
            return [$subtotal, $lines, $displayLines, $conflicts];
        }

        $products = self::index_products($this->catalog->products($branchId));
        $pricebook = $this->catalog->pricebook($branchId);

        foreach ($addons as $selection) {
            $productId = $selection['productId'];
            $quantity = $selection['quantity'];
            $product = $products[$productId] ?? null;

            if (!is_array($product)) {
                $conflicts[] = Hotel_Booking_Conflict_Exception::product($productId, 'not_found');
                continue;
            }
            if (empty($product['allowsSale'])) {
                $conflicts[] = Hotel_Booking_Conflict_Exception::product($productId, 'not_allows_sale');
                continue;
            }
            // Bảng giá của chi nhánh được ưu tiên hơn basePrice trên product.
            $rawPrice = $pricebook[$productId] ?? ($product['basePrice'] ?? null);
            if (!is_numeric($rawPrice)) {
                $conflicts[] = Hotel_Booking_Conflict_Exception::product($productId, 'price_unavailable');
                continue;
            }

            $unitPrice = Hotel_Booking_Money::from($rawPrice);
            $lineTotal = $unitPrice->times($quantity);
            $subtotal = $subtotal->plus($lineTotal);

            $lines[] = [
                'productId' => $productId,
                'quantity' => $quantity,
                'unitPrice' => $unitPrice->to_decimal(),
                'lineTotal' => $lineTotal->to_decimal(),
            ];
            $displayLines[] = [
                'type' => 'addon',
                'productId' => $productId,
                'name' => (string) ($product['name'] ?? ''),
                'quantity' => $quantity,
                'unitPrice' => $unitPrice->to_number(),
                'lineTotal' => $lineTotal->to_number(),
            ];
        }
        return [$subtotal, $lines, $displayLines, $conflicts];
    }

    /**
     * Lập chỉ mục hàng hóa. Tài liệu mục 4 dùng khoá `id`, còn Order Detail dùng
     * `productId` cho cùng thực thể, nên phải chấp nhận cả hai.
     *
     * @param array<int,array<string,mixed>> $rows
     * @return array<int,array<string,mixed>>
     */
    private static function index_products(array $rows): array {
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = Hotel_Booking_Catalog_Dto::product_id($row);
            if ($id > 0) {
                $out[$id] = $row;
            }
        }
        return $out;
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @return array<int,array<string,mixed>>
     */
    private static function index(array $rows, string $field): array {
        $out = [];
        foreach ($rows as $row) {
            if (is_array($row) && isset($row[$field]) && is_numeric($row[$field])) {
                $out[(int) $row[$field]] = $row;
            }
        }
        return $out;
    }
}
