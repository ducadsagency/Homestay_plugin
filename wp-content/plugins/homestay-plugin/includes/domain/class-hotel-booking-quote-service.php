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

    private readonly Hotel_Booking_Calendar_Schedule $schedule;

    public function __construct(
        private readonly Hotel_Booking_Catalog_Source $catalog,
        private readonly Hotel_Booking_Promotion_Engine $promotions,
        ?Hotel_Booking_Calendar_Schedule $schedule = null
    ) {
        $this->schedule = $schedule ?? new Hotel_Booking_Calendar_Schedule();
    }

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
        $verifiedRoomNames = [];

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
            $verifiedRoomNames[$id] = (string) ($room['name'] ?? '');
        }

        [$addonSubtotal, $addonLines, $addonDisplayLines, $addonConflicts] = $this->quote_addons($request->addons(), $branchId);
        $conflicts = array_merge($conflicts, $addonConflicts);

        if ($conflicts !== []) {
            throw Hotel_Booking_Conflict_Exception::from($conflicts);
        }

        $promotionDiscount = Hotel_Booking_Money::zero();
        $promotionDto = null;
        $appliedPromotions = [];
        $slotCount = $this->validated_slot_count($request, $verifiedRoomNames);
        if ($slotCount !== null) {
            $rule = $this->promotions->best_match($branchId, $slotCount, $cart->total_quantity());
            if ($rule !== null) {
                $reducedSubtotal = Hotel_Booking_Money::zero();
                foreach ($verified as $index => $room) {
                    $unitPrice = self::discounted_unit_price(Hotel_Booking_Money::from($room['price']), $rule['percent']);
                    $lineTotal = $unitPrice->times($room['quantity']);
                    $reducedSubtotal = $reducedSubtotal->plus($lineTotal);

                    $verified[$index]['price'] = $unitPrice->to_decimal();
                    $lines[$index]['unitPrice'] = $unitPrice->to_number();
                    $lines[$index]['lineTotal'] = $lineTotal->to_number();
                }

                $promotionDiscount = $roomSubtotal->minus($reducedSubtotal);
                $promotionDto = [
                    'ruleId' => $rule['id'],
                    'percent' => $rule['percent'],
                    'minimumConsecutiveSlots' => $rule['minimumConsecutiveSlots'],
                    'minimumRooms' => $rule['minimumRooms'],
                    'discount' => $promotionDiscount->to_number(),
                ];
                $appliedPromotions[] = [
                    'ruleCode' => $rule['id'],
                    'amount' => $promotionDiscount->to_decimal(),
                    'meta' => [
                        'percent' => $rule['percent'],
                        'minimumConsecutiveSlots' => $rule['minimumConsecutiveSlots'],
                        'minimumRooms' => $rule['minimumRooms'],
                        'slotCount' => $slotCount,
                        'roomQuantity' => $cart->total_quantity(),
                    ],
                ];
            }
        }

        return new Hotel_Booking_Quote_Result(
            $roomSubtotal,
            $addonSubtotal,
            $promotionDiscount,
            array_merge($lines, $addonDisplayLines),
            $verified,
            $addonLines,
            $appliedPromotions,
            self::QUOTE_TTL,
            $promotionDto
        );
    }

    /**
     * @param array<int,string> $verifiedRoomNames roomClassId => tên KiotViet vừa xác minh
     */
    private function validated_slot_count(Hotel_Booking_Booking_Request $request, array $verifiedRoomNames): ?int {
        $selection = $request->slot_selection();
        if ($selection === null) {
            return null;
        }

        $cart = $request->cart();
        $branchName = '';
        foreach (Hotel_Booking_Catalog_Dto::branches($this->catalog->branches()) as $branch) {
            if ((int) $branch['id'] === $cart->branchId()) {
                $branchName = trim((string) $branch['name']);
                break;
            }
        }
        if ($branchName === '') {
            throw new InvalidArgumentException('Không xác minh được chi nhánh cho slotSelection.');
        }

        $shared = null;
        foreach ($selection as $roomSelection) {
            $roomClassId = $roomSelection['roomClassId'];
            $roomName = trim($verifiedRoomNames[$roomClassId] ?? '');
            if ($roomName === '') {
                throw new InvalidArgumentException('Không xác minh được hạng phòng cho slotSelection.');
            }
            $range = $this->schedule->selected_range($branchName, $roomName, $roomSelection['slots']);
            if ($range === null) {
                throw new InvalidArgumentException('Các ô trong slotSelection phải liền kề theo lịch.');
            }
            if ($range['checkInTime']->getTimestamp() !== $cart->checkInTime()->getTimestamp()
                || $range['checkOutTime']->getTimestamp() !== $cart->checkOutTime()->getTimestamp()) {
                throw new InvalidArgumentException('slotSelection không khớp khoảng thời gian của cart.');
            }
            if ($shared !== null
                && ($range['slotCount'] !== $shared['slotCount']
                    || $range['checkInTime']->getTimestamp() !== $shared['checkInTime']->getTimestamp()
                    || $range['checkOutTime']->getTimestamp() !== $shared['checkOutTime']->getTimestamp())) {
                throw new InvalidArgumentException('Mọi hạng phòng phải dùng cùng dải ô lịch.');
            }
            $shared = $range;
        }

        return $shared['slotCount'] ?? null;
    }

    /**
     * Làm tròn đơn giá giảm đúng một lần về số nguyên mà KiotViet nhận, để quote và
     * `roomClasses[].price` không lệch nhau ở phần thập phân.
     */
    private static function discounted_unit_price(Hotel_Booking_Money $unitPrice, int $percent): Hotel_Booking_Money {
        $remainingPercent = 100 - $percent;
        $discountedUnits = intdiv(($unitPrice->units() * $remainingPercent) + 50, 100);
        $precise = Hotel_Booking_Money::from_units($discountedUnits);
        return Hotel_Booking_Money::from($precise->to_kiotviet_amount());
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
