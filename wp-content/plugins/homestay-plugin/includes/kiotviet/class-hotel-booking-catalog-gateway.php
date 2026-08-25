<?php
/**
 * Cổng đọc catalog KiotViet: branch, room class, availability, product, pricebook,
 * sale channel — kèm cache TTL ngắn (document.md §7).
 *
 * ĐÂY LÀ NƠI DUY NHẤT chứa giả định về endpoint và tên tham số của nhóm catalog.
 * Tài liệu được cung cấp mới có 9.1/9.2/9.3/10.1 (db.md §30) nên toàn bộ hằng số
 * ASSUMED_* dưới đây phải đối chiếu lại khi có tài liệu — xem docs/missing-kiotviet-docs.md.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Catalog_Gateway implements Hotel_Booking_Catalog_Source {
    // Tên tham số đã đối chiếu với tài liệu KiotViet (docs/kiotviet/api-docs.txt mục 4 và 8.1).
    private const PARAM_BRANCH_IDS = 'branchIds';
    private const PARAM_START = 'startDate';
    private const PARAM_END = 'endDate';
    private const PARAM_ACTIVE = 'IsActive';
    private const PARAM_SEARCH = 'Name';

    private const PAGE_SIZE = 100;
    private const TTL_CATALOG = 300;
    private const TTL_AVAILABILITY = 60;

    public function __construct(
        private readonly Hotel_Booking_Client $client,
        private readonly Hotel_Booking_Cache_Repository $cache
    ) {}

    public static function create(): self {
        return new self(Hotel_Booking_Client::create(), Hotel_Booking_Cache_Repository::make());
    }

    /** @return array<int,array<string,mixed>> */
    public function branches(): array {
        return $this->remember('branches', self::TTL_CATALOG, fn(): array => Hotel_Booking_Client::rows(
            $this->client->get('branches', ['pageSize' => self::PAGE_SIZE, 'pageIndex' => 1])
        ));
    }

    /**
     * Danh mục hạng phòng (tĩnh: tên, ảnh, giá niêm yết). Dùng cache DB.
     *
     * @return array<int,array<string,mixed>>
     */
    public function room_classes(int $branchId): array {
        $cached = $this->cache->get_fresh(Hotel_Booking_Cache_Repository::RESOURCE_ROOM_CLASS, $branchId);
        if ($cached !== []) {
            return $cached;
        }
        $now = Hotel_Booking_DateTime::now();
        $rows = $this->fetch_room_classes($branchId, $now, $now->modify('+1 day'));
        $this->cache->put_many(Hotel_Booking_Cache_Repository::RESOURCE_ROOM_CLASS, $branchId, $rows, self::TTL_CATALOG);
        return $rows;
    }

    /**
     * Availability phụ thuộc khoảng thời gian nên KHÔNG dùng cache DB theo branch,
     * chỉ dùng transient TTL rất ngắn để chịu được burst request.
     *
     * @return array<int,array<string,mixed>>
     */
    public function availability(int $branchId, DateTimeImmutable $checkInTime, DateTimeImmutable $checkOutTime): array {
        $key = 'avail:' . $branchId . ':' . $checkInTime->getTimestamp() . ':' . $checkOutTime->getTimestamp();
        return $this->remember($key, self::TTL_AVAILABILITY, fn(): array => $this->fetch_room_classes($branchId, $checkInTime, $checkOutTime));
    }

    /**
     * @param array<string,mixed> $filters
     * @return array<int,array<string,mixed>>
     */
    public function products(int $branchId, array $filters = []): array {
        if ($filters === []) {
            $cached = $this->cache->get_fresh(Hotel_Booking_Cache_Repository::RESOURCE_PRODUCT, $branchId);
            if ($cached !== []) {
                return $cached;
            }
        }
        // Tài liệu mục 4 KHÔNG có tham số branchId cho /product — hàng hóa thuộc về cả
        // cửa hàng, không theo chi nhánh. branchId chỉ dùng làm khoá cache phía plugin.
        $query = array_merge([
            'pageSize' => self::PAGE_SIZE,
            'pageIndex' => 1,
            self::PARAM_ACTIVE => 'true',
        ], $filters);
        $rows = Hotel_Booking_Client::rows($this->client->get('product', $query));
        if ($filters === []) {
            $this->cache->put_many(Hotel_Booking_Cache_Repository::RESOURCE_PRODUCT, $branchId, $rows, self::TTL_CATALOG);
        }
        return $rows;
    }

    /**
     * Bảng giá đang hiệu lực cho một chi nhánh.
     *
     * Lưu ý quan trọng theo tài liệu mục 5: endpoint danh sách `/pricebook` KHÔNG trả về
     * `priceBookDetails`; chỉ `/pricebook/{id}` mới có. Vì vậy phải lấy danh sách trước,
     * lọc bảng giá còn hiệu lực và áp dụng cho chi nhánh, rồi mới gọi chi tiết.
     *
     * @return array<int,string> productId => chuỗi DECIMAL
     */
    public function pricebook(int $branchId): array {
        $books = $this->remember('pricebook:list', self::TTL_CATALOG, fn(): array => Hotel_Booking_Client::rows(
            $this->client->get('pricebook', [
                'includePriceBookBranch' => 'true',
                'pageSize' => self::PAGE_SIZE,
                'pageIndex' => 1,
            ])
        ));

        $applicable = [];
        foreach ($books as $book) {
            $id = isset($book['id']) ? (int) $book['id'] : 0;
            if ($id <= 0 || empty($book['isActive'])) {
                continue;
            }
            if (!$this->pricebook_applies($book, $branchId) || !self::pricebook_in_effect($book)) {
                continue;
            }
            $applicable[] = $id;
        }
        if ($applicable === []) {
            return [];
        }

        $prices = [];
        foreach ($applicable as $id) {
            foreach ($this->pricebook_details($id) as $detail) {
                $productId = isset($detail['productId']) ? (int) $detail['productId'] : 0;
                if ($productId <= 0 || !is_numeric($detail['price'] ?? null)) {
                    continue;
                }
                // Bảng giá đứng sau ghi đè bảng giá đứng trước, giữ đúng thứ tự KiotViet trả về.
                $prices[$productId] = Hotel_Booking_Money::from($detail['price'])->to_decimal();
            }
        }
        return $prices;
    }

    /**
     * Chi tiết một bảng giá. Trả về mảng `priceBookDetails`.
     *
     * CHƯA HỖ TRỢ: `applyCondition` (Priority, DayOfWeeks, Dates) và `priceSteps` —
     * tài liệu có mô tả nhưng nghiệp vụ áp dụng chưa được chốt. Xem
     * docs/missing-kiotviet-docs.md.
     *
     * @return array<int,array<string,mixed>>
     */
    private function pricebook_details(int $pricebookId): array {
        return $this->remember('pricebook:' . $pricebookId, self::TTL_CATALOG, function () use ($pricebookId): array {
            $rows = Hotel_Booking_Client::rows($this->client->get('pricebook/' . $pricebookId));
            $details = [];
            foreach ($rows as $book) {
                foreach (($book['priceBookDetails'] ?? []) as $detail) {
                    if (is_array($detail)) {
                        $details[] = $detail;
                    }
                }
            }
            return $details;
        });
    }

    /** Bảng giá còn trong khoảng startDate/endDate hay không. */
    private static function pricebook_in_effect(array $book): bool {
        $now = time();
        $start = isset($book['startDate']) ? Hotel_Booking_DateTime::try_parse((string) $book['startDate']) : null;
        $end = isset($book['endDate']) ? Hotel_Booking_DateTime::try_parse((string) $book['endDate']) : null;
        if ($start !== null && $start->getTimestamp() > $now) {
            return false;
        }
        return !($end !== null && $end->getTimestamp() < $now);
    }

    /**
     * @param array<string,mixed> $filters
     * @return array<int,array<string,mixed>>
     */
    public function sale_channels(array $filters = []): array {
        // db.md §16: pageSize mặc định 50, tối đa 100.
        $query = array_merge(['pageIndex' => 1, 'pageSize' => 50], $filters);
        $query['pageSize'] = min(100, max(1, (int) $query['pageSize']));
        return Hotel_Booking_Client::rows($this->client->get('sale-channels', $query));
    }

    /** Xoá cache availability sau event Order (document.md §7). */
    public static function invalidate(?int $branchId = null): void {
        Hotel_Booking_Cache_Repository::make()->invalidate($branchId);
        // Transient availability hết hạn sau 60 giây nên chỉ cần tăng namespace là đủ.
        update_option('hotel_booking_cache_epoch', (string) time(), false);
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function fetch_room_classes(int $branchId, DateTimeImmutable $from, DateTimeImmutable $to): array {
        return Hotel_Booking_Client::rows($this->client->get('room-class', [
            // Tài liệu 8.1 khai báo branchIds là int[]; gửi dạng branchIds[]= sẽ không bind.
            self::PARAM_BRANCH_IDS => $branchId,
            self::PARAM_START => Hotel_Booking_DateTime::for_kiotviet_query($from),
            self::PARAM_END => Hotel_Booking_DateTime::for_kiotviet_query($to),
            'pageSize' => self::PAGE_SIZE,
            'pageIndex' => 1,
        ]));
    }

    /** @param array<string,mixed> $pricebook */
    private function pricebook_applies(array $pricebook, int $branchId): bool {
        if (!empty($pricebook['isGlobal'])) {
            return true;
        }
        $branches = $pricebook['priceBookBranches'] ?? [];
        if (!is_array($branches) || $branches === []) {
            return true;
        }
        foreach ($branches as $branch) {
            if (is_array($branch) && (int) ($branch['branchId'] ?? 0) === $branchId) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param callable():array<int,mixed> $producer
     * @return array<int,mixed>
     */
    private function remember(string $key, int $ttl, callable $producer): array {
        $epoch = (string) get_option('hotel_booking_cache_epoch', '0');
        $transient = 'hb_cat_' . md5($epoch . '|' . $key);
        $cached = get_transient($transient);
        if (is_array($cached)) {
            return $cached;
        }
        $value = $producer();
        set_transient($transient, $value, $ttl);
        return $value;
    }
}
