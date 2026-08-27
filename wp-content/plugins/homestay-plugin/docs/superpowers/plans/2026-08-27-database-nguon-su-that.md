# Kế hoạch triển khai: database là nguồn sự thật

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Đảo kiến trúc homestay-plugin để database là nguồn sự thật cho danh mục phòng và tình trạng còn/hết; khách submit thì ghi database trước rồi mới đẩy sang KiotViet.

**Architecture:** Sáu bảng mới tiền tố `hotel_site_` giữ danh mục và booking của website. Một lớp `Hotel_Booking_Site_Catalog` hook vào bốn filter mà `Hotel_Booking_Grid_Provider` đã mở sẵn, nên lưới có dữ liệu mà không phải sửa provider hay schema DTO. Luồng submit chiếm ô bằng `UNIQUE KEY (roomId, slotId, slotDate)` trước mọi lời gọi mạng.

**Tech Stack:** WordPress 6.0+, PHP 8.1+, `$wpdb` + `dbDelta`, PHPUnit 10.5, JavaScript thuần không build step.

**Spec:** `docs/superpowers/specs/2026-08-27-database-nguon-su-that-design.md`

## Global Constraints

- PHP tối thiểu **8.1**. Dùng readonly property và constructor promotion như phần còn lại của codebase.
- Tên lớp phải khớp tên tệp theo quy ước WordPress: `Hotel_Booking_Combo_Pricer` → `class-hotel-booking-combo-pricer.php`. `bin/check-structure.py` sẽ đỏ nếu lệch.
- `bin/check-structure.py` còn báo lỗi khi một ký hiệu `Hotel_Booking_*` được tham chiếu mà chưa có lớp nào định nghĩa. Vì vậy **không được tham chiếu lớp của task sau trong task trước**.
- Mọi tệp PHP mở đầu bằng `<?php` rồi `defined('ABSPATH') || exit;`.
- Tiền tuyệt đối không dùng FLOAT. Mọi phép tính tiền đi qua `Hotel_Booking_Money`; ghi DB bằng `%s` với chuỗi DECIMAL.
- Mọi giá trị vào SQL phải qua `$wpdb->prepare()`. Tên bảng và cột là hằng số trong code.
- Chuỗi hiển thị phải bọc `__($text, 'homestay-plugin')`.
- Giao diện không bao giờ nhận URL hay khoá của KiotViet.
- `POST /order` của KiotViet **không bao giờ retry**.
- Máy phát triển không có PHP CLI. Lệnh `composer test` phải chạy trên môi trường có PHP; nếu không chạy được thì ghi rõ trong commit là chưa xác thực, không được báo là đã pass.

---

### Task 1: Combo_Pricer — tính giá theo dải ca liền kề

Lớp thuần, không `$wpdb`, không hàm WordPress. Đây là lớp duy nhất trong toàn kế hoạch giữ quy tắc giá, và là lớp được test kỹ nhất.

**Files:**
- Create: `includes/domain/class-hotel-booking-combo-pricer.php`
- Test: `tests/unit/ComboPricerTest.php`

**Interfaces:**
- Consumes: `Hotel_Booking_Money` (đã có, `includes/support/class-hotel-booking-money.php`)
- Produces:
  - `Hotel_Booking_Combo_Pricer::SCOPE_GLOBAL = 'global'`, `SCOPE_BRANCH = 'branch'`, `SCOPE_ROOM = 'room'`
  - `Hotel_Booking_Combo_Pricer::price(array $lines, array $rules): array`
    - `$lines`: mỗi phần tử `['roomId'=>int, 'branchId'=>int, 'slotId'=>int, 'slotDate'=>string, 'sortOrder'=>int, 'price'=>string]`
    - `$rules`: mỗi phần tử `['scope'=>string, 'refId'=>int, 'slotCount'=>int, 'discountPercent'=>string]`
    - trả về `['subtotal'=>string, 'discount'=>string, 'total'=>string, 'runs'=>array]`; mỗi phần tử `runs` là `['roomId'=>int, 'slotDate'=>string, 'slotIds'=>int[], 'count'=>int, 'percent'=>string, 'base'=>string, 'discount'=>string, 'total'=>string]`
    - mọi giá trị tiền là chuỗi DECIMAL 4 chữ số thập phân

- [ ] **Step 1: Viết test thất bại cho quy tắc mặc định**

Tạo `tests/unit/ComboPricerTest.php`:

```php
<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Giá combo là quy tắc kinh doanh duy nhất mà plugin tự tính. Sai một con số ở đây là
 * thu sai tiền của khách, nên toàn bộ bảng giá thật được khoá lại bằng assertion.
 */
final class ComboPricerTest extends TestCase {
    /** @return array<int,array<string,mixed>> */
    private static function rules(): array {
        return [
            ['scope' => 'global', 'refId' => 0, 'slotCount' => 2, 'discountPercent' => '25'],
            ['scope' => 'global', 'refId' => 0, 'slotCount' => 3, 'discountPercent' => '30'],
            ['scope' => 'global', 'refId' => 0, 'slotCount' => 4, 'discountPercent' => '40'],
        ];
    }

    /**
     * @param array<int,int> $prices
     * @return array<int,array<string,mixed>>
     */
    private static function lines(array $prices, int $roomId = 1, string $date = '2026-09-01'): array {
        $out = [];
        foreach (array_values($prices) as $position => $price) {
            $out[] = [
                'roomId' => $roomId,
                'branchId' => 1,
                'slotId' => ($roomId * 100) + $position + 1,
                'slotDate' => $date,
                'sortOrder' => $position + 1,
                'price' => (string) $price,
            ];
        }
        return $out;
    }

    public function test_mot_ca_khong_duoc_giam(): void {
        $result = Hotel_Booking_Combo_Pricer::price(self::lines([240000]), self::rules());

        self::assertSame('240000.0000', $result['subtotal']);
        self::assertSame('0.0000', $result['discount']);
        self::assertSame('240000.0000', $result['total']);
    }

    public function test_hai_ca_lien_ke_giam_25_phan_tram(): void {
        $result = Hotel_Booking_Combo_Pricer::price(self::lines([240000, 240000]), self::rules());

        self::assertSame('480000.0000', $result['subtotal']);
        self::assertSame('360000.0000', $result['total']);
    }
}
```

- [ ] **Step 2: Chạy test, xác nhận đỏ**

Run: `composer test -- --filter ComboPricerTest`
Expected: FAIL với `Class "Hotel_Booking_Combo_Pricer" not found`

- [ ] **Step 3: Viết Combo_Pricer**

Tạo `includes/domain/class-hotel-booking-combo-pricer.php`:

```php
<?php
/**
 * Tính tiền cho các ô khách đã chọn.
 *
 * Lớp thuần: không $wpdb, không hàm WordPress, nhận mảng trả mảng. Nhờ vậy PHPUnit phủ
 * được toàn bộ bảng giá thật mà không phải dựng WordPress.
 *
 * "Liền kề" ở đây là sortOrder LIÊN TIẾP, không phải giờ sát nhau. Mọi phòng đều chừa ít
 * nhất một tiếng dọn phòng giữa hai ca, nên so sánh endMinute với startMinute sẽ không
 * bao giờ khớp và mọi combo sẽ mất giảm giá.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Combo_Pricer {
    public const SCOPE_GLOBAL = 'global';
    public const SCOPE_BRANCH = 'branch';
    public const SCOPE_ROOM = 'room';

    /** Thứ tự tra quy tắc: hết tầng này mới xuống tầng sau. */
    private const SCOPE_ORDER = [self::SCOPE_ROOM, self::SCOPE_BRANCH, self::SCOPE_GLOBAL];

    /**
     * @param array<int,array<string,mixed>> $lines roomId, branchId, slotId, slotDate, sortOrder, price
     * @param array<int,array<string,mixed>> $rules scope, refId, slotCount, discountPercent
     * @return array<string,mixed> subtotal, discount, total, runs
     */
    public static function price(array $lines, array $rules): array {
        $runs = [];
        $subtotal = Hotel_Booking_Money::zero();
        $total = Hotel_Booking_Money::zero();

        foreach (self::runs($lines) as $run) {
            $base = Hotel_Booking_Money::zero();
            $slotIds = [];
            foreach ($run as $line) {
                $base = $base->plus(Hotel_Booking_Money::from($line['price']));
                $slotIds[] = (int) $line['slotId'];
            }
            $count = count($run);
            $percent = $count < 2 ? '0' : self::percent_for($run[0], $count, $rules);
            $discount = self::apply_percent($base, $percent);
            $runTotal = $base->minus($discount);

            $runs[] = [
                'roomId' => (int) $run[0]['roomId'],
                'slotDate' => (string) $run[0]['slotDate'],
                'slotIds' => $slotIds,
                'count' => $count,
                'percent' => $percent,
                'base' => $base->to_decimal(),
                'discount' => $discount->to_decimal(),
                'total' => $runTotal->to_decimal(),
            ];
            $subtotal = $subtotal->plus($base);
            $total = $total->plus($runTotal);
        }

        return [
            'subtotal' => $subtotal->to_decimal(),
            'discount' => $subtotal->minus($total)->to_decimal(),
            'total' => $total->to_decimal(),
            'runs' => $runs,
        ];
    }

    /**
     * Gom theo (phòng, ngày) rồi cắt thành các dải có sortOrder liên tiếp.
     *
     * @param array<int,array<string,mixed>> $lines
     * @return array<int,array<int,array<string,mixed>>>
     */
    private static function runs(array $lines): array {
        $groups = [];
        foreach ($lines as $line) {
            $key = (int) $line['roomId'] . '|' . (string) $line['slotDate'];
            $groups[$key][] = $line;
        }

        $out = [];
        foreach ($groups as $group) {
            usort($group, static fn(array $a, array $b): int => (int) $a['sortOrder'] <=> (int) $b['sortOrder']);
            $current = [];
            $previous = null;
            foreach ($group as $line) {
                $order = (int) $line['sortOrder'];
                if ($previous !== null && $order !== $previous + 1) {
                    $out[] = $current;
                    $current = [];
                }
                $current[] = $line;
                $previous = $order;
            }
            if ($current !== []) {
                $out[] = $current;
            }
        }
        return $out;
    }

    /**
     * Tra phần trăm giảm: tầng phòng trước, hết mới xuống cơ sở, rồi mới tới mặc định.
     *
     * Gộp chung các tầng rồi lấy dòng lớn nhất <= n sẽ ra sai. Ví dụ phòng CAM chỉ có
     * dòng slotCount=4; chọn 3 ca phải rơi xuống mặc định 30%, không phải giữ nguyên 42%.
     *
     * @param array<string,mixed> $line
     * @param array<int,array<string,mixed>> $rules
     */
    private static function percent_for(array $line, int $count, array $rules): string {
        foreach (self::SCOPE_ORDER as $scope) {
            $refId = match ($scope) {
                self::SCOPE_ROOM => (int) $line['roomId'],
                self::SCOPE_BRANCH => (int) $line['branchId'],
                default => 0,
            };
            $best = null;
            $bestCount = 0;
            foreach ($rules as $rule) {
                if ((string) $rule['scope'] !== $scope || (int) $rule['refId'] !== $refId) {
                    continue;
                }
                $slotCount = (int) $rule['slotCount'];
                if ($slotCount > $count || $slotCount < $bestCount) {
                    continue;
                }
                $best = (string) $rule['discountPercent'];
                $bestCount = $slotCount;
            }
            if ($best !== null) {
                return $best;
            }
        }
        return '0';
    }

    /** Nhân phần trăm bằng số nguyên đơn vị nhỏ nhất, làm tròn nửa lên. */
    private static function apply_percent(Hotel_Booking_Money $base, string $percent): Hotel_Booking_Money {
        $rate = Hotel_Booking_Money::from($percent)->units();
        if ($rate === 0) {
            return Hotel_Booking_Money::zero();
        }
        $divisor = 100 * (10 ** Hotel_Booking_Money::SCALE);
        $product = $base->units() * $rate;
        $units = intdiv($product, $divisor);
        if ($product % $divisor >= intdiv($divisor, 2)) {
            $units++;
        }
        return Hotel_Booking_Money::from_units($units);
    }
}
```

- [ ] **Step 4: Chạy test, xác nhận xanh**

Run: `composer test -- --filter ComboPricerTest`
Expected: PASS, 2 test

- [ ] **Step 5: Thêm test cho toàn bộ bảng giá thật**

Thêm vào `tests/unit/ComboPricerTest.php`, ngay trước dấu `}` cuối cùng của lớp:

```php
    /**
     * Bảng giá thật: 9 phòng, 21 mức combo. Mỗi dòng là các ca liên tiếp tính từ ca 1,
     * phần trăm của phòng, và số tiền cuối cùng khách phải trả.
     *
     * @return array<string,array{0:array<int,int>,1:array<int,array<string,mixed>>,2:int,3:string}>
     */
    public static function bang_gia_that(): array {
        $room = static fn(int $count, string $percent): array => [
            'scope' => 'room', 'refId' => 7, 'slotCount' => $count, 'discountPercent' => $percent,
        ];
        $xanh = [240000, 240000, 240000, 400000];
        $hong = [290000, 200000, 200000, 400000];
        $cam = [290000, 290000, 240000, 350000];
        $may = [370000, 270000, 420000];
        $blackpink = [270000, 370000, 420000];
        $blue = [520000, 320000, 520000];
        $ruby = [520000, 520000];
        $olive = [299000, 299000, 249000, 449000];
        $red = [399000, 249000, 499000];

        return [
            'XANH 2 ca' => [$xanh, [], 2, '360000.0000'],
            'XANH 3 ca' => [$xanh, [], 3, '504000.0000'],
            'XANH 4 ca' => [$xanh, [], 4, '672000.0000'],
            'HONG 2 ca' => [$hong, [], 2, '367500.0000'],
            'HONG 3 ca' => [$hong, [], 3, '483000.0000'],
            'HONG 4 ca' => [$hong, [], 4, '654000.0000'],
            'CAM 2 ca' => [$cam, [$room(4, '42')], 2, '435000.0000'],
            'CAM 3 ca' => [$cam, [$room(4, '42')], 3, '574000.0000'],
            'CAM 4 ca' => [$cam, [$room(4, '42')], 4, '678600.0000'],
            'MAY 2 ca' => [$may, [$room(3, '35')], 2, '480000.0000'],
            'MAY 3 ca' => [$may, [$room(3, '35')], 3, '689000.0000'],
            'BLACKPINK 2 ca' => [$blackpink, [$room(3, '35')], 2, '480000.0000'],
            'BLACKPINK 3 ca' => [$blackpink, [$room(3, '35')], 3, '689000.0000'],
            'BLUE 2 ca' => [$blue, [$room(3, '47')], 2, '630000.0000'],
            'BLUE 3 ca' => [$blue, [$room(3, '47')], 3, '720800.0000'],
            'RUBY 2 ca' => [$ruby, [$room(2, '30')], 2, '728000.0000'],
            'OLIVE 2 ca' => [$olive, [$room(3, '40'), $room(4, '53')], 2, '448500.0000'],
            'OLIVE 3 ca' => [$olive, [$room(3, '40'), $room(4, '53')], 3, '508200.0000'],
            'OLIVE 4 ca' => [$olive, [$room(3, '40'), $room(4, '53')], 4, '609120.0000'],
            'RED 2 ca' => [$red, [$room(2, '20'), $room(3, '47')], 2, '518400.0000'],
            'RED 3 ca' => [$red, [$room(2, '20'), $room(3, '47')], 3, '607910.0000'],
        ];
    }

    /**
     * @param array<int,int> $prices
     * @param array<int,array<string,mixed>> $overrides
     * @dataProvider bang_gia_that
     */
    public function test_bang_gia_that(array $prices, array $overrides, int $count, string $expected): void {
        $lines = array_slice(self::lines($prices, 7), 0, $count);

        $result = Hotel_Booking_Combo_Pricer::price($lines, array_merge(self::rules(), $overrides));

        self::assertSame($expected, $result['total']);
    }

    public function test_hai_dai_roi_nhau_duoc_tinh_rieng(): void {
        // Chọn ca 1, 2 và 4: dải đầu được giảm 25%, ca 4 đứng một mình nên giữ nguyên giá.
        $lines = self::lines([240000, 240000, 240000, 400000]);
        unset($lines[2]);

        $result = Hotel_Booking_Combo_Pricer::price(array_values($lines), self::rules());

        self::assertCount(2, $result['runs']);
        self::assertSame('360000.0000', $result['runs'][0]['total']);
        self::assertSame('400000.0000', $result['runs'][1]['total']);
        self::assertSame('760000.0000', $result['total']);
    }

    public function test_quy_tac_phong_khong_che_lap_tang_mac_dinh_khi_khong_khop(): void {
        // Phòng chỉ có dòng slotCount=4. Chọn 3 ca phải rơi xuống mặc định 30%.
        $lines = array_slice(self::lines([290000, 290000, 240000, 350000], 7), 0, 3);
        $rules = array_merge(self::rules(), [
            ['scope' => 'room', 'refId' => 7, 'slotCount' => 4, 'discountPercent' => '42'],
        ]);

        $result = Hotel_Booking_Combo_Pricer::price($lines, $rules);

        self::assertSame('30', $result['runs'][0]['percent']);
    }

    public function test_hai_phong_khac_nhau_khong_gop_thanh_mot_dai(): void {
        $lines = array_merge(self::lines([240000, 240000], 1), self::lines([300000, 300000], 2));

        $result = Hotel_Booking_Combo_Pricer::price($lines, self::rules());

        self::assertCount(2, $result['runs']);
        self::assertSame('1080000.0000', $result['subtotal']);
    }
```

- [ ] **Step 6: Chạy lại toàn bộ test của lớp này**

Run: `composer test -- --filter ComboPricerTest`
Expected: PASS, 27 test (2 + 21 dataProvider + 4)

- [ ] **Step 7: Kiểm tra cấu trúc**

Run: `python bin/check-structure.py`
Expected: `Van de : 0`

- [ ] **Step 8: Commit**

```bash
git add includes/domain/class-hotel-booking-combo-pricer.php tests/unit/ComboPricerTest.php
git commit -m "feat(domain): tính giá combo theo dải ca liền kề"
```

---

### Task 2: Sáu bảng hotel_site_*

**Files:**
- Modify: `includes/database/class-hotel-booking-schema.php` (hằng `TABLES`, dòng cuối `statements()`, thêm một phương thức)
- Modify: `homestay-plugin.php:15` (`HOTEL_BOOKING_DB_VERSION`)

**Interfaces:**
- Consumes: `Hotel_Booking_Schema::table()` (đã có)
- Produces: sáu hậu tố bảng mới trong `Hotel_Booking_Schema::TABLES` — `hotel_site_branches`, `hotel_site_rooms`, `hotel_site_slots`, `hotel_site_combo_rules`, `hotel_site_bookings`, `hotel_site_booking_slots`

- [ ] **Step 1: Thêm sáu hậu tố vào TABLES**

Trong `includes/database/class-hotel-booking-schema.php`, sửa hằng `TABLES` thành:

```php
    /** Hậu tố bảng (chưa có prefix WordPress). */
    public const TABLES = [
        'hotel_orders',
        'hotel_order_details',
        'hotel_order_attachments',
        'hotel_sale_channels',
        'hotel_product_cache',
        'hotel_room_class_cache',
        'hotel_booking_intents',
        'hotel_webhook_events',
        'hotel_sync_state',
        'hotel_booking_addons',
        'hotel_plugin_order_discounts',
        // Nhóm hotel_site_*: dữ liệu CỦA WEBSITE, không phải mirror KiotViet.
        'hotel_site_branches',
        'hotel_site_rooms',
        'hotel_site_slots',
        'hotel_site_combo_rules',
        'hotel_site_bookings',
        'hotel_site_booking_slots',
    ];
```

- [ ] **Step 2: Thêm câu CREATE TABLE**

Vẫn trong tệp đó, sửa dòng `return` cuối của `statements()` thành:

```php
        return $out + self::extension_statements($charset, $money) + self::site_statements($charset, $money, $ratio);
```

Rồi thêm phương thức mới ngay sau `extension_statements()`:

```php
    /**
     * Danh mục và booking của chính website (spec 2026-08-27 §4).
     *
     * Khác hẳn nhóm mirror phía trên: không column nào ở đây đến từ tài liệu KiotViet,
     * nên đặt tên theo quy ước của plugin và được phép đổi khi nghiệp vụ đổi.
     *
     * @return array<string,string>
     */
    private static function site_statements(string $charset, string $money, string $ratio): array {
        $out = [];

        $out['hotel_site_branches'] = "CREATE TABLE " . self::table('hotel_site_branches') . " (
id bigint unsigned NOT NULL AUTO_INCREMENT,
name varchar(190) NOT NULL,
slug varchar(190) NOT NULL,
kiotvietBranchId bigint unsigned NULL,
sortOrder int NOT NULL DEFAULT 0,
active tinyint(1) NOT NULL DEFAULT 1,
PRIMARY KEY  (id),
UNIQUE KEY slug (slug),
KEY sortOrder (sortOrder)
) {$charset};";

        $out['hotel_site_rooms'] = "CREATE TABLE " . self::table('hotel_site_rooms') . " (
id bigint unsigned NOT NULL AUTO_INCREMENT,
branchId bigint unsigned NOT NULL,
name varchar(190) NOT NULL,
slug varchar(190) NOT NULL,
kiotvietRoomClassId bigint unsigned NULL,
accentColor varchar(32) NULL,
sortOrder int NOT NULL DEFAULT 0,
active tinyint(1) NOT NULL DEFAULT 1,
PRIMARY KEY  (id),
UNIQUE KEY branch_slug (branchId,slug),
KEY branchId (branchId),
KEY sortOrder (sortOrder)
) {$charset};";

        // startMinute/endMinute là phút tính từ 00:00. Ca qua đêm có endMinute <= startMinute
        // và crossesMidnight = 1, nên không phải phân tích chuỗi giờ lúc tính toán.
        $out['hotel_site_slots'] = "CREATE TABLE " . self::table('hotel_site_slots') . " (
id bigint unsigned NOT NULL AUTO_INCREMENT,
roomId bigint unsigned NOT NULL,
label varchar(190) NOT NULL,
startMinute smallint unsigned NOT NULL,
endMinute smallint unsigned NOT NULL,
crossesMidnight tinyint(1) NOT NULL DEFAULT 0,
isOvernight tinyint(1) NOT NULL DEFAULT 0,
price {$money} NOT NULL,
sortOrder int NOT NULL DEFAULT 0,
active tinyint(1) NOT NULL DEFAULT 1,
PRIMARY KEY  (id),
KEY roomId (roomId),
KEY room_order (roomId,sortOrder)
) {$charset};";

        $out['hotel_site_combo_rules'] = "CREATE TABLE " . self::table('hotel_site_combo_rules') . " (
id bigint unsigned NOT NULL AUTO_INCREMENT,
scope varchar(16) NOT NULL,
refId bigint unsigned NOT NULL DEFAULT 0,
slotCount tinyint unsigned NOT NULL,
discountPercent {$ratio} NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY scope_ref_count (scope,refId,slotCount)
) {$charset};";

        $out['hotel_site_bookings'] = "CREATE TABLE " . self::table('hotel_site_bookings') . " (
uuid char(36) NOT NULL,
code varchar(32) NOT NULL,
branchId bigint unsigned NOT NULL,
customerName varchar(190) NOT NULL,
phone varchar(32) NOT NULL,
email varchar(190) NULL,
note text NULL,
adultQuantity smallint unsigned NOT NULL DEFAULT 1,
childQuantity smallint unsigned NOT NULL DEFAULT 0,
checkInTime datetime NOT NULL,
checkOutTime datetime NOT NULL,
subtotal {$money} NOT NULL,
discount {$money} NOT NULL,
total {$money} NOT NULL,
status varchar(16) NOT NULL,
linesSnapshot longtext NULL,
kiotvietOrderUuid char(36) NULL,
syncError text NULL,
idempotencyKey varchar(64) NOT NULL,
createdAt datetime NOT NULL,
updatedAt datetime NOT NULL,
PRIMARY KEY  (uuid),
UNIQUE KEY code (code),
UNIQUE KEY idempotencyKey (idempotencyKey),
KEY status (status),
KEY branchId (branchId),
KEY checkInTime (checkInTime),
KEY phone (phone)
) {$charset};";

        // UNIQUE (roomId, slotId, slotDate) là cơ chế chống đặt trùng DUY NHẤT.
        // Không có khoá ứng dụng nào ở tầng PHP; hai request đồng thời do MySQL phân xử.
        $out['hotel_site_booking_slots'] = "CREATE TABLE " . self::table('hotel_site_booking_slots') . " (
id bigint unsigned NOT NULL AUTO_INCREMENT,
bookingUuid char(36) NOT NULL,
roomId bigint unsigned NOT NULL,
slotId bigint unsigned NOT NULL,
slotDate date NOT NULL,
price {$money} NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY room_slot_date (roomId,slotId,slotDate),
KEY bookingUuid (bookingUuid),
KEY slotDate (slotDate)
) {$charset};";

        return $out;
    }
```

- [ ] **Step 3: Nâng DB version**

Trong `homestay-plugin.php`, sửa dòng 15:

```php
define('HOTEL_BOOKING_DB_VERSION', '1.2.0');
```

`Hotel_Booking_Migrator::sync_schema()` chạy `dbDelta` cho toàn bộ `statements()` rồi xác minh mọi bảng trong `TABLES` tồn tại, nên không cần thêm fixup — sáu bảng mới là bảng mới hoàn toàn, không có dữ liệu cũ phải chuyển.

- [ ] **Step 4: Kiểm tra cấu trúc và cân bằng ngoặc**

Run: `python bin/check-structure.py`
Expected: `Van de : 0`

- [ ] **Step 5: Xác minh trên WordPress thật**

Vào **Homestay → Cấu hình**, đối chiếu "DB version đã cài" với "DB version đích". Nếu còn `1.1.0`, tắt rồi bật lại plugin.

Kiểm tra trong công cụ quản trị MySQL:

```sql
SHOW TABLES LIKE '%hotel_site_%';
SHOW INDEX FROM wp_hotel_site_booking_slots WHERE Key_name = 'room_slot_date';
```

Expected: sáu bảng, và index `room_slot_date` có `Non_unique = 0`.

- [ ] **Step 6: Commit**

```bash
git add includes/database/class-hotel-booking-schema.php homestay-plugin.php
git commit -m "feat(db): thêm sáu bảng hotel_site_* cho danh mục và booking của website"
```

---

### Task 3: Repository đọc danh mục

**Files:**
- Create: `includes/repository/class-hotel-booking-site-catalog-repository.php`

**Interfaces:**
- Consumes: `Hotel_Booking_Repository_Base` (đã có)
- Produces: `Hotel_Booking_Site_Catalog_Repository::make(): static` và
  - `branches(): array` — mỗi phần tử `['id'=>int,'name'=>string,'slug'=>string,'kiotvietBranchId'=>int,'sortOrder'=>int]`
  - `rooms(int $branchId): array` — mỗi phần tử `['id'=>int,'branchId'=>int,'name'=>string,'accentColor'=>string,'kiotvietRoomClassId'=>int,'slots'=>array]`; mỗi slot `['id'=>int,'label'=>string,'startMinute'=>int,'endMinute'=>int,'crossesMidnight'=>int,'isOvernight'=>int,'price'=>string,'sortOrder'=>int]`
  - `room(int $roomId): ?array` — một phòng kèm slots, kể cả khi đang tắt; thêm khoá `slug`, `sortOrder`, `active`, và `kiotvietBranchId` lấy từ bảng cơ sở qua JOIN
  - `slots(array $roomIds): array` — `roomId => slot[]`
  - `occupied(array $roomIds, string $from, string $to): array` — mỗi phần tử `['roomId'=>int,'slotId'=>int,'slotDate'=>string]`
  - `combo_rules(): array` — mỗi phần tử `['scope'=>string,'refId'=>int,'slotCount'=>int,'discountPercent'=>string]`

- [ ] **Step 1: Viết repository**

Tạo `includes/repository/class-hotel-booking-site-catalog-repository.php`:

```php
<?php
/**
 * Đọc danh mục của website: cơ sở, phòng, ca, quy tắc combo, và các ô đã bị chiếm.
 *
 * Chỉ đọc. Ghi danh mục là việc của màn quản trị, ghi booking là việc của
 * Hotel_Booking_Site_Booking_Repository.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Site_Catalog_Repository extends Hotel_Booking_Repository_Base {
    /** @return array<int,array<string,mixed>> */
    public function branches(): array {
        $table = $this->table('hotel_site_branches');
        $rows = $this->db->get_results(
            "SELECT id, name, slug, kiotvietBranchId, sortOrder FROM `{$table}` WHERE active = 1 ORDER BY sortOrder ASC, id ASC",
            ARRAY_A
        );
        if (!is_array($rows)) {
            return [];
        }
        return array_map(static fn(array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'slug' => (string) $row['slug'],
            'kiotvietBranchId' => (int) $row['kiotvietBranchId'],
            'sortOrder' => (int) $row['sortOrder'],
        ], $rows);
    }

    /** @return array<int,array<string,mixed>> phòng đang bán của một cơ sở, kèm slots */
    public function rooms(int $branchId): array {
        $table = $this->table('hotel_site_rooms');
        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT id, branchId, name, accentColor, kiotvietRoomClassId FROM `{$table}`
                 WHERE branchId = %d AND active = 1 ORDER BY sortOrder ASC, id ASC",
                $branchId
            ),
            ARRAY_A
        );
        if (!is_array($rows) || $rows === []) {
            return [];
        }
        $slots = $this->slots(array_map(static fn(array $row): int => (int) $row['id'], $rows));

        return array_map(static fn(array $row): array => [
            'id' => (int) $row['id'],
            'branchId' => (int) $row['branchId'],
            'name' => (string) $row['name'],
            'accentColor' => (string) $row['accentColor'],
            'kiotvietRoomClassId' => (int) $row['kiotvietRoomClassId'],
            'slots' => $slots[(int) $row['id']] ?? [],
        ], $rows);
    }

    /**
     * Một phòng bất kể active, dùng cho màn quản trị và luồng đặt.
     *
     * JOIN sang bảng cơ sở để lấy kèm kiotvietBranchId: payload gửi KiotViet cần cả mã
     * cơ sở lẫn mã hạng phòng, và để service tự tra lần nữa là thêm một truy vấn thừa.
     *
     * @return array<string,mixed>|null
     */
    public function room(int $roomId): ?array {
        $rooms = $this->table('hotel_site_rooms');
        $branches = $this->table('hotel_site_branches');
        $row = $this->db->get_row(
            $this->db->prepare(
                "SELECT r.id, r.branchId, r.name, r.slug, r.accentColor, r.kiotvietRoomClassId,
                        r.sortOrder, r.active, b.kiotvietBranchId
                 FROM `{$rooms}` r LEFT JOIN `{$branches}` b ON b.id = r.branchId
                 WHERE r.id = %d",
                $roomId
            ),
            ARRAY_A
        );
        if (!is_array($row)) {
            return null;
        }
        $slots = $this->slots([$roomId]);
        $row['id'] = (int) $row['id'];
        $row['branchId'] = (int) $row['branchId'];
        $row['kiotvietRoomClassId'] = (int) $row['kiotvietRoomClassId'];
        $row['kiotvietBranchId'] = (int) $row['kiotvietBranchId'];
        $row['sortOrder'] = (int) $row['sortOrder'];
        $row['active'] = (int) $row['active'];
        $row['slots'] = $slots[$roomId] ?? [];
        return $row;
    }

    /**
     * Ca của nhiều phòng trong một truy vấn — tránh N+1 khi lưới có chín phòng.
     *
     * @param array<int,int> $roomIds
     * @return array<int,array<int,array<string,mixed>>> roomId => danh sách ca
     */
    public function slots(array $roomIds): array {
        $ids = array_values(array_unique(array_map('intval', $roomIds)));
        if ($ids === []) {
            return [];
        }
        $table = $this->table('hotel_site_slots');
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT id, roomId, label, startMinute, endMinute, crossesMidnight, isOvernight, price, sortOrder
                 FROM `{$table}` WHERE roomId IN ({$placeholders}) AND active = 1
                 ORDER BY roomId ASC, sortOrder ASC, id ASC",
                ...$ids
            ),
            ARRAY_A
        );
        if (!is_array($rows)) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['roomId']][] = [
                'id' => (int) $row['id'],
                'label' => (string) $row['label'],
                'startMinute' => (int) $row['startMinute'],
                'endMinute' => (int) $row['endMinute'],
                'crossesMidnight' => (int) $row['crossesMidnight'],
                'isOvernight' => (int) $row['isOvernight'],
                'price' => (string) $row['price'],
                'sortOrder' => (int) $row['sortOrder'],
            ];
        }
        return $out;
    }

    /**
     * Ô đã bị chiếm trong khoảng ngày. Chỉ trả khoá, không trả thông tin khách.
     *
     * @param array<int,int> $roomIds
     * @return array<int,array<string,mixed>>
     */
    public function occupied(array $roomIds, string $from, string $to): array {
        $ids = array_values(array_unique(array_map('intval', $roomIds)));
        if ($ids === []) {
            return [];
        }
        $table = $this->table('hotel_site_booking_slots');
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT roomId, slotId, slotDate FROM `{$table}`
                 WHERE roomId IN ({$placeholders}) AND slotDate BETWEEN %s AND %s",
                ...array_merge($ids, [$from, $to])
            ),
            ARRAY_A
        );
        if (!is_array($rows)) {
            return [];
        }
        return array_map(static fn(array $row): array => [
            'roomId' => (int) $row['roomId'],
            'slotId' => (int) $row['slotId'],
            'slotDate' => (string) $row['slotDate'],
        ], $rows);
    }

    /** @return array<int,array<string,mixed>> */
    public function combo_rules(): array {
        $table = $this->table('hotel_site_combo_rules');
        $rows = $this->db->get_results(
            "SELECT scope, refId, slotCount, discountPercent FROM `{$table}` ORDER BY slotCount ASC",
            ARRAY_A
        );
        if (!is_array($rows)) {
            return [];
        }
        return array_map(static fn(array $row): array => [
            'scope' => (string) $row['scope'],
            'refId' => (int) $row['refId'],
            'slotCount' => (int) $row['slotCount'],
            'discountPercent' => (string) $row['discountPercent'],
        ], $rows);
    }
}
```

- [ ] **Step 2: Kiểm tra cấu trúc**

Run: `python bin/check-structure.py`
Expected: `Van de : 0`

- [ ] **Step 3: Commit**

```bash
git add includes/repository/class-hotel-booking-site-catalog-repository.php
git commit -m "feat(repository): đọc danh mục cơ sở, phòng, ca và ô đã chiếm"
```

---

### Task 4: Seeder — nạp bảng giá thật

**Files:**
- Create: `includes/database/class-hotel-booking-site-seeder.php`
- Modify: `includes/class-hotel-booking-plugin.php` (thêm một `add_action` trong constructor)

**Interfaces:**
- Consumes: `Hotel_Booking_Schema::table()`, `Hotel_Booking_Migrator::table_exists()`, `Hotel_Booking_Combo_Pricer` (Task 1)
- Produces: `Hotel_Booking_Site_Seeder::OPTION = 'hotel_booking_site_seeded'`, `Hotel_Booking_Site_Seeder::maybe_seed(): void`

- [ ] **Step 1: Viết seeder**

Tạo `includes/database/class-hotel-booking-site-seeder.php`:

```php
<?php
/**
 * Nạp dữ liệu khởi tạo: 6 cơ sở, 9 phòng, toàn bộ ca và giá, 12 dòng quy tắc combo.
 *
 * Chạy đúng một lần, có cờ trong wp_options. Không ghi đè nếu đã có dữ liệu — db.md §24
 * cấm tạo dữ liệu demo, còn đây là dữ liệu vận hành thật do chủ nhà cung cấp.
 *
 * kiotvietBranchId và kiotvietRoomClassId để trống: chủ nhà phải tự điền trong màn quản
 * trị. Phòng chưa có kiotvietRoomClassId sẽ không xuất hiện trên lưới.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Site_Seeder {
    public const OPTION = 'hotel_booking_site_seeded';

    /**
     * Bảng giá thật. Mỗi ca: [nhãn, giờ bắt đầu, giờ kết thúc, giá, qua đêm].
     * Giờ kết thúc nhỏ hơn hoặc bằng giờ bắt đầu nghĩa là ca vắt qua nửa đêm.
     */
    private const CATALOG = [
        ['HOM 1', 'hom-1', [
            ['MÂY', 'may', '#7a4b8b', [
                ['Khung 1', 9, 15, '370000', false],
                ['Khung 2', 16, 19, '270000', false],
                ['Qua đêm', 20, 8, '420000', true],
            ]],
        ]],
        ['HOM 2', 'hom-2', [
            ['XANH', 'xanh', '#1f5f8b', [
                ['Khung 1', 9, 12, '240000', false],
                ['Khung 2', 13, 16, '240000', false],
                ['Khung 3', 17, 20, '240000', false],
                ['Qua đêm', 21, 8, '400000', true],
            ]],
            ['HỒNG', 'hong', '#8b2b4b', [
                ['Khung 1', 10, 14, '290000', false],
                ['Khung 2', 15, 17, '200000', false],
                ['Khung 3', 18, 20, '200000', false],
                ['Qua đêm', 21, 9, '400000', true],
            ]],
            ['CAM', 'cam', '#8b5a2b', [
                ['Khung 1', 8, 12, '290000', false],
                ['Khung 2', 13, 17, '290000', false],
                ['Khung 3', 18, 21, '240000', false],
                ['Qua đêm', 22, 7, '350000', true],
            ]],
        ]],
        ['HOME 3', 'home-3', [
            ['BLACKPINK', 'blackpink', '#8b2b6f', [
                ['Khung 1', 9, 12, '270000', false],
                ['Khung 2', 13, 19, '370000', false],
                ['Qua đêm', 20, 8, '420000', true],
            ]],
        ]],
        ['HOME 4', 'home-4', [
            ['BLUE', 'blue', '#2b6f8b', [
                ['Khung 1', 8, 16, '520000', false],
                ['Khung 2', 17, 20, '320000', false],
                ['Qua đêm', 21, 7, '520000', true],
            ]],
        ]],
        ['HOME 5', 'home-5', [
            ['RUBY', 'ruby', '#a01f3c', [
                ['Khung 1', 12, 20, '520000', false],
                ['Qua đêm', 22, 10, '520000', true],
            ]],
        ]],
        ['BẾN TRE', 'ben-tre', [
            ['OLIVE', 'olive', '#17694a', [
                ['Khung 1', 8, 12, '299000', false],
                ['Khung 2', 13, 17, '299000', false],
                ['Khung 3', 18, 21, '249000', false],
                ['Qua đêm', 22, 7, '449000', true],
            ]],
            ['RED', 'red', '#a3232b', [
                ['Khung 1', 9, 17, '399000', false],
                ['Khung 2', 18, 21, '249000', false],
                ['Qua đêm', 22, 8, '499000', true],
            ]],
        ]],
    ];

    /** Mặc định toàn hệ thống: slotCount => phần trăm giảm. */
    private const DEFAULT_COMBO = [2 => '25', 3 => '30', 4 => '40'];

    /**
     * Override theo phòng, khoá là slug phòng. Chỉ ghi những mức KHÁC mặc định:
     * XANH và HỒNG trùng mặc định hoàn toàn nên không có mặt ở đây.
     */
    private const ROOM_COMBO = [
        'cam' => [4 => '42'],
        'may' => [3 => '35'],
        'blackpink' => [3 => '35'],
        'blue' => [3 => '47'],
        'ruby' => [2 => '30'],
        'olive' => [3 => '40', 4 => '53'],
        'red' => [2 => '20', 3 => '47'],
    ];

    public static function maybe_seed(): void {
        if (get_option(self::OPTION, '') !== '') {
            return;
        }
        global $wpdb;
        $branches = Hotel_Booking_Schema::table('hotel_site_branches');
        if (!Hotel_Booking_Migrator::table_exists($branches)) {
            return;
        }
        // Đã có dữ liệu (chủ nhà tự nhập trước khi seeder kịp chạy) thì chỉ đánh dấu.
        if ((int) $wpdb->get_var("SELECT COUNT(*) FROM `{$branches}`") > 0) {
            update_option(self::OPTION, '1', false);
            return;
        }

        $roomIds = self::insert_catalog($wpdb, $branches);
        self::insert_combo_rules($wpdb, $roomIds);
        update_option(self::OPTION, '1', false);
    }

    /** @return array<string,int> slug phòng => id */
    private static function insert_catalog(wpdb $db, string $branches): array {
        $roomsTable = Hotel_Booking_Schema::table('hotel_site_rooms');
        $slotsTable = Hotel_Booking_Schema::table('hotel_site_slots');
        $roomIds = [];
        $branchOrder = 0;

        foreach (self::CATALOG as [$branchName, $branchSlug, $rooms]) {
            $branchOrder++;
            $db->query($db->prepare(
                "INSERT INTO `{$branches}` (name, slug, kiotvietBranchId, sortOrder, active) VALUES (%s, %s, NULL, %d, 1)",
                $branchName,
                $branchSlug,
                $branchOrder
            ));
            $branchId = (int) $db->insert_id;
            $roomOrder = 0;

            foreach ($rooms as [$roomName, $roomSlug, $accent, $slots]) {
                $roomOrder++;
                $db->query($db->prepare(
                    "INSERT INTO `{$roomsTable}` (branchId, name, slug, kiotvietRoomClassId, accentColor, sortOrder, active)
                     VALUES (%d, %s, %s, NULL, %s, %d, 1)",
                    $branchId,
                    $roomName,
                    $roomSlug,
                    $accent,
                    $roomOrder
                ));
                $roomId = (int) $db->insert_id;
                $roomIds[$roomSlug] = $roomId;
                $slotOrder = 0;

                foreach ($slots as [$label, $startHour, $endHour, $price, $overnight]) {
                    $slotOrder++;
                    $start = $startHour * 60;
                    $end = $endHour * 60;
                    $db->query($db->prepare(
                        "INSERT INTO `{$slotsTable}`
                         (roomId, label, startMinute, endMinute, crossesMidnight, isOvernight, price, sortOrder, active)
                         VALUES (%d, %s, %d, %d, %d, %d, %s, %d, 1)",
                        $roomId,
                        $label,
                        $start,
                        $end,
                        $end <= $start ? 1 : 0,
                        $overnight ? 1 : 0,
                        $price,
                        $slotOrder
                    ));
                }
            }
        }
        return $roomIds;
    }

    /** @param array<string,int> $roomIds */
    private static function insert_combo_rules(wpdb $db, array $roomIds): void {
        $table = Hotel_Booking_Schema::table('hotel_site_combo_rules');
        $insert = static function (string $scope, int $refId, int $count, string $percent) use ($db, $table): void {
            $db->query($db->prepare(
                "INSERT INTO `{$table}` (scope, refId, slotCount, discountPercent) VALUES (%s, %d, %d, %s)",
                $scope,
                $refId,
                $count,
                $percent
            ));
        };

        foreach (self::DEFAULT_COMBO as $count => $percent) {
            $insert(Hotel_Booking_Combo_Pricer::SCOPE_GLOBAL, 0, $count, $percent);
        }
        foreach (self::ROOM_COMBO as $slug => $tiers) {
            if (!isset($roomIds[$slug])) {
                continue;
            }
            foreach ($tiers as $count => $percent) {
                $insert(Hotel_Booking_Combo_Pricer::SCOPE_ROOM, $roomIds[$slug], $count, $percent);
            }
        }
    }
}
```

- [ ] **Step 2: Gọi seeder sau khi migration chạy**

Trong `includes/class-hotel-booking-plugin.php`, thêm ngay dưới dòng `add_action('plugins_loaded', [Hotel_Booking_Migrator::class, 'maybe_upgrade']);`:

```php
        // Ưu tiên 11: chạy SAU maybe_upgrade để bảng chắc chắn đã tồn tại.
        add_action('plugins_loaded', [Hotel_Booking_Site_Seeder::class, 'maybe_seed'], 11);
```

- [ ] **Step 3: Kiểm tra cấu trúc**

Run: `python bin/check-structure.py`
Expected: `Van de : 0`

- [ ] **Step 4: Xác minh dữ liệu trên WordPress thật**

Tải lại bất kỳ trang admin nào, rồi chạy:

```sql
SELECT COUNT(*) FROM wp_hotel_site_branches;      -- 6
SELECT COUNT(*) FROM wp_hotel_site_rooms;         -- 9
SELECT COUNT(*) FROM wp_hotel_site_slots;         -- 30
SELECT COUNT(*) FROM wp_hotel_site_combo_rules;   -- 12
SELECT label, startMinute, endMinute, crossesMidnight, price
  FROM wp_hotel_site_slots WHERE roomId = (SELECT id FROM wp_hotel_site_rooms WHERE slug = 'ruby');
```

Expected: RUBY có hai ca; ca qua đêm `startMinute=1320`, `endMinute=600`, `crossesMidnight=1`.

- [ ] **Step 5: Commit**

```bash
git add includes/database/class-hotel-booking-site-seeder.php includes/class-hotel-booking-plugin.php
git commit -m "feat(db): nạp sáu cơ sở, chín phòng và bảng giá combo thật"
```

---

### Task 5: Site_Catalog — lưới hiện dữ liệu thật

Đây là cột mốc: sau task này `[homestay_booking_grid]` hết trống.

**Files:**
- Create: `includes/domain/class-hotel-booking-site-catalog.php`
- Modify: `includes/class-hotel-booking-plugin.php` (gọi `register()`)
- Modify: `includes/rest/class-hotel-booking-grid-controller.php` (thêm tham số `preview`)
- Modify: `public/class-hotel-booking-grid-shortcode.php` (truyền `preview` xuống config)
- Modify: `public/js/booking-grid.js` (gửi tham số preview khi tải lại)
- Modify: `tests/bootstrap.php` (stub `__()` và `esc_html__()`)
- Test: `tests/unit/SiteCatalogFilterTest.php`

**Interfaces:**
- Consumes: `Hotel_Booking_Site_Catalog_Repository` (Task 3), `Hotel_Booking_Combo_Pricer` (Task 1), `Hotel_Booking_Grid_Schema::cell_key()`, `Hotel_Booking_Grid_Provider::normalize_range()`, `Hotel_Booking_Grid_Preview_Source::attach()/detach()`
- Produces: `Hotel_Booking_Site_Catalog::register(): void`, `map_room(array $room): array`, `map_slot(array $slot): array` (hai phương thức sau là thuần, không chạm database)

- [ ] **Step 1: Viết Site_Catalog**

Tạo `includes/domain/class-hotel-booking-site-catalog.php`:

```php
<?php
/**
 * Đổ dữ liệu thật vào bảng lịch.
 *
 * Hotel_Booking_Grid_Provider cố ý không biết dữ liệu nằm ở đâu; nó mở bốn filter rồi
 * chờ. Trước đây không ai hook vào nên bảng luôn trống. Lớp này là người hook vào.
 *
 * Không sửa Grid_Provider, không sửa Grid_Schema, không sửa CSS.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Site_Catalog {
    private static bool $registered = false;

    public static function register(): void {
        if (self::$registered) {
            return;
        }
        self::$registered = true;

        add_filter('hotel_booking_grid_branches', [self::class, 'branches'], 10, 2);
        add_filter('hotel_booking_grid_rooms', [self::class, 'rooms'], 10, 2);
        add_filter('hotel_booking_grid_cells', [self::class, 'cells'], 10, 2);
        add_filter('hotel_booking_grid_promotions', [self::class, 'promotions'], 10, 2);
    }

    /**
     * @param mixed $items
     * @param array<string,mixed> $context
     * @return array<int,array<string,mixed>>
     */
    public static function branches(mixed $items, array $context): array {
        // Nguồn xem thử chạy ở priority 5 và đã điền sẵn; không giẫm lên nó.
        if (is_array($items) && $items !== []) {
            return $items;
        }
        $out = [];
        foreach (self::repository()->branches() as $branch) {
            $out[] = [
                'id' => (string) $branch['id'],
                'name' => $branch['name'],
                'subtitle' => '',
                'badge' => '',
                'disabled' => false,
            ];
        }
        return $out;
    }

    /**
     * @param mixed $items
     * @param array<string,mixed> $context
     * @return array<int,array<string,mixed>>
     */
    public static function rooms(mixed $items, array $context): array {
        if (is_array($items) && $items !== []) {
            return $items;
        }
        $out = [];
        foreach (self::rooms_of($context) as $room) {
            $out[] = self::map_room($room);
        }
        return $out;
    }

    /**
     * Đổi một dòng phòng của database sang hình dạng mà Grid_Schema chấp nhận.
     *
     * Public và thuần (không $wpdb) để PHPUnit kiểm được hợp đồng dữ liệu này mà không
     * cần dựng WordPress — đây là chỗ dễ lệch nhất khi schema đổi.
     *
     * @param array<string,mixed> $room
     * @return array<string,mixed>
     */
    public static function map_room(array $room): array {
        $slots = [];
        foreach ($room['slots'] as $slot) {
            $slots[] = self::map_slot($slot);
        }
        return [
            'id' => (string) $room['id'],
            'name' => (string) $room['name'],
            'subtitle' => '',
            'colors' => ['accent' => (string) $room['accentColor']],
            'slots' => $slots,
        ];
    }

    /**
     * @param array<string,mixed> $slot
     * @return array<string,mixed>
     */
    public static function map_slot(array $slot): array {
        $overnight = (int) $slot['isOvernight'] === 1;
        return [
            'id' => (string) $slot['id'],
            'start' => self::clock((int) $slot['startMinute']),
            'end' => self::clock((int) $slot['endMinute']),
            'duration' => self::duration_text($slot),
            'durationMinutes' => self::duration_minutes($slot),
            'overnight' => $overnight,
            'icon' => $overnight ? 'moon' : '',
            'price' => (float) $slot['price'],
        ];
    }

    /**
     * @param mixed $cells
     * @param array<string,mixed> $context
     * @return array<string,array<string,mixed>>
     */
    public static function cells(mixed $cells, array $context): array {
        if (is_array($cells) && $cells !== []) {
            return $cells;
        }
        $rooms = self::rooms_of($context);
        if ($rooms === []) {
            return [];
        }
        $range = self::range($context);
        $roomIds = array_map(static fn(array $room): int => $room['id'], $rooms);

        $out = [];
        foreach (self::repository()->occupied($roomIds, $range['from'], $range['to']) as $row) {
            $key = Hotel_Booking_Grid_Schema::cell_key(
                (string) $row['roomId'],
                (string) $row['slotId'],
                $row['slotDate']
            );
            $out[$key] = ['status' => 'booked'];
        }
        return $out;
    }

    /**
     * Bảng combo hiện dưới lưới. Đây là thông tin cho khách đọc; số tiền thật do
     * Hotel_Booking_Combo_Pricer tính ở phía máy chủ.
     *
     * @param mixed $items
     * @param array<string,mixed> $context
     * @return array<int,array<string,mixed>>
     */
    public static function promotions(mixed $items, array $context): array {
        if (is_array($items) && $items !== []) {
            return $items;
        }
        $rooms = self::rooms_of($context);
        if ($rooms === []) {
            return [];
        }
        $rules = self::repository()->combo_rules();

        $out = [];
        foreach ($rooms as $room) {
            $tiers = self::tiers_for($room, $rules, count($room['slots']));
            if ($tiers === []) {
                continue;
            }
            $conditions = [];
            foreach ($tiers as $count => $percent) {
                $conditions[] = sprintf(
                    /* translators: 1: số khung giờ liền kề, 2: phần trăm giảm. */
                    __('%1$d khung giờ liền kề giảm %2$s%%', 'homestay-plugin'),
                    $count,
                    self::trim_percent($percent)
                );
            }
            $out[] = [
                'id' => 'combo-' . $room['id'],
                'title' => sprintf(
                    /* translators: %s là tên phòng. */
                    __('Ưu đãi combo phòng %s', 'homestay-plugin'),
                    $room['name']
                ),
                'description' => __('Chọn các khung giờ liền kề trong cùng một ngày để được giảm giá.', 'homestay-plugin'),
                'conditions' => $conditions,
                'status' => 'active',
                'appliesTo' => ['rooms' => [(string) $room['id']], 'minSlots' => 2],
            ];
        }
        return $out;
    }

    /* ------------------------------------------------------------ nội bộ */

    /**
     * Phòng của cơ sở đang mở. Phòng chưa map KiotViet bị loại — thà không bán còn hơn
     * bán rồi không đẩy được đơn.
     *
     * @param array<string,mixed> $context
     * @return array<int,array<string,mixed>>
     */
    private static function rooms_of(array $context): array {
        $repository = self::repository();
        $branchId = (int) ($context['branchId'] ?? 0);
        if ($branchId <= 0) {
            $branches = $repository->branches();
            $branchId = $branches === [] ? 0 : (int) $branches[0]['id'];
        }
        if ($branchId <= 0) {
            return [];
        }
        return array_values(array_filter(
            $repository->rooms($branchId),
            static fn(array $room): bool => $room['kiotvietRoomClassId'] > 0 && $room['slots'] !== []
        ));
    }

    /**
     * Mức combo áp cho một phòng, đã giải quyết theo tầng phòng rồi cơ sở rồi mặc định.
     * Dùng chính Combo_Pricer để hiển thị không bao giờ lệch với số tiền thật.
     *
     * @param array<string,mixed> $room
     * @param array<int,array<string,mixed>> $rules
     * @return array<int,string> slotCount => phần trăm
     */
    private static function tiers_for(array $room, array $rules, int $slotCount): array {
        $out = [];
        for ($count = 2; $count <= $slotCount; $count++) {
            $lines = [];
            for ($position = 0; $position < $count; $position++) {
                $lines[] = [
                    'roomId' => $room['id'],
                    'branchId' => $room['branchId'],
                    'slotId' => $position + 1,
                    'slotDate' => '1970-01-01',
                    'sortOrder' => $position + 1,
                    'price' => '0',
                ];
            }
            $priced = Hotel_Booking_Combo_Pricer::price($lines, $rules);
            $percent = (string) ($priced['runs'][0]['percent'] ?? '0');
            if ($percent !== '0') {
                $out[$count] = $percent;
            }
        }
        return $out;
    }

    /** "25.0000" -> "25", "42.5000" -> "42.5" */
    private static function trim_percent(string $percent): string {
        return str_contains($percent, '.') ? rtrim(rtrim($percent, '0'), '.') : $percent;
    }

    /**
     * @param array<string,mixed> $context
     * @return array{from:string,to:string}
     */
    private static function range(array $context): array {
        $range = Hotel_Booking_Grid_Provider::normalize_range(
            (string) ($context['from'] ?? ''),
            (int) ($context['days'] ?? Hotel_Booking_Grid_Provider::DEFAULT_DAYS)
        );
        try {
            $from = new DateTimeImmutable($range['from'] . ' 00:00:00', wp_timezone());
        } catch (Exception $error) {
            return ['from' => $range['from'], 'to' => $range['from']];
        }
        $to = $from->modify('+' . ($range['days'] - 1) . ' day');
        return [
            'from' => $range['from'],
            'to' => $to instanceof DateTimeImmutable ? $to->format('Y-m-d') : $range['from'],
        ];
    }

    private static function clock(int $minute): string {
        return sprintf('%02d:%02d', intdiv($minute, 60) % 24, $minute % 60);
    }

    /** @param array<string,mixed> $slot */
    private static function duration_minutes(array $slot): int {
        $start = (int) $slot['startMinute'];
        $end = (int) $slot['endMinute'];
        return $end > $start ? $end - $start : (1440 - $start) + $end;
    }

    /** @param array<string,mixed> $slot */
    private static function duration_text(array $slot): string {
        $minutes = self::duration_minutes($slot);
        $hours = intdiv($minutes, 60);
        if ($minutes % 60 === 0) {
            /* translators: %d là số giờ của khung giờ. */
            return sprintf(__('%d giờ', 'homestay-plugin'), $hours);
        }
        /* translators: 1: số giờ, 2: số phút lẻ. */
        return sprintf(__('%1$d giờ %2$d phút', 'homestay-plugin'), $hours, $minutes % 60);
    }

    private static function repository(): Hotel_Booking_Site_Catalog_Repository {
        return Hotel_Booking_Site_Catalog_Repository::make();
    }
}
```

- [ ] **Step 2: Đấu dây**

Trong `includes/class-hotel-booking-plugin.php`, thêm ngay trước `Hotel_Booking_Grid_Shortcode::instance()->register();`:

```php
        // Đổ dữ liệu thật vào bốn filter mà Grid_Provider đã mở sẵn.
        Hotel_Booking_Site_Catalog::register();
```

- [ ] **Step 3: Sửa lỗi preview hỏng khi đổi chi nhánh**

Trong `includes/rest/class-hotel-booking-grid-controller.php`, thêm vào mảng `'args'`, sau khoá `'days'`:

```php
                'preview' => [
                    'required' => false,
                    'type' => 'integer',
                    'sanitize_callback' => 'absint',
                    'validate_callback' => static fn($value): bool => in_array((int) $value, [0, 1], true),
                ],
                'previewRooms' => ['required' => false, 'type' => 'integer', 'sanitize_callback' => 'absint'],
                'previewSlots' => ['required' => false, 'type' => 'integer', 'sanitize_callback' => 'absint'],
                'previewSeed' => ['required' => false, 'type' => 'integer', 'sanitize_callback' => 'absint'],
```

Rồi thay toàn bộ phương thức `grid()` bằng:

```php
    public function grid(WP_REST_Request $request): WP_REST_Response {
        return $this->handle(function () use ($request): WP_REST_Response {
            // Bucket riêng, không dùng chung 'catalog'. Một trang có cả shortcode demo
            // lẫn bảng lịch sẽ tiêu hai luồng request khác nhau; gộp chung hạn mức khiến
            // luồng này làm luồng kia bị 429 dù bản thân nó chưa vượt ngưỡng nào.
            if ($limited = $this->rate_limit('grid', self::RATE_LIMIT, self::RATE_WINDOW)) {
                return $limited;
            }

            // Shortcode gắn nguồn xem thử lúc render rồi gỡ ngay. Không truyền cờ này
            // xuống thì lần đổi chi nhánh sau đó trả về schema rỗng và bảng tự ẩn.
            $preview = (int) $request->get_param('preview') === 1;
            if ($preview) {
                Hotel_Booking_Grid_Preview_Source::attach([
                    'rooms' => (int) $request->get_param('previewRooms'),
                    'slots' => (int) $request->get_param('previewSlots'),
                    'seed' => (int) $request->get_param('previewSeed'),
                ]);
            }
            try {
                return $this->ok($this->provider->schema([
                    'branchId' => (string) $request->get_param('branchId'),
                    'from' => (string) $request->get_param('from'),
                    'days' => (int) $request->get_param('days'),
                ]));
            } finally {
                if ($preview) {
                    Hotel_Booking_Grid_Preview_Source::detach();
                }
            }
        });
    }
```

- [ ] **Step 4: Truyền cờ preview xuống JavaScript**

Trong `public/class-hotel-booking-grid-shortcode.php`, thêm vào mảng trả về của `config()`, cạnh khoá `'strings'`:

```php
            'preview' => [
                'enabled' => false,
                'rooms' => 0,
                'slots' => 0,
                'seed' => 0,
            ],
```

Trong phương thức render, thay dòng `wp_localize_script(self::HANDLE_STORE, 'hotelBookingGrid', $this->config());` bằng:

```php
        $config = $this->config();
        $config['preview'] = [
            'enabled' => $preview,
            'rooms' => (int) $atts['preview_rooms'],
            'slots' => (int) $atts['preview_slots'],
            'seed' => (int) $atts['preview_seed'],
        ];
        wp_localize_script(self::HANDLE_STORE, 'hotelBookingGrid', $config);
```

Trong `public/js/booking-grid.js`, hàm `reload` (khoảng dòng 154) gọi `request({...})` với một object tham số; `request()` tự bỏ khoá rỗng nên chỉ cần thêm bốn khoá. Thay lời gọi đó bằng:

```js
        request({
            branchId: branchId,
            from: root.dataset.from || '',
            days: root.dataset.days || '',
            preview: config.preview && config.preview.enabled ? 1 : '',
            previewRooms: config.preview && config.preview.enabled ? config.preview.rooms : '',
            previewSlots: config.preview && config.preview.enabled ? config.preview.slots : '',
            previewSeed: config.preview && config.preview.enabled ? config.preview.seed : ''
        }).then(function (schema) {
```

- [ ] **Step 5: Thêm stub `__()` vào bootstrap của test**

`tests/bootstrap.php` chưa stub hàm dịch, nên bất kỳ lớp nào gọi `__()` đều fatal khi chạy PHPUnit. Thêm ngay trước dòng `require_once HOTEL_BOOKING_DIR . 'includes/class-hotel-booking-autoloader.php';`:

```php
function __(string $text, string $domain = ''): string {
    return $text;
}

function esc_html__(string $text, string $domain = ''): string {
    return $text;
}
```

- [ ] **Step 6: Viết test cho hợp đồng dữ liệu của lưới**

Tạo `tests/unit/SiteCatalogFilterTest.php`:

```php
<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Hình dạng dữ liệu mà Site_Catalog đẩy vào filter phải khớp đúng cái Grid_Schema chấp
 * nhận. Đây là chỗ dễ lệch nhất khi schema database đổi, và lệch thì bảng hiện sai
 * lặng lẽ chứ không báo lỗi.
 */
final class SiteCatalogFilterTest extends TestCase {
    /** @return array<string,mixed> */
    private static function slot(int $start, int $end, bool $overnight = false): array {
        return [
            'id' => 11,
            'label' => 'Khung 1',
            'startMinute' => $start,
            'endMinute' => $end,
            'crossesMidnight' => $end <= $start ? 1 : 0,
            'isOvernight' => $overnight ? 1 : 0,
            'price' => '240000.0000',
            'sortOrder' => 1,
        ];
    }

    public function test_ca_trong_ngay_doi_sang_gio_dong_ho(): void {
        $mapped = Hotel_Booking_Site_Catalog::map_slot(self::slot(540, 720));

        self::assertSame('11', $mapped['id']);
        self::assertSame('09:00', $mapped['start']);
        self::assertSame('12:00', $mapped['end']);
        self::assertSame(180, $mapped['durationMinutes']);
        self::assertFalse($mapped['overnight']);
        self::assertSame('', $mapped['icon']);
        self::assertSame(240000.0, $mapped['price']);
    }

    public function test_ca_qua_dem_tinh_dung_do_dai_vat_qua_nua_dem(): void {
        // 21:00 hôm nay tới 08:00 hôm sau = 11 tiếng, không phải số âm.
        $mapped = Hotel_Booking_Site_Catalog::map_slot(self::slot(1260, 480, true));

        self::assertSame('21:00', $mapped['start']);
        self::assertSame('08:00', $mapped['end']);
        self::assertSame(660, $mapped['durationMinutes']);
        self::assertTrue($mapped['overnight']);
        self::assertSame('moon', $mapped['icon']);
    }

    public function test_phong_giu_nguyen_thu_tu_ca(): void {
        $room = [
            'id' => 7,
            'branchId' => 2,
            'name' => 'XANH',
            'accentColor' => '#1f5f8b',
            'kiotvietRoomClassId' => 5,
            'slots' => [self::slot(540, 720), ['id' => 12] + self::slot(780, 960)],
        ];

        $mapped = Hotel_Booking_Site_Catalog::map_room($room);

        self::assertSame('7', $mapped['id']);
        self::assertSame(['accent' => '#1f5f8b'], $mapped['colors']);
        self::assertSame(['11', '12'], array_column($mapped['slots'], 'id'));
    }
}
```

- [ ] **Step 7: Chạy test**

Run: `composer test -- --filter SiteCatalogFilterTest`
Expected: PASS, 3 test

- [ ] **Step 8: Kiểm tra tĩnh**

Run:
```
python bin/check-structure.py
node --check public/js/booking-grid.js
```
Expected: `Van de : 0` và không có output từ node.

- [ ] **Step 9: Xác minh trên trang thật**

Tạo một trang chứa `[homestay_booking_grid]`. Trước khi xem, điền `kiotvietRoomClassId` cho ba phòng của HOM 2:

```sql
UPDATE wp_hotel_site_rooms SET kiotvietRoomClassId = 1 WHERE slug = 'xanh';
UPDATE wp_hotel_site_rooms SET kiotvietRoomClassId = 2 WHERE slug = 'hong';
UPDATE wp_hotel_site_rooms SET kiotvietRoomClassId = 3 WHERE slug = 'cam';
```

Expected: tab chi nhánh hiện sáu cơ sở; mở HOM 2 thấy ba phòng với đúng số ca và giá; khối khuyến mãi hiện "2 khung giờ liền kề giảm 25%…". Đổi sang HOM 1 thấy thông báo chưa có phòng — đúng như thiết kế, vì MÂY chưa map.

Thêm `[homestay_booking_grid preview="1"]` vào một trang khác, đổi chi nhánh: bảng phải giữ nguyên dữ liệu xem thử thay vì biến mất.

- [ ] **Step 10: Commit**

```bash
git add includes/domain/class-hotel-booking-site-catalog.php includes/class-hotel-booking-plugin.php includes/rest/class-hotel-booking-grid-controller.php public/class-hotel-booking-grid-shortcode.php public/js/booking-grid.js tests/bootstrap.php tests/unit/SiteCatalogFilterTest.php
git commit -m "feat(grid): đổ danh mục từ database vào lưới, sửa preview hỏng khi đổi chi nhánh"
```

---

### Task 6: Ràng buộc chọn ô — một phòng, một ngày, liền kề

**Files:**
- Modify: `public/js/booking-grid-store.js` (buildIndex, pruneSelection, toggle, selectMany, api)
- Modify: `public/js/booking-grid.js` (thông báo lý do từ chối)
- Modify: `public/class-hotel-booking-grid-shortcode.php` (ba chuỗi dịch mới)

**Interfaces:**
- Produces: `store.lastRejection(): string` — trả `''`, `'notSelectable'`, `'adjacentOnly'`, `'edgeOnly'`, hoặc `'scopeReset'`

- [ ] **Step 1: Thêm chỉ mục thứ tự ca**

Trong `public/js/booking-grid-store.js`, hàm `buildIndex`, sửa khối dựng `rooms`/`slots` thành:

```js
            var rooms = {};
            var slots = {};
            var slotOrder = {};
            current.rooms.forEach(function (room) {
                rooms[room.id] = room;
                (room.slots || []).forEach(function (slot, position) {
                    slots[room.id + '|' + slot.id] = slot;
                    // Thứ tự trong mảng CHÍNH LÀ sortOrder của DB. Hai ca liền kề không
                    // bao giờ sát giờ nhau (mọi phòng chừa giờ dọn), nên so giờ sẽ sai.
                    slotOrder[room.id + '|' + slot.id] = position;
                });
            });
```

và sửa câu `return` cuối hàm thành:

```js
            return {
                statuses: statuses,
                rooms: rooms,
                slots: slots,
                slotOrder: slotOrder,
                days: days,
                promotions: promotions
            };
```

- [ ] **Step 2: Thêm biến lý do từ chối và các hàm hỗ trợ**

Ngay sau dòng `var index = buildIndex(state.schema);` thêm:

```js
        var rejection = '';
```

Ngay sau hàm `isSelectable` thêm:

```js
        function orderOf(key) {
            var parts = String(key).split('|');
            return index.slotOrder[parts[0] + '|' + parts[1]];
        }

        /** Phạm vi đang chọn: một phòng, một ngày. null khi chưa chọn gì. */
        function scopeOf() {
            if (!state.selection.length) {
                return null;
            }
            var parts = state.selection[0].split('|');
            return { roomId: parts[0], date: parts[2] };
        }

        /** Thứ tự các ca đang chọn, đã sắp tăng dần. */
        function selectedOrders() {
            return state.selection.map(orderOf).sort(function (a, b) {
                return a - b;
            });
        }

        /**
         * Cắt lựa chọn về dải liên tiếp tính từ ca sớm nhất.
         *
         * Cần thiết sau khi tải lại schema: một ô ở giữa vừa bị người khác đặt mất sẽ
         * làm dải đứt đôi, và giữ nguyên cả hai nửa là bán một combo không có thật.
         */
        function enforceRun() {
            if (state.selection.length < 2) {
                return;
            }
            var sorted = state.selection.slice().sort(function (a, b) {
                return orderOf(a) - orderOf(b);
            });
            var run = [sorted[0]];
            for (var i = 1; i < sorted.length; i++) {
                if (orderOf(sorted[i]) !== orderOf(run[run.length - 1]) + 1) {
                    break;
                }
                run.push(sorted[i]);
            }
            state.selection = run;
        }
```

- [ ] **Step 3: Gọi enforceRun sau khi lọc lựa chọn**

Trong `pruneSelection`, thêm `enforceRun();` làm dòng cuối cùng của hàm, ngay sau lệnh gán `state.selection = state.selection.filter(...);`.

- [ ] **Step 4: Viết lại toggle và selectMany**

Thay toàn bộ hai phương thức `toggle` và `selectMany` trong đối tượng `api` bằng:

```js
            /** @return {boolean} true nếu trạng thái chọn có thay đổi */
            toggle: function (key) {
                rejection = '';
                var parts = String(key).split('|');
                if (parts.length !== 3 || orderOf(key) === undefined) {
                    rejection = 'notSelectable';
                    return false;
                }
                var order = orderOf(key);
                var position = state.selection.indexOf(key);

                if (position !== -1) {
                    // Bỏ ô giữa sẽ làm đứt dải, nên chỉ cho bỏ ở hai đầu.
                    var current = selectedOrders();
                    if (current.length > 1 && order !== current[0] && order !== current[current.length - 1]) {
                        rejection = 'edgeOnly';
                        return false;
                    }
                    state.selection.splice(position, 1);
                    emit();
                    return true;
                }

                if (!isSelectable(resolveCell(parts[0], parts[1], parts[2]))) {
                    rejection = 'notSelectable';
                    return false;
                }
                if (state.schema.display.multiSelect === false || !state.selection.length) {
                    state.selection = [key];
                    emit();
                    return true;
                }

                var scope = scopeOf();
                // Đổi phòng hoặc đổi ngày là ý định mới, không phải lỗi: bắt đầu lại.
                if (scope.roomId !== parts[0] || scope.date !== parts[2]) {
                    state.selection = [key];
                    rejection = 'scopeReset';
                    emit();
                    return true;
                }

                var orders = selectedOrders();
                if (order !== orders[0] - 1 && order !== orders[orders.length - 1] + 1) {
                    rejection = 'adjacentOnly';
                    return false;
                }
                state.selection.push(key);
                emit();
                return true;
            },

            /**
             * Chọn cả một dải ô. Chỉ giữ phần cùng phòng, cùng ngày và liên tiếp tính
             * từ ô đầu tiên; phần còn lại bị bỏ chứ không làm hỏng cả thao tác.
             *
             * @return {boolean} true nếu lựa chọn có thay đổi
             */
            selectMany: function (keys) {
                rejection = '';
                if (state.schema.display.multiSelect === false) {
                    return false;
                }
                var usable = (keys || []).map(String).filter(function (key) {
                    var parts = key.split('|');
                    return parts.length === 3
                        && orderOf(key) !== undefined
                        && isSelectable(resolveCell(parts[0], parts[1], parts[2]));
                });
                if (!usable.length) {
                    rejection = 'notSelectable';
                    return false;
                }
                var first = usable[0].split('|');
                var scoped = usable.filter(function (key) {
                    var parts = key.split('|');
                    return parts[0] === first[0] && parts[2] === first[2];
                }).sort(function (a, b) {
                    return orderOf(a) - orderOf(b);
                });
                var run = [scoped[0]];
                for (var i = 1; i < scoped.length; i++) {
                    if (orderOf(scoped[i]) !== orderOf(run[run.length - 1]) + 1) {
                        break;
                    }
                    run.push(scoped[i]);
                }
                if (scoped.length !== usable.length || run.length !== scoped.length) {
                    rejection = 'adjacentOnly';
                }
                state.selection = run;
                emit();
                return true;
            },

            lastRejection: function () {
                return rejection;
            },
```

- [ ] **Step 5: Nói ra lý do từ chối**

Trong `public/js/booking-grid.js`, thay khối xử lý toggle hiện tại (hàm gọi `store.toggle(key)` rồi `announce(text.cellNotSelectable)`) bằng:

```js
        function rejectionText() {
            var reason = store.lastRejection();
            if (reason === 'adjacentOnly') {
                return text.adjacentOnly || '';
            }
            if (reason === 'edgeOnly') {
                return text.edgeOnly || '';
            }
            return text.cellNotSelectable || '';
        }

        function onToggle(key) {
            // toggle trả về false khi ô không đặt được — nói ra lý do, đừng im lặng.
            if (store.toggle(key)) {
                if (store.lastRejection() === 'scopeReset') {
                    announce(text.selectionReset || '');
                    return;
                }
                announceCount();
                return;
            }
            announce(rejectionText());
        }

        function onSelectMany(keys) {
            if (store.selectMany(keys)) {
                announceCount();
                return;
            }
            announce(rejectionText());
        }
```

Rồi đổi các chỗ gọi: nơi nào đang gọi `store.toggle(key)` trong handler thì gọi `onToggle(key)`; nơi nào gọi `store.selectMany(keys)` thì gọi `onSelectMany(keys)`.

- [ ] **Step 6: Thêm ba chuỗi dịch**

Trong `public/class-hotel-booking-grid-shortcode.php`, phương thức `strings()`, thêm ngay sau dòng `'cellNotSelectable' => ...`:

```php
            'adjacentOnly' => __('Chỉ chọn được các khung giờ liền kề trong cùng một phòng, cùng một ngày.', 'homestay-plugin'),
            'edgeOnly' => __('Chỉ bỏ chọn được khung giờ đầu hoặc cuối của dải đang chọn.', 'homestay-plugin'),
            'selectionReset' => __('Đã chuyển sang phòng khác, lựa chọn cũ được xoá.', 'homestay-plugin'),
```

- [ ] **Step 7: Kiểm tra cú pháp**

Run:
```
node --check public/js/booking-grid-store.js
node --check public/js/booking-grid.js
python bin/check-structure.py
```
Expected: không lỗi.

- [ ] **Step 8: Kiểm tra bằng tay trên trang thật**

Mở trang có lưới, chi nhánh HOM 2:

| Thao tác | Kỳ vọng |
| --- | --- |
| Bấm ca 1 của XANH ngày mai | Ô được chọn, tổng tiền hiện giá gốc 240.000 |
| Bấm tiếp ca 2 cùng ngày | Hai ô được chọn, tổng tiền 360.000 |
| Bấm ca 4 cùng ngày | Từ chối, đọc "Chỉ chọn được các khung giờ liền kề…" |
| Bấm ca 1 của HỒNG | Lựa chọn cũ mất, chỉ còn ô mới |
| Chọn ca 1+2+3 rồi bấm lại ca 2 | Từ chối, đọc "Chỉ bỏ chọn được khung giờ đầu hoặc cuối…" |
| Chọn ca 1+2+3 rồi bấm lại ca 3 | Còn ca 1+2, tổng tiền quay về 360.000 |

- [ ] **Step 9: Commit**

```bash
git add public/js/booking-grid-store.js public/js/booking-grid.js public/class-hotel-booking-grid-shortcode.php
git commit -m "feat(grid): ràng buộc chọn ô một phòng một ngày và liền kề"
```

---

### Task 7: DTO cho yêu cầu đặt phòng

**Files:**
- Create: `includes/dto/class-hotel-booking-site-booking-request.php`
- Test: `tests/unit/SiteBookingRequestTest.php`

**Interfaces:**
- Consumes: các stub `sanitize_text_field`, `absint`, `is_email` trong `tests/bootstrap.php`
- Produces: `Hotel_Booking_Site_Booking_Request::from_array(array $raw): self`, ném `InvalidArgumentException` khi dữ liệu sai. Thuộc tính readonly public: `roomId:int`, `date:string`, `slotIds:int[]`, `customerName:string`, `phone:string`, `email:string`, `adultQuantity:int`, `childQuantity:int`, `note:string`

- [ ] **Step 1: Viết test thất bại**

Tạo `tests/unit/SiteBookingRequestTest.php`:

```php
<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Ranh giới hệ thống: mọi dữ liệu từ khách phải bị nghi ngờ. Giá KHÔNG có mặt ở đây —
 * máy chủ tự tính, không bao giờ nhận số tiền do trình duyệt gửi lên.
 */
final class SiteBookingRequestTest extends TestCase {
    /** @return array<string,mixed> */
    private static function valid(): array {
        return [
            'roomId' => 7,
            'date' => '2026-09-01',
            'slotIds' => [11, 12],
            'customerName' => '  Nguyễn Văn A  ',
            'phone' => '0901 234 567',
            'email' => 'a@example.com',
            'adultQuantity' => 2,
            'childQuantity' => 0,
            'note' => 'Xin phòng tầng cao',
        ];
    }

    public function test_chuan_hoa_du_lieu_hop_le(): void {
        $request = Hotel_Booking_Site_Booking_Request::from_array(self::valid());

        self::assertSame(7, $request->roomId);
        self::assertSame('2026-09-01', $request->date);
        self::assertSame([11, 12], $request->slotIds);
        self::assertSame('Nguyễn Văn A', $request->customerName);
        self::assertSame('0901234567', $request->phone);
    }

    public function test_tu_choi_ngay_sai_dinh_dang(): void {
        $this->expectException(InvalidArgumentException::class);

        Hotel_Booking_Site_Booking_Request::from_array(['date' => '01/09/2026'] + self::valid());
    }

    public function test_tu_choi_so_dien_thoai_khong_hop_le(): void {
        $this->expectException(InvalidArgumentException::class);

        Hotel_Booking_Site_Booking_Request::from_array(['phone' => '123'] + self::valid());
    }

    public function test_tu_choi_danh_sach_ca_rong(): void {
        $this->expectException(InvalidArgumentException::class);

        Hotel_Booking_Site_Booking_Request::from_array(['slotIds' => []] + self::valid());
    }

    public function test_bo_ca_trung_lap(): void {
        $request = Hotel_Booking_Site_Booking_Request::from_array(['slotIds' => [11, 11, 12]] + self::valid());

        self::assertSame([11, 12], $request->slotIds);
    }

    public function test_email_sai_bi_bo_qua_chu_khong_lam_hong_don(): void {
        // Email là tuỳ chọn. Từ chối cả đơn vì một ký tự thừa trong email là quá đáng.
        $request = Hotel_Booking_Site_Booking_Request::from_array(['email' => 'khong-phai-email'] + self::valid());

        self::assertSame('', $request->email);
    }

    public function test_tu_choi_khi_khong_co_nguoi_lon(): void {
        $this->expectException(InvalidArgumentException::class);

        Hotel_Booking_Site_Booking_Request::from_array(['adultQuantity' => 0] + self::valid());
    }
}
```

- [ ] **Step 2: Chạy test, xác nhận đỏ**

Run: `composer test -- --filter SiteBookingRequestTest`
Expected: FAIL với `Class "Hotel_Booking_Site_Booking_Request" not found`

- [ ] **Step 3: Viết DTO**

Tạo `includes/dto/class-hotel-booking-site-booking-request.php`:

```php
<?php
/**
 * Yêu cầu đặt phòng gửi từ lưới.
 *
 * Cố ý KHÔNG có trường giá, tổng tiền hay giảm giá: máy chủ đọc giá từ database và tự
 * tính, không bao giờ tin con số nào do trình duyệt gửi lên.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Site_Booking_Request {
    private const MAX_SLOTS = 8;

    /** @param array<int,int> $slotIds */
    private function __construct(
        public readonly int $roomId,
        public readonly string $date,
        public readonly array $slotIds,
        public readonly string $customerName,
        public readonly string $phone,
        public readonly string $email,
        public readonly int $adultQuantity,
        public readonly int $childQuantity,
        public readonly string $note
    ) {}

    /** @param array<string,mixed> $raw */
    public static function from_array(array $raw): self {
        $roomId = absint($raw['roomId'] ?? 0);
        if ($roomId <= 0) {
            throw new InvalidArgumentException('Thiếu phòng.');
        }

        $date = sanitize_text_field($raw['date'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            throw new InvalidArgumentException('Ngày không đúng định dạng YYYY-MM-DD.');
        }

        $slotIds = [];
        foreach (is_array($raw['slotIds'] ?? null) ? $raw['slotIds'] : [] as $value) {
            $id = absint($value);
            if ($id > 0 && !in_array($id, $slotIds, true)) {
                $slotIds[] = $id;
            }
        }
        if ($slotIds === []) {
            throw new InvalidArgumentException('Chưa chọn khung giờ nào.');
        }
        if (count($slotIds) > self::MAX_SLOTS) {
            throw new InvalidArgumentException('Chọn quá nhiều khung giờ trong một lượt đặt.');
        }

        $customerName = sanitize_text_field($raw['customerName'] ?? '');
        if ($customerName === '') {
            throw new InvalidArgumentException('Thiếu tên người đặt.');
        }

        // Giữ lại chữ số và dấu cộng đầu số; khách hay gõ kèm dấu cách hoặc dấu chấm.
        $phone = preg_replace('/[^0-9+]/', '', sanitize_text_field($raw['phone'] ?? '')) ?? '';
        if (strlen($phone) < 8 || strlen($phone) > 20) {
            throw new InvalidArgumentException('Số điện thoại không hợp lệ.');
        }

        $email = sanitize_text_field($raw['email'] ?? '');
        $email = $email !== '' && is_email($email) !== false ? $email : '';

        $adultQuantity = absint($raw['adultQuantity'] ?? 0);
        if ($adultQuantity < 1) {
            throw new InvalidArgumentException('Cần ít nhất một người lớn.');
        }

        return new self(
            $roomId,
            $date,
            $slotIds,
            $customerName,
            $phone,
            $email,
            $adultQuantity,
            absint($raw['childQuantity'] ?? 0),
            sanitize_text_field($raw['note'] ?? '')
        );
    }
}
```

- [ ] **Step 4: Chạy test, xác nhận xanh**

Run: `composer test -- --filter SiteBookingRequestTest`
Expected: PASS, 7 test

- [ ] **Step 5: Commit**

```bash
git add includes/dto/class-hotel-booking-site-booking-request.php tests/unit/SiteBookingRequestTest.php
git commit -m "feat(dto): chuẩn hoá và kiểm tra yêu cầu đặt phòng từ lưới"
```

---

### Task 8: Repository ghi booking

**Files:**
- Create: `includes/repository/class-hotel-booking-site-booking-repository.php`

**Interfaces:**
- Consumes: `Hotel_Booking_Repository_Base`, `Hotel_Booking_DateTime::utc_now()` (đã có)
- Produces: `Hotel_Booking_Site_Booking_Repository::make(): static`, các hằng `STATUS_PENDING`/`STATUS_CONFIRMED`/`STATUS_FAILED`/`STATUS_UNKNOWN`, và
  - `find_by_idempotency(string $key): ?array`
  - `find(string $uuid): ?array`
  - `insert_booking(array $row): bool`
  - `claim_slots(string $uuid, array $slots): array` — `$slots` mỗi phần tử `['roomId'=>int,'slotId'=>int,'slotDate'=>string,'price'=>string]`; trả về danh sách ô KHÔNG chiếm được, rỗng nghĩa là thành công
  - `delete_slots(string $uuid): void`
  - `delete_booking(string $uuid): void`
  - `mark(string $uuid, string $status, array $extra = []): void`
  - `recent(array $filters = []): array`

- [ ] **Step 1: Viết repository**

Tạo `includes/repository/class-hotel-booking-site-booking-repository.php`:

```php
<?php
/**
 * Ghi và đọc booking của website.
 *
 * claim_slots() là trái tim của cơ chế chống đặt trùng: nó dựa hoàn toàn vào
 * UNIQUE KEY (roomId, slotId, slotDate). Không có khoá ứng dụng nào ở tầng PHP —
 * hai request đồng thời do MySQL phân xử, và bên thua nhận về danh sách ô đã mất.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Site_Booking_Repository extends Hotel_Booking_Repository_Base {
    public const STATUS_PENDING = 'pending';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_FAILED = 'failed';
    public const STATUS_UNKNOWN = 'unknown';

    /** @return array<string,mixed>|null */
    public function find_by_idempotency(string $key): ?array {
        $table = $this->table('hotel_site_bookings');
        $row = $this->db->get_row(
            $this->db->prepare("SELECT * FROM `{$table}` WHERE idempotencyKey = %s", $key),
            ARRAY_A
        );
        return is_array($row) ? $row : null;
    }

    /** @return array<string,mixed>|null */
    public function find(string $uuid): ?array {
        $table = $this->table('hotel_site_bookings');
        $row = $this->db->get_row(
            $this->db->prepare("SELECT * FROM `{$table}` WHERE uuid = %s", $uuid),
            ARRAY_A
        );
        return is_array($row) ? $row : null;
    }

    /** @param array<string,mixed> $row */
    public function insert_booking(array $row): bool {
        $row['createdAt'] = Hotel_Booking_DateTime::utc_now();
        $row['updatedAt'] = $row['createdAt'];
        return $this->upsert(
            $this->table('hotel_site_bookings'),
            $row,
            ['branchId', 'adultQuantity', 'childQuantity']
        );
    }

    /**
     * Chiếm chỗ. Mỗi ô là một INSERT riêng để biết đích danh ô nào bị mất.
     *
     * Dùng INSERT IGNORE thay vì bắt lỗi trùng khoá: $wpdb->query() trả về false cho
     * mọi loại lỗi SQL nên không phân biệt được trùng khoá với lỗi khác, còn
     * INSERT IGNORE trả về số hàng thật sự chèn nên 0 là tín hiệu rõ ràng.
     *
     * @param array<int,array<string,mixed>> $slots
     * @return array<int,array<string,mixed>> ô KHÔNG chiếm được; rỗng nghĩa là thành công
     */
    public function claim_slots(string $uuid, array $slots): array {
        $table = $this->table('hotel_site_booking_slots');
        $lost = [];
        foreach ($slots as $slot) {
            $affected = $this->db->query($this->db->prepare(
                "INSERT IGNORE INTO `{$table}` (bookingUuid, roomId, slotId, slotDate, price)
                 VALUES (%s, %d, %d, %s, %s)",
                $uuid,
                (int) $slot['roomId'],
                (int) $slot['slotId'],
                (string) $slot['slotDate'],
                (string) $slot['price']
            ));
            if ($affected === false || (int) $affected === 0) {
                $lost[] = [
                    'type' => 'slot',
                    'roomId' => (int) $slot['roomId'],
                    'slotId' => (int) $slot['slotId'],
                    'slotDate' => (string) $slot['slotDate'],
                    'reason' => 'already_booked',
                ];
            }
        }
        return $lost;
    }

    public function delete_slots(string $uuid): void {
        $table = $this->table('hotel_site_booking_slots');
        $this->db->query($this->db->prepare("DELETE FROM `{$table}` WHERE bookingUuid = %s", $uuid));
    }

    public function delete_booking(string $uuid): void {
        $table = $this->table('hotel_site_bookings');
        $this->db->query($this->db->prepare("DELETE FROM `{$table}` WHERE uuid = %s", $uuid));
    }

    /**
     * Đổi trạng thái đơn.
     *
     * @param array<string,mixed> $extra kiotvietOrderUuid, syncError
     */
    public function mark(string $uuid, string $status, array $extra = []): void {
        $table = $this->table('hotel_site_bookings');
        $this->db->query($this->db->prepare(
            "UPDATE `{$table}` SET status = %s, kiotvietOrderUuid = %s, syncError = %s, updatedAt = %s WHERE uuid = %s",
            $status,
            (string) ($extra['kiotvietOrderUuid'] ?? ''),
            (string) ($extra['syncError'] ?? ''),
            Hotel_Booking_DateTime::utc_now(),
            $uuid
        ));
    }

    /**
     * Danh sách đơn cho màn quản trị.
     *
     * @param array<string,mixed> $filters status, limit
     * @return array<int,array<string,mixed>>
     */
    public function recent(array $filters = []): array {
        $table = $this->table('hotel_site_bookings');
        $limit = max(1, min(200, (int) ($filters['limit'] ?? 50)));
        $status = (string) ($filters['status'] ?? '');
        $allowed = [self::STATUS_PENDING, self::STATUS_CONFIRMED, self::STATUS_FAILED, self::STATUS_UNKNOWN];

        if (in_array($status, $allowed, true)) {
            $sql = $this->db->prepare(
                "SELECT * FROM `{$table}` WHERE status = %s ORDER BY createdAt DESC LIMIT %d",
                $status,
                $limit
            );
        } else {
            $sql = $this->db->prepare("SELECT * FROM `{$table}` ORDER BY createdAt DESC LIMIT %d", $limit);
        }
        $rows = $this->db->get_results($sql, ARRAY_A);
        return is_array($rows) ? $rows : [];
    }
}
```

- [ ] **Step 2: Kiểm tra cấu trúc**

Run: `python bin/check-structure.py`
Expected: `Van de : 0`

- [ ] **Step 3: Commit**

```bash
git add includes/repository/class-hotel-booking-site-booking-repository.php
git commit -m "feat(repository): ghi booking và chiếm ô bằng ràng buộc UNIQUE"
```

---

### Task 9: Site_Booking_Service — luồng submit

**Files:**
- Create: `includes/domain/class-hotel-booking-site-booking-service.php`

**Interfaces:**
- Consumes: `Hotel_Booking_Site_Catalog_Repository` (Task 3), `Hotel_Booking_Site_Booking_Repository` (Task 8), `Hotel_Booking_Combo_Pricer` (Task 1), `Hotel_Booking_Site_Booking_Request` (Task 7), `Hotel_Booking_Order_Gateway`, `Hotel_Booking_Order_Repository`, `Hotel_Booking_Conflict_Exception`, `Hotel_Booking_Api_Exception`, `Hotel_Booking_Money`, `Hotel_Booking_Logger`
- Produces: `Hotel_Booking_Site_Booking_Service::create(): self` và `book(Hotel_Booking_Site_Booking_Request $request, string $idempotencyKey): array` trả về `['uuid','code','status','subtotal','discount','total','message']`

- [ ] **Step 1: Viết service**

Tạo `includes/domain/class-hotel-booking-site-booking-service.php`:

```php
<?php
/**
 * Đặt phòng: ghi database TRƯỚC, đẩy KiotViet SAU.
 *
 * Ngược hoàn toàn với Hotel_Booking_Booking_Service (luồng cũ, KiotViet là nguồn sự
 * thật). Ở đây database là nguồn sự thật, nên ô phải được chiếm trước mọi lời gọi mạng.
 *
 * Ba loại lỗi, ba cách xử lý khác nhau — xử lý sai sẽ dẫn tới phòng bị khoá ở KiotViet
 * trong khi web vẫn hiện trống:
 *   1. Trùng ô                  -> 409, chưa gọi mạng lần nào nên dọn sạch được
 *   2. KiotViet từ chối rõ ràng -> failed, XOÁ ô để trả về cho khách khác
 *   3. Timeout / 5xx            -> unknown, GIỮ ô, chờ đối soát
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Site_Booking_Service {
    public function __construct(
        private readonly Hotel_Booking_Site_Catalog_Repository $catalog,
        private readonly Hotel_Booking_Site_Booking_Repository $bookings,
        private readonly Hotel_Booking_Order_Gateway $orders
    ) {}

    public static function create(): self {
        return new self(
            Hotel_Booking_Site_Catalog_Repository::make(),
            Hotel_Booking_Site_Booking_Repository::make(),
            Hotel_Booking_Order_Gateway::create()
        );
    }

    /** @return array<string,mixed> uuid, code, status, subtotal, discount, total, message */
    public function book(Hotel_Booking_Site_Booking_Request $request, string $idempotencyKey): array {
        $existing = $this->bookings->find_by_idempotency($idempotencyKey);
        if ($existing !== null) {
            return $this->present($existing);
        }

        $room = $this->catalog->room($request->roomId);
        if ($room === null || (int) $room['active'] !== 1) {
            throw new InvalidArgumentException('Phòng không còn nhận đặt.');
        }
        if ((int) $room['kiotvietRoomClassId'] <= 0) {
            throw new InvalidArgumentException('Phòng chưa sẵn sàng nhận đặt trực tuyến.');
        }

        $lines = $this->lines($room, $request);
        $this->assert_adjacent($lines);
        $this->assert_future($request->date, $lines[0]);

        $priced = Hotel_Booking_Combo_Pricer::price($lines, $this->catalog->combo_rules());

        $uuid = wp_generate_uuid4();
        $code = $this->code();
        $window = $this->window($request->date, $lines);

        $inserted = $this->bookings->insert_booking([
            'uuid' => $uuid,
            'code' => $code,
            'branchId' => (int) $room['branchId'],
            'customerName' => $request->customerName,
            'phone' => $request->phone,
            'email' => $request->email,
            'note' => $request->note,
            'adultQuantity' => $request->adultQuantity,
            'childQuantity' => $request->childQuantity,
            'checkInTime' => $window['checkIn'],
            'checkOutTime' => $window['checkOut'],
            'subtotal' => $priced['subtotal'],
            'discount' => $priced['discount'],
            'total' => $priced['total'],
            'status' => Hotel_Booking_Site_Booking_Repository::STATUS_PENDING,
            'linesSnapshot' => (string) wp_json_encode(['lines' => $lines, 'priced' => $priced]),
            'kiotvietOrderUuid' => '',
            'syncError' => '',
            'idempotencyKey' => $idempotencyKey,
        ]);
        if (!$inserted) {
            throw new RuntimeException('Không ghi được đơn đặt phòng.');
        }

        // Chiếm ô TRƯỚC khi gọi mạng: không ai chen vào được lúc đang chờ KiotViet.
        $lost = $this->bookings->claim_slots($uuid, array_map(static fn(array $line): array => [
            'roomId' => $line['roomId'],
            'slotId' => $line['slotId'],
            'slotDate' => $line['slotDate'],
            'price' => $line['price'],
        ], $lines));

        if ($lost !== []) {
            // Chưa gọi mạng lần nào nên dọn sạch được, không để lại rác.
            $this->bookings->delete_slots($uuid);
            $this->bookings->delete_booking($uuid);
            throw Hotel_Booking_Conflict_Exception::from(
                $lost,
                __('Một số khung giờ vừa được người khác đặt mất.', 'homestay-plugin')
            );
        }

        return $this->push($uuid, $code, $room, $request, $lines, $priced, $window);
    }

    /* ------------------------------------------------------------ nội bộ */

    /**
     * @param array<string,mixed> $room
     * @param array<int,array<string,mixed>> $lines
     * @param array<string,mixed> $priced
     * @param array{checkIn:string,checkOut:string} $window
     * @return array<string,mixed>
     */
    private function push(
        string $uuid,
        string $code,
        array $room,
        Hotel_Booking_Site_Booking_Request $request,
        array $lines,
        array $priced,
        array $window
    ): array {
        $overnightOnly = true;
        foreach ($lines as $line) {
            if ((int) $line['isOvernight'] !== 1) {
                $overnightOnly = false;
                break;
            }
        }

        $payload = [
            'phone' => $request->phone,
            'customerName' => $request->customerName,
            'email' => $request->email,
            'checkInTime' => $window['checkIn'],
            'checkOutTime' => $window['checkOut'],
            'counterType' => $overnightOnly ? 3 : 1,
            'branchId' => (int) $room['kiotvietBranchId'],
            'adultQuantity' => $request->adultQuantity,
            'childQuantity' => $request->childQuantity,
            'note' => $request->note,
            'roomClasses' => [[
                'id' => (int) $room['kiotvietRoomClassId'],
                'quantity' => 1,
                'price' => Hotel_Booking_Money::from($priced['total'])->to_kiotviet_amount(),
                'note' => $code,
                'version' => 0,
            ]],
        ];

        try {
            $order = $this->orders->create_order($payload);
        } catch (Hotel_Booking_Api_Exception $error) {
            return $this->on_api_error($uuid, $code, $priced, $error);
        } catch (Throwable $error) {
            // Ngoại lệ lạ: coi như không biết kết quả, giữ ô cho an toàn.
            return $this->on_unknown($uuid, $code, $priced, $error->getMessage());
        }

        if (!is_array($order) || empty($order['uuid'])) {
            return $this->on_unknown($uuid, $code, $priced, 'KiotViet không trả về Order hợp lệ.');
        }

        $this->bookings->mark(
            $uuid,
            Hotel_Booking_Site_Booking_Repository::STATUS_CONFIRMED,
            ['kiotvietOrderUuid' => (string) $order['uuid']]
        );
        Hotel_Booking_Order_Repository::make()->upsert_order($order);

        return [
            'uuid' => $uuid,
            'code' => $code,
            'status' => Hotel_Booking_Site_Booking_Repository::STATUS_CONFIRMED,
            'subtotal' => $priced['subtotal'],
            'discount' => $priced['discount'],
            'total' => $priced['total'],
            'message' => __('Đặt phòng thành công.', 'homestay-plugin'),
        ];
    }

    /**
     * KiotViet từ chối rõ ràng: chắc chắn đơn KHÔNG được tạo, nên xoá ô là an toàn.
     *
     * @param array<string,mixed> $priced
     * @return array<string,mixed>
     */
    private function on_api_error(string $uuid, string $code, array $priced, Hotel_Booking_Api_Exception $error): array {
        if ($this->is_indeterminate($error)) {
            return $this->on_unknown($uuid, $code, $priced, $error->getMessage());
        }
        $this->bookings->delete_slots($uuid);
        $this->bookings->mark(
            $uuid,
            Hotel_Booking_Site_Booking_Repository::STATUS_FAILED,
            ['syncError' => $error->getMessage()]
        );
        Hotel_Booking_Logger::error('Đẩy đơn website sang KiotViet thất bại: ' . $error->getMessage());

        return [
            'uuid' => $uuid,
            'code' => $code,
            'status' => Hotel_Booking_Site_Booking_Repository::STATUS_FAILED,
            'subtotal' => $priced['subtotal'],
            'discount' => $priced['discount'],
            'total' => $priced['total'],
            'message' => __('Không gửi được đơn sang hệ thống lễ tân. Vui lòng liên hệ trực tiếp kèm mã đơn.', 'homestay-plugin'),
        ];
    }

    /**
     * Không biết đơn có được tạo hay không: GIỮ ô lại.
     *
     * Xoá ô ở đây mà thực ra KiotViet đã nhận đơn thì phòng bị khoá bên đó còn web vẫn
     * hiện trống, và khách sau đặt vào sẽ bị từ chối mà không ai truy được nguyên nhân.
     * Thà giữ chỗ thừa vài phút còn hơn bán trùng.
     *
     * @param array<string,mixed> $priced
     * @return array<string,mixed>
     */
    private function on_unknown(string $uuid, string $code, array $priced, string $reason): array {
        $this->bookings->mark(
            $uuid,
            Hotel_Booking_Site_Booking_Repository::STATUS_UNKNOWN,
            ['syncError' => $reason]
        );
        Hotel_Booking_Logger::error('Đơn website chưa xác định kết quả tại KiotViet: ' . $reason);

        return [
            'uuid' => $uuid,
            'code' => $code,
            'status' => Hotel_Booking_Site_Booking_Repository::STATUS_UNKNOWN,
            'subtotal' => $priced['subtotal'],
            'discount' => $priced['discount'],
            'total' => $priced['total'],
            'message' => __('Đơn đang chờ xác nhận, lễ tân sẽ gọi lại cho bạn.', 'homestay-plugin'),
        ];
    }

    /** Timeout và 5xx là "không biết kết quả"; 4xx là "chắc chắn hỏng". */
    private function is_indeterminate(Hotel_Booking_Api_Exception $error): bool {
        $message = strtolower($error->getMessage());
        foreach (['timeout', 'timed out', 'curl', '500', '502', '503', '504'] as $needle) {
            if (str_contains($message, $needle)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Đối chiếu ca khách chọn với ca thật trong database. Giá lấy từ database, không
     * bao giờ lấy từ yêu cầu.
     *
     * @param array<string,mixed> $room
     * @return array<int,array<string,mixed>>
     */
    private function lines(array $room, Hotel_Booking_Site_Booking_Request $request): array {
        $bySlotId = [];
        foreach ($room['slots'] as $slot) {
            $bySlotId[$slot['id']] = $slot;
        }

        $lines = [];
        foreach ($request->slotIds as $slotId) {
            if (!isset($bySlotId[$slotId])) {
                throw new InvalidArgumentException('Khung giờ không còn tồn tại, vui lòng tải lại bảng.');
            }
            $slot = $bySlotId[$slotId];
            $lines[] = [
                'roomId' => (int) $room['id'],
                'branchId' => (int) $room['branchId'],
                'slotId' => (int) $slot['id'],
                'slotDate' => $request->date,
                'sortOrder' => (int) $slot['sortOrder'],
                'price' => (string) $slot['price'],
                'label' => (string) $slot['label'],
                'startMinute' => (int) $slot['startMinute'],
                'endMinute' => (int) $slot['endMinute'],
                'crossesMidnight' => (int) $slot['crossesMidnight'],
                'isOvernight' => (int) $slot['isOvernight'],
            ];
        }
        usort($lines, static fn(array $a, array $b): int => $a['sortOrder'] <=> $b['sortOrder']);
        return $lines;
    }

    /** @param array<int,array<string,mixed>> $lines */
    private function assert_adjacent(array $lines): void {
        for ($index = 1; $index < count($lines); $index++) {
            if ($lines[$index]['sortOrder'] !== $lines[$index - 1]['sortOrder'] + 1) {
                throw new InvalidArgumentException('Chỉ đặt được các khung giờ liền kề trong cùng một ngày.');
            }
        }
    }

    /** @param array<string,mixed> $firstLine */
    private function assert_future(string $date, array $firstLine): void {
        try {
            $start = new DateTimeImmutable($date . ' 00:00:00', wp_timezone());
        } catch (Exception $error) {
            throw new InvalidArgumentException('Ngày không hợp lệ.');
        }
        $start = $start->modify('+' . (int) $firstLine['startMinute'] . ' minutes');
        if (!$start instanceof DateTimeImmutable || $start->getTimestamp() <= time()) {
            throw new InvalidArgumentException('Khung giờ đã qua, vui lòng chọn thời điểm khác.');
        }
    }

    /**
     * Giờ nhận và giờ trả, suy ra từ ca đầu và ca cuối.
     *
     * @param array<int,array<string,mixed>> $lines
     * @return array{checkIn:string,checkOut:string}
     */
    private function window(string $date, array $lines): array {
        $first = $lines[0];
        $last = $lines[count($lines) - 1];
        $base = new DateTimeImmutable($date . ' 00:00:00', wp_timezone());

        $checkIn = $base->modify('+' . (int) $first['startMinute'] . ' minutes');
        $checkOut = $base->modify('+' . (int) $last['endMinute'] . ' minutes');
        if ((int) $last['crossesMidnight'] === 1) {
            $checkOut = $checkOut->modify('+1 day');
        }

        return [
            'checkIn' => $checkIn->format('Y-m-d H:i:s'),
            'checkOut' => $checkOut->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function present(array $row): array {
        return [
            'uuid' => (string) $row['uuid'],
            'code' => (string) $row['code'],
            'status' => (string) $row['status'],
            'subtotal' => (string) $row['subtotal'],
            'discount' => (string) $row['discount'],
            'total' => (string) $row['total'],
            'message' => __('Đơn này đã được ghi nhận trước đó.', 'homestay-plugin'),
        ];
    }

    /** Mã đơn cho khách đọc qua điện thoại: bỏ 0, O, 1, I để không nghe nhầm. */
    private function code(): string {
        $alphabet = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
        $out = 'HS';
        for ($index = 0; $index < 6; $index++) {
            $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        return $out;
    }
}
```

Ghi chú về `version`: payload gửi `version => 0`. Nếu KiotViet từ chối vì `version` sai, ngoại lệ rơi vào `on_api_error` và đơn được đánh `failed` kèm lý do — đúng loại 2 trong thiết kế. Nếu kiểm thử thật cho thấy KiotViet bắt buộc `version` tươi, thêm một lời gọi availability ngay trước `create_order()` và lấy `version` từ đó; đừng đoán trước khi có bằng chứng.

- [ ] **Step 2: Kiểm tra cấu trúc**

Run: `python bin/check-structure.py`
Expected: `Van de : 0`

- [ ] **Step 3: Commit**

```bash
git add includes/domain/class-hotel-booking-site-booking-service.php
git commit -m "feat(domain): luồng đặt phòng ghi database trước, đẩy KiotViet sau"
```

---

### Task 10: REST POST /site-bookings

**Files:**
- Create: `includes/rest/class-hotel-booking-site-booking-controller.php`
- Modify: `includes/class-hotel-booking-plugin.php` (thêm vào `controllers()`)

**Interfaces:**
- Consumes: `Hotel_Booking_Rest_Controller`, `Hotel_Booking_Site_Booking_Service` (Task 9), `Hotel_Booking_Site_Booking_Request` (Task 7), `Hotel_Booking_Site_Booking_Repository` (Task 8)
- Produces: route `POST /hotel-booking/v1/site-bookings`

- [ ] **Step 1: Viết controller**

Tạo `includes/rest/class-hotel-booking-site-booking-controller.php`:

```php
<?php
/**
 * Route đặt phòng từ bảng lịch: POST /site-bookings.
 *
 * Chỉ parse/validate rồi gọi domain. Idempotency-Key đọc từ header; thiếu thì suy ra từ
 * nội dung yêu cầu để một cú bấm đúp không tạo hai đơn.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Site_Booking_Controller extends Hotel_Booking_Rest_Controller {
    private const RATE_LIMIT = 10;
    private const RATE_WINDOW = 60;

    public function __construct(private readonly Hotel_Booking_Site_Booking_Service $service) {}

    public static function create(): self {
        return new self(Hotel_Booking_Site_Booking_Service::create());
    }

    public function register_routes(): void {
        register_rest_route(self::REST_NAMESPACE, '/site-bookings', [
            'methods' => WP_REST_Server::CREATABLE,
            'permission_callback' => '__return_true',
            'callback' => [$this, 'book'],
        ]);
    }

    public function book(WP_REST_Request $request): WP_REST_Response {
        return $this->handle(function () use ($request): WP_REST_Response {
            if ($limited = $this->rate_limit('site-booking', self::RATE_LIMIT, self::RATE_WINDOW)) {
                return $limited;
            }

            $body = $request->get_json_params();
            if (!is_array($body)) {
                $body = $request->get_body_params();
            }
            $dto = Hotel_Booking_Site_Booking_Request::from_array(is_array($body) ? $body : []);

            $result = $this->service->book($dto, $this->idempotency_key($request, $dto));

            // 202 cho đơn chưa xác định kết quả: đã ghi nhận nhưng chưa xác nhận xong.
            $status = $result['status'] === Hotel_Booking_Site_Booking_Repository::STATUS_CONFIRMED ? 201 : 202;
            return $this->ok($result, $status);
        });
    }

    private function idempotency_key(WP_REST_Request $request, Hotel_Booking_Site_Booking_Request $dto): string {
        $header = trim((string) $request->get_header('Idempotency-Key'));
        if ($header !== '') {
            return substr((string) preg_replace('/[^A-Za-z0-9_.:-]/', '', $header), 0, 64);
        }
        // Không có header thì suy ra từ nội dung: cùng khách, cùng phòng, cùng ca, cùng ngày.
        return substr(hash('sha256', (string) wp_json_encode([
            $dto->roomId,
            $dto->date,
            $dto->slotIds,
            $dto->phone,
        ])), 0, 64);
    }
}
```

- [ ] **Step 2: Đăng ký route**

Trong `includes/class-hotel-booking-plugin.php`, thêm vào mảng của `controllers()` ngay sau `Hotel_Booking_Booking_Controller::create(),`:

```php
            Hotel_Booking_Site_Booking_Controller::create(),
```

- [ ] **Step 3: Kiểm tra cấu trúc**

Run: `python bin/check-structure.py`
Expected: `Van de : 0`

- [ ] **Step 4: Xác minh route bằng tay**

Lấy id thật:

```sql
SELECT r.id AS roomId, s.id AS slotId, s.sortOrder
  FROM wp_hotel_site_rooms r JOIN wp_hotel_site_slots s ON s.roomId = r.id
 WHERE r.slug = 'xanh' ORDER BY s.sortOrder;
```

Rồi gọi, thay `<domain>` và các id:

```bash
curl -s -o - -w "\n%{http_code}\n" -X POST "https://<domain>/wp-json/hotel-booking/v1/site-bookings" \
  -H "Content-Type: application/json" \
  -H "Idempotency-Key: test-001" \
  -d '{"roomId":1,"date":"2026-12-01","slotIds":[1,2],"customerName":"Kiem thu","phone":"0901234567","adultQuantity":2}'
```

Expected: 201 hoặc 202 kèm `data.code`, `data.total` bằng `360000.0000`. Gửi lại **đúng lệnh đó** phải trả cùng `uuid`, không tạo đơn thứ hai. Đổi `Idempotency-Key: test-002` rồi gửi lại phải trả 409 kèm `error.conflicts` liệt kê hai ô đã mất.

Dọn sau khi kiểm thử:

```sql
DELETE FROM wp_hotel_site_booking_slots
 WHERE bookingUuid IN (SELECT uuid FROM wp_hotel_site_bookings WHERE customerName = 'Kiem thu');
DELETE FROM wp_hotel_site_bookings WHERE customerName = 'Kiem thu';
```

- [ ] **Step 5: Commit**

```bash
git add includes/rest/class-hotel-booking-site-booking-controller.php includes/class-hotel-booking-plugin.php
git commit -m "feat(rest): route POST /site-bookings có idempotency"
```

---

### Task 11: Panel thông tin khách và gửi đơn

**Files:**
- Create: `public/js/booking-grid-guest.js`
- Modify: `public/class-hotel-booking-grid-shortcode.php` (handle mới, chuỗi dịch)
- Modify: `public/js/booking-grid.js` (mở panel, gửi đơn)
- Modify: `public/css/booking-grid.css`

**Interfaces:**
- Consumes: `window.HotelBookingGrid.text`, `window.HotelBookingGrid.util`
- Produces: `window.HotelBookingGrid.createGuestPanel(options): { open, close, setBusy, setError }` — `options` gồm `root` (phần tử cha) và `onSubmit(values)` với `values` là `{customerName, phone, email, adultQuantity, childQuantity, note}`

- [ ] **Step 1: Viết panel**

Tạo `public/js/booking-grid-guest.js`:

```js
/**
 * Panel nhập thông tin khách, hiện ngay dưới bảng lịch.
 *
 * Trước đây nút "Đặt phòng" chỉ phát CustomEvent rồi chuyển hướng ctaUrl, nghĩa là bảng
 * không tự đặt được phòng. Panel này khép kín luồng đó mà vẫn giữ nguyên CustomEvent để
 * theme nào muốn tự làm luồng riêng vẫn chặn được.
 */
(function (ns) {
    'use strict';

    var text = ns.text || {};

    function field(form, name, label, type, required) {
        var wrap = document.createElement('label');
        wrap.className = 'hb-grid-guest__field';

        var caption = document.createElement('span');
        caption.className = 'hb-grid-guest__label';
        caption.textContent = label;
        wrap.appendChild(caption);

        var input = document.createElement('input');
        input.type = type;
        input.name = name;
        input.className = 'hb-grid-guest__input';
        if (required) {
            input.required = true;
        }
        if (type === 'number') {
            input.min = name === 'adultQuantity' ? '1' : '0';
            input.value = name === 'adultQuantity' ? '1' : '0';
        }
        wrap.appendChild(input);
        form.appendChild(wrap);
        return input;
    }

    ns.createGuestPanel = function (options) {
        var panel = document.createElement('section');
        panel.className = 'hb-grid-guest';
        panel.hidden = true;

        var title = document.createElement('h3');
        title.className = 'hb-grid-guest__title';
        title.textContent = text.guestTitle || '';
        panel.appendChild(title);

        var form = document.createElement('form');
        form.className = 'hb-grid-guest__form';
        form.noValidate = true;
        panel.appendChild(form);

        var inputs = {
            customerName: field(form, 'customerName', text.guestName || '', 'text', true),
            phone: field(form, 'phone', text.guestPhone || '', 'tel', true),
            email: field(form, 'email', text.guestEmail || '', 'email', false),
            adultQuantity: field(form, 'adultQuantity', text.guestAdults || '', 'number', true),
            childQuantity: field(form, 'childQuantity', text.guestChildren || '', 'number', false)
        };

        var noteWrap = document.createElement('label');
        noteWrap.className = 'hb-grid-guest__field hb-grid-guest__field--wide';
        var noteCaption = document.createElement('span');
        noteCaption.className = 'hb-grid-guest__label';
        noteCaption.textContent = text.guestNote || '';
        noteWrap.appendChild(noteCaption);
        var note = document.createElement('textarea');
        note.name = 'note';
        note.rows = 2;
        note.className = 'hb-grid-guest__input';
        noteWrap.appendChild(note);
        form.appendChild(noteWrap);

        var error = document.createElement('p');
        error.className = 'hb-grid-guest__error';
        error.setAttribute('role', 'alert');
        error.hidden = true;
        panel.appendChild(error);

        var actions = document.createElement('div');
        actions.className = 'hb-grid-guest__actions';
        var submit = document.createElement('button');
        submit.type = 'submit';
        submit.className = 'hb-grid-guest__submit';
        submit.textContent = text.guestSubmit || '';
        actions.appendChild(submit);
        var cancel = document.createElement('button');
        cancel.type = 'button';
        cancel.className = 'hb-grid-guest__cancel';
        cancel.textContent = text.guestCancel || '';
        actions.appendChild(cancel);
        form.appendChild(actions);

        options.root.appendChild(panel);

        function values() {
            return {
                customerName: inputs.customerName.value.trim(),
                phone: inputs.phone.value.trim(),
                email: inputs.email.value.trim(),
                adultQuantity: Number(inputs.adultQuantity.value) || 0,
                childQuantity: Number(inputs.childQuantity.value) || 0,
                note: note.value.trim()
            };
        }

        function setError(message) {
            error.textContent = message || '';
            error.hidden = !message;
        }

        function setBusy(busy) {
            submit.disabled = !!busy;
            panel.classList.toggle('is-busy', !!busy);
        }

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            var data = values();
            if (!data.customerName || !data.phone) {
                setError(text.guestRequired || '');
                return;
            }
            setError('');
            options.onSubmit(data);
        });

        cancel.addEventListener('click', function () {
            panel.hidden = true;
        });

        return {
            open: function () {
                setError('');
                panel.hidden = false;
                inputs.customerName.focus();
            },
            close: function () {
                panel.hidden = true;
            },
            setBusy: setBusy,
            setError: setError
        };
    };
})(window.HotelBookingGrid = window.HotelBookingGrid || {});
```

- [ ] **Step 2: Đăng ký script và chuỗi dịch**

Trong `public/class-hotel-booking-grid-shortcode.php`, thêm hằng ngay dưới `HANDLE_COMPONENTS`:

```php
    private const HANDLE_GUEST = 'hotel-booking-grid-guest';
```

Thêm khối đăng ký ngay sau khối `wp_register_script(self::HANDLE_COMPONENTS, ...)`:

```php
        wp_register_script(
            self::HANDLE_GUEST,
            plugins_url('public/js/booking-grid-guest.js', HOTEL_BOOKING_FILE),
            [self::HANDLE_STORE],
            HOTEL_BOOKING_VERSION,
            true
        );
```

Sửa mảng phụ thuộc của `self::HANDLE` từ `[self::HANDLE_COMPONENTS]` thành `[self::HANDLE_COMPONENTS, self::HANDLE_GUEST]`.

Thêm vào `strings()`:

```php
            'guestTitle' => __('Thông tin người đặt', 'homestay-plugin'),
            'guestName' => __('Họ và tên', 'homestay-plugin'),
            'guestPhone' => __('Số điện thoại', 'homestay-plugin'),
            'guestEmail' => __('Email (không bắt buộc)', 'homestay-plugin'),
            'guestAdults' => __('Người lớn', 'homestay-plugin'),
            'guestChildren' => __('Trẻ em', 'homestay-plugin'),
            'guestNote' => __('Ghi chú', 'homestay-plugin'),
            'guestSubmit' => __('Xác nhận đặt phòng', 'homestay-plugin'),
            'guestCancel' => __('Huỷ', 'homestay-plugin'),
            'guestRequired' => __('Vui lòng nhập họ tên và số điện thoại.', 'homestay-plugin'),
            'bookingSuccess' => __('Đặt phòng thành công. Mã đơn của bạn là {code}.', 'homestay-plugin'),
            'bookingPending' => __('Đơn đang chờ xác nhận. Mã đơn của bạn là {code}.', 'homestay-plugin'),
            'bookingConflict' => __('Một số khung giờ vừa được người khác đặt mất. Bảng đã được cập nhật.', 'homestay-plugin'),
```

- [ ] **Step 3: Nối panel vào nút đặt phòng**

Trong `public/js/booking-grid.js`, sau khi đã khởi tạo `store` và các thành phần, thêm:

```js
        var guest = ns.createGuestPanel({
            root: root,
            onSubmit: function (values) {
                submitBooking(values);
            }
        });

        function selectionPayload() {
            var keys = store.getSelection();
            if (!keys.length) {
                return null;
            }
            var first = keys[0].split('|');
            return {
                roomId: Number(first[0]),
                date: first[2],
                slotIds: keys.map(function (key) {
                    return Number(key.split('|')[1]);
                })
            };
        }

        function submitBooking(values) {
            var payload = selectionPayload();
            if (!payload) {
                return;
            }
            guest.setBusy(true);
            fetch((config.restUrl || '') + 'site-bookings', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': config.nonce || '',
                    'Idempotency-Key': payload.roomId + '-' + payload.date + '-'
                        + payload.slotIds.join('_') + '-' + values.phone
                },
                body: JSON.stringify({
                    roomId: payload.roomId,
                    date: payload.date,
                    slotIds: payload.slotIds,
                    customerName: values.customerName,
                    phone: values.phone,
                    email: values.email,
                    adultQuantity: values.adultQuantity,
                    childQuantity: values.childQuantity,
                    note: values.note
                })
            }).then(function (response) {
                return response.json().then(function (json) {
                    return { status: response.status, json: json };
                });
            }).then(function (result) {
                guest.setBusy(false);
                if (result.status === 409) {
                    guest.close();
                    announce(text.bookingConflict || '');
                    store.clearSelection();
                    reload(root, store, store.getBranchId());
                    return;
                }
                if (result.status >= 400) {
                    guest.setError((result.json && result.json.message) || text.networkError || '');
                    return;
                }
                var data = (result.json && result.json.data) || {};
                guest.close();
                store.clearSelection();
                announce(ns.util.format(
                    data.status === 'confirmed' ? text.bookingSuccess : text.bookingPending,
                    { code: data.code || '' }
                ));
                reload(root, store, store.getBranchId());
            }).catch(function () {
                guest.setBusy(false);
                guest.setError(text.networkError || '');
            });
        }
```

Rồi trong handler của nút đặt phòng, thay lệnh chuyển hướng `ctaUrl` bằng:

```js
            // Sự kiện vẫn phát trước, để theme chặn được nếu muốn luồng riêng.
            var event = new CustomEvent('hotel-booking-grid:book', {
                bubbles: true,
                cancelable: true,
                detail: {
                    branchId: store.getBranchId(),
                    selection: store.getSelection().map(function (key) {
                        var parts = key.split('|');
                        return store.resolveCell(parts[0], parts[1], parts[2]);
                    }),
                    totals: store.summary()
                }
            });
            if (!root.dispatchEvent(event)) {
                return;
            }
            guest.open();
```

- [ ] **Step 4: Thêm style cho panel**

Vào cuối `public/css/booking-grid.css`:

```css
/* Panel thông tin khách — dùng chung biến màu của bảng, không tự định nghĩa màu mới. */
.hb-grid-guest {
    margin-top: 16px;
    padding: 16px;
    border: 1px solid var(--hb-grid-border, #d7dbe0);
    border-radius: 8px;
}

.hb-grid-guest__form {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 12px;
}

.hb-grid-guest__field {
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.hb-grid-guest__field--wide {
    grid-column: 1 / -1;
}

.hb-grid-guest__input {
    width: 100%;
    padding: 8px;
    border: 1px solid var(--hb-grid-border, #d7dbe0);
    border-radius: 4px;
}

.hb-grid-guest__actions {
    grid-column: 1 / -1;
    display: flex;
    gap: 8px;
}

.hb-grid-guest__error[hidden] {
    display: none;
}

.hb-grid-guest.is-busy {
    opacity: 0.6;
    pointer-events: none;
}
```

- [ ] **Step 5: Kiểm tra cú pháp**

Run:
```
node --check public/js/booking-grid-guest.js
node --check public/js/booking-grid.js
python bin/check-structure.py
```
Expected: không lỗi.

- [ ] **Step 6: Kiểm tra bằng tay**

Trên trang có lưới: chọn hai ca liền kề, bấm "Đặt phòng" → panel hiện ra. Bỏ trống số điện thoại rồi bấm xác nhận → hiện lỗi, không gửi request. Điền đủ rồi xác nhận → panel đóng, đọc ra mã đơn, hai ô chuyển sang màu đã đặt sau khi bảng tải lại.

Mở hai tab, chọn cùng một ô ở cả hai, submit lần lượt: tab thứ hai phải đọc "Một số khung giờ vừa được người khác đặt mất" và bảng tự cập nhật.

- [ ] **Step 7: Commit**

```bash
git add public/js/booking-grid-guest.js public/js/booking-grid.js public/css/booking-grid.css public/class-hotel-booking-grid-shortcode.php
git commit -m "feat(grid): panel thông tin khách và gửi đơn từ bảng lịch"
```

---

### Task 12: Màn quản trị Cơ sở & Phòng

**Files:**
- Create: `admin/class-hotel-booking-catalog-page.php`
- Create: `admin/views/catalog-branches.php`
- Create: `admin/views/catalog-room.php`
- Create: `admin/views/catalog-combo.php`
- Modify: `admin/class-hotel-booking-admin.php` (hằng trang mới, submenu, `register()`)
- Modify: `assets/admin.css`

**Interfaces:**
- Consumes: `Hotel_Booking_Site_Catalog_Repository` (Task 3), `Hotel_Booking_Combo_Pricer` (Task 1), `Hotel_Booking_Schema::table()`, `Hotel_Booking_Money`, `Hotel_Booking_Admin::CAPABILITY`, `Hotel_Booking_Admin::url()`
- Produces: `Hotel_Booking_Admin::PAGE_CATALOG = 'hotel-booking-catalog'`, `Hotel_Booking_Catalog_Page::instance(): self`, `register(): void`, `render(): void`

- [ ] **Step 1: Viết trang quản trị**

Tạo `admin/class-hotel-booking-catalog-page.php`:

```php
<?php
/**
 * Màn quản trị danh mục: cơ sở, phòng, ca, giá, quy tắc combo.
 *
 * Khác với các màn hiện có (chỉ đọc mirror KiotViet), màn này GHI vào nhóm bảng
 * hotel_site_* — vì database mới là nguồn sự thật của danh mục.
 *
 * sortOrder của ca quyết định thế nào là "liền kề", nên nó được hiện rõ và sửa được;
 * đổi thứ tự là đổi luôn cách tính combo.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Catalog_Page {
    public const TAB_CATALOG = 'catalog';
    public const TAB_COMBO = 'combo';
    private const NONCE = 'hotel_booking_catalog';

    private static ?self $instance = null;

    public static function instance(): self {
        return self::$instance ??= new self();
    }

    public function register(): void {
        add_action('admin_post_hotel_booking_save_room', [$this, 'save_room']);
        add_action('admin_post_hotel_booking_save_slots', [$this, 'save_slots']);
        add_action('admin_post_hotel_booking_save_combo', [$this, 'save_combo']);
    }

    public function render(): void {
        if (!current_user_can(Hotel_Booking_Admin::CAPABILITY)) {
            return;
        }
        $repository = Hotel_Booking_Site_Catalog_Repository::make();
        $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : self::TAB_CATALOG;
        $roomId = isset($_GET['room']) ? absint(wp_unslash($_GET['room'])) : 0;

        $context = [
            'tab' => $tab,
            'nonce' => self::NONCE,
            'catalogUrl' => Hotel_Booking_Admin::url(Hotel_Booking_Admin::PAGE_CATALOG),
            'comboUrl' => Hotel_Booking_Admin::url(Hotel_Booking_Admin::PAGE_CATALOG, ['tab' => self::TAB_COMBO]),
            'actionUrl' => admin_url('admin-post.php'),
            'notice' => isset($_GET['saved']) ? __('Đã lưu.', 'homestay-plugin') : '',
        ];

        if ($tab === self::TAB_COMBO) {
            $context['rules'] = $repository->combo_rules();
            require HOTEL_BOOKING_DIR . 'admin/views/catalog-combo.php';
            return;
        }

        if ($roomId > 0) {
            $context['room'] = $repository->room($roomId);
            require HOTEL_BOOKING_DIR . 'admin/views/catalog-room.php';
            return;
        }

        $tree = [];
        foreach ($repository->branches() as $branch) {
            $tree[] = ['branch' => $branch, 'rooms' => $repository->rooms((int) $branch['id'])];
        }
        $context['tree'] = $tree;
        require HOTEL_BOOKING_DIR . 'admin/views/catalog-branches.php';
    }

    public function save_room(): void {
        $roomId = $this->guard('hotel_booking_save_room');
        global $wpdb;
        $table = Hotel_Booking_Schema::table('hotel_site_rooms');
        $wpdb->query($wpdb->prepare(
            "UPDATE `{$table}` SET name = %s, accentColor = %s, kiotvietRoomClassId = %d, sortOrder = %d, active = %d
             WHERE id = %d",
            sanitize_text_field(wp_unslash($_POST['name'] ?? '')),
            sanitize_text_field(wp_unslash($_POST['accentColor'] ?? '')),
            absint($_POST['kiotvietRoomClassId'] ?? 0),
            absint($_POST['sortOrder'] ?? 0),
            empty($_POST['active']) ? 0 : 1,
            $roomId
        ));
        $this->redirect(['room' => $roomId]);
    }

    public function save_slots(): void {
        $roomId = $this->guard('hotel_booking_save_slots');
        global $wpdb;
        $table = Hotel_Booking_Schema::table('hotel_site_slots');
        $slots = is_array($_POST['slots'] ?? null) ? wp_unslash($_POST['slots']) : [];
        $order = 0;

        foreach ($slots as $slotId => $slot) {
            $order++;
            $start = absint($slot['startMinute'] ?? 0);
            $end = absint($slot['endMinute'] ?? 0);
            try {
                $price = Hotel_Booking_Money::from(sanitize_text_field($slot['price'] ?? '0'))->to_decimal();
            } catch (InvalidArgumentException $error) {
                continue;
            }
            $wpdb->query($wpdb->prepare(
                "UPDATE `{$table}` SET label = %s, startMinute = %d, endMinute = %d, crossesMidnight = %d,
                 isOvernight = %d, price = %s, sortOrder = %d, active = %d WHERE id = %d AND roomId = %d",
                sanitize_text_field($slot['label'] ?? ''),
                $start,
                $end,
                $end <= $start ? 1 : 0,
                empty($slot['isOvernight']) ? 0 : 1,
                $price,
                $order,
                empty($slot['active']) ? 0 : 1,
                absint($slotId),
                $roomId
            ));
        }
        $this->redirect(['room' => $roomId]);
    }

    public function save_combo(): void {
        $this->guard('hotel_booking_save_combo');
        global $wpdb;
        $table = Hotel_Booking_Schema::table('hotel_site_combo_rules');
        $rules = is_array($_POST['rules'] ?? null) ? wp_unslash($_POST['rules']) : [];
        $allowed = [
            Hotel_Booking_Combo_Pricer::SCOPE_GLOBAL,
            Hotel_Booking_Combo_Pricer::SCOPE_BRANCH,
            Hotel_Booking_Combo_Pricer::SCOPE_ROOM,
        ];

        foreach ($rules as $rule) {
            $scope = sanitize_key($rule['scope'] ?? '');
            if (!in_array($scope, $allowed, true)) {
                continue;
            }
            $slotCount = absint($rule['slotCount'] ?? 0);
            if ($slotCount < 2 || $slotCount > 8) {
                continue;
            }
            try {
                $percent = Hotel_Booking_Money::from(sanitize_text_field($rule['discountPercent'] ?? '0'))->to_decimal();
            } catch (InvalidArgumentException $error) {
                continue;
            }
            $wpdb->query($wpdb->prepare(
                "INSERT INTO `{$table}` (scope, refId, slotCount, discountPercent) VALUES (%s, %d, %d, %s)
                 ON DUPLICATE KEY UPDATE discountPercent = VALUES(discountPercent)",
                $scope,
                $scope === Hotel_Booking_Combo_Pricer::SCOPE_GLOBAL ? 0 : absint($rule['refId'] ?? 0),
                $slotCount,
                $percent
            ));
        }
        $this->redirect(['tab' => self::TAB_COMBO]);
    }

    /** Kiểm tra quyền và nonce; trả về roomId nếu form có gửi. */
    private function guard(string $action): int {
        if (!current_user_can(Hotel_Booking_Admin::CAPABILITY)) {
            wp_die(esc_html__('Bạn không có quyền thực hiện thao tác này.', 'homestay-plugin'));
        }
        check_admin_referer($action, self::NONCE);
        return absint($_POST['roomId'] ?? 0);
    }

    /** @param array<string,mixed> $args */
    private function redirect(array $args): void {
        wp_safe_redirect(Hotel_Booking_Admin::url(
            Hotel_Booking_Admin::PAGE_CATALOG,
            array_merge($args, ['saved' => 1])
        ));
        exit;
    }
}
```

- [ ] **Step 2: Viết view danh sách cơ sở và phòng**

Tạo `admin/views/catalog-branches.php`:

```php
<?php
/**
 * Cây cơ sở và phòng.
 *
 * @var array<string,mixed> $context
 */
defined('ABSPATH') || exit;
?>
<div class="wrap hotel-booking-catalog">
    <h1><?php esc_html_e('Cơ sở & Phòng', 'homestay-plugin'); ?></h1>

    <h2 class="nav-tab-wrapper">
        <a href="<?php echo esc_url($context['catalogUrl']); ?>" class="nav-tab nav-tab-active"><?php esc_html_e('Danh mục', 'homestay-plugin'); ?></a>
        <a href="<?php echo esc_url($context['comboUrl']); ?>" class="nav-tab"><?php esc_html_e('Quy tắc combo', 'homestay-plugin'); ?></a>
    </h2>

    <?php if ($context['notice'] !== '') : ?>
        <div class="notice notice-success"><p><?php echo esc_html($context['notice']); ?></p></div>
    <?php endif; ?>

    <?php if ($context['tree'] === []) : ?>
        <p><?php esc_html_e('Chưa có cơ sở nào. Kích hoạt lại plugin để nạp dữ liệu khởi tạo.', 'homestay-plugin'); ?></p>
    <?php endif; ?>

    <?php foreach ($context['tree'] as $node) : ?>
        <h2><?php echo esc_html($node['branch']['name']); ?></h2>
        <table class="widefat striped">
            <thead>
                <tr>
                    <th><?php esc_html_e('Phòng', 'homestay-plugin'); ?></th>
                    <th><?php esc_html_e('Số khung giờ', 'homestay-plugin'); ?></th>
                    <th><?php esc_html_e('Mã hạng phòng KiotViet', 'homestay-plugin'); ?></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($node['rooms'] as $room) : ?>
                    <tr>
                        <td><strong><?php echo esc_html($room['name']); ?></strong></td>
                        <td><?php echo esc_html((string) count($room['slots'])); ?></td>
                        <td>
                            <?php if ($room['kiotvietRoomClassId'] > 0) : ?>
                                <?php echo esc_html((string) $room['kiotvietRoomClassId']); ?>
                            <?php else : ?>
                                <span class="hotel-booking-warning"><?php esc_html_e('Chưa map — phòng bị ẩn khỏi bảng đặt', 'homestay-plugin'); ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <a href="<?php echo esc_url(add_query_arg('room', $room['id'], $context['catalogUrl'])); ?>" class="button">
                                <?php esc_html_e('Sửa', 'homestay-plugin'); ?>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endforeach; ?>
</div>
```

- [ ] **Step 3: Viết view sửa phòng và ca**

Tạo `admin/views/catalog-room.php`:

```php
<?php
/**
 * Sửa một phòng và bảng ca của nó.
 *
 * @var array<string,mixed> $context
 */
defined('ABSPATH') || exit;

$room = $context['room'];
if (!is_array($room)) {
    echo '<div class="wrap"><p>' . esc_html__('Không tìm thấy phòng.', 'homestay-plugin') . '</p></div>';
    return;
}
$clock = static fn(int $minute): string => sprintf('%02d:%02d', intdiv($minute, 60) % 24, $minute % 60);
?>
<div class="wrap hotel-booking-catalog">
    <h1><?php echo esc_html($room['name']); ?></h1>
    <p><a href="<?php echo esc_url($context['catalogUrl']); ?>">&larr; <?php esc_html_e('Quay lại danh mục', 'homestay-plugin'); ?></a></p>

    <?php if ($context['notice'] !== '') : ?>
        <div class="notice notice-success"><p><?php echo esc_html($context['notice']); ?></p></div>
    <?php endif; ?>

    <form method="post" action="<?php echo esc_url($context['actionUrl']); ?>">
        <input type="hidden" name="action" value="hotel_booking_save_room">
        <input type="hidden" name="roomId" value="<?php echo esc_attr((string) $room['id']); ?>">
        <?php wp_nonce_field('hotel_booking_save_room', $context['nonce']); ?>

        <table class="form-table">
            <tr>
                <th><label for="hb-room-name"><?php esc_html_e('Tên phòng', 'homestay-plugin'); ?></label></th>
                <td><input id="hb-room-name" name="name" type="text" class="regular-text" value="<?php echo esc_attr($room['name']); ?>"></td>
            </tr>
            <tr>
                <th><label for="hb-room-accent"><?php esc_html_e('Màu nhận diện', 'homestay-plugin'); ?></label></th>
                <td><input id="hb-room-accent" name="accentColor" type="text" value="<?php echo esc_attr((string) $room['accentColor']); ?>"></td>
            </tr>
            <tr>
                <th><label for="hb-room-kv"><?php esc_html_e('Mã hạng phòng KiotViet', 'homestay-plugin'); ?></label></th>
                <td>
                    <input id="hb-room-kv" name="kiotvietRoomClassId" type="number" min="0" value="<?php echo esc_attr((string) $room['kiotvietRoomClassId']); ?>">
                    <p class="description"><?php esc_html_e('Để trống thì phòng không xuất hiện trên bảng đặt phòng — thà không bán còn hơn bán rồi không đẩy được đơn.', 'homestay-plugin'); ?></p>
                </td>
            </tr>
            <tr>
                <th><label for="hb-room-order"><?php esc_html_e('Thứ tự hiển thị', 'homestay-plugin'); ?></label></th>
                <td><input id="hb-room-order" name="sortOrder" type="number" value="<?php echo esc_attr((string) $room['sortOrder']); ?>"></td>
            </tr>
            <tr>
                <th><?php esc_html_e('Đang bán', 'homestay-plugin'); ?></th>
                <td><label><input name="active" type="checkbox" value="1" <?php checked((int) $room['active'], 1); ?>> <?php esc_html_e('Nhận đặt phòng', 'homestay-plugin'); ?></label></td>
            </tr>
        </table>
        <?php submit_button(__('Lưu phòng', 'homestay-plugin')); ?>
    </form>

    <h2><?php esc_html_e('Khung giờ', 'homestay-plugin'); ?></h2>
    <p class="description"><?php esc_html_e('Thứ tự các dòng dưới đây quyết định thế nào là "liền kề". Hai khung giờ chỉ được tính combo khi đứng cạnh nhau trong bảng này, bất kể giờ giấc.', 'homestay-plugin'); ?></p>

    <form method="post" action="<?php echo esc_url($context['actionUrl']); ?>">
        <input type="hidden" name="action" value="hotel_booking_save_slots">
        <input type="hidden" name="roomId" value="<?php echo esc_attr((string) $room['id']); ?>">
        <?php wp_nonce_field('hotel_booking_save_slots', $context['nonce']); ?>

        <table class="widefat striped">
            <thead>
                <tr>
                    <th><?php esc_html_e('Nhãn', 'homestay-plugin'); ?></th>
                    <th><?php esc_html_e('Bắt đầu (phút từ 00:00)', 'homestay-plugin'); ?></th>
                    <th><?php esc_html_e('Kết thúc (phút từ 00:00)', 'homestay-plugin'); ?></th>
                    <th><?php esc_html_e('Giá', 'homestay-plugin'); ?></th>
                    <th><?php esc_html_e('Qua đêm', 'homestay-plugin'); ?></th>
                    <th><?php esc_html_e('Đang bán', 'homestay-plugin'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($room['slots'] as $slot) : ?>
                    <?php $id = (string) $slot['id']; ?>
                    <tr>
                        <td><input name="slots[<?php echo esc_attr($id); ?>][label]" type="text" value="<?php echo esc_attr($slot['label']); ?>"></td>
                        <td>
                            <input name="slots[<?php echo esc_attr($id); ?>][startMinute]" type="number" min="0" max="1439" value="<?php echo esc_attr((string) $slot['startMinute']); ?>">
                            <code><?php echo esc_html($clock($slot['startMinute'])); ?></code>
                        </td>
                        <td>
                            <input name="slots[<?php echo esc_attr($id); ?>][endMinute]" type="number" min="0" max="1439" value="<?php echo esc_attr((string) $slot['endMinute']); ?>">
                            <code><?php echo esc_html($clock($slot['endMinute'])); ?></code>
                        </td>
                        <td><input name="slots[<?php echo esc_attr($id); ?>][price]" type="text" value="<?php echo esc_attr($slot['price']); ?>"></td>
                        <td><input name="slots[<?php echo esc_attr($id); ?>][isOvernight]" type="checkbox" value="1" <?php checked($slot['isOvernight'], 1); ?>></td>
                        <td><input name="slots[<?php echo esc_attr($id); ?>][active]" type="checkbox" value="1" checked></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php submit_button(__('Lưu khung giờ', 'homestay-plugin')); ?>
    </form>
</div>
```

- [ ] **Step 4: Viết view quy tắc combo**

Tạo `admin/views/catalog-combo.php`:

```php
<?php
/**
 * Quy tắc combo: mặc định toàn hệ thống và các override.
 *
 * @var array<string,mixed> $context
 */
defined('ABSPATH') || exit;
?>
<div class="wrap hotel-booking-catalog">
    <h1><?php esc_html_e('Cơ sở & Phòng', 'homestay-plugin'); ?></h1>

    <h2 class="nav-tab-wrapper">
        <a href="<?php echo esc_url($context['catalogUrl']); ?>" class="nav-tab"><?php esc_html_e('Danh mục', 'homestay-plugin'); ?></a>
        <a href="<?php echo esc_url($context['comboUrl']); ?>" class="nav-tab nav-tab-active"><?php esc_html_e('Quy tắc combo', 'homestay-plugin'); ?></a>
    </h2>

    <?php if ($context['notice'] !== '') : ?>
        <div class="notice notice-success"><p><?php echo esc_html($context['notice']); ?></p></div>
    <?php endif; ?>

    <p class="description">
        <?php esc_html_e('Tra theo tầng: tìm mức của phòng trước, hết mới xuống cơ sở, rồi mới tới mặc định. Trong mỗi tầng lấy dòng có số khung giờ lớn nhất mà không vượt quá số ca khách chọn.', 'homestay-plugin'); ?>
    </p>

    <table class="widefat striped">
        <thead>
            <tr>
                <th><?php esc_html_e('Phạm vi', 'homestay-plugin'); ?></th>
                <th><?php esc_html_e('Áp cho', 'homestay-plugin'); ?></th>
                <th><?php esc_html_e('Số khung giờ', 'homestay-plugin'); ?></th>
                <th><?php esc_html_e('Giảm (%)', 'homestay-plugin'); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($context['rules'] as $rule) : ?>
                <tr>
                    <td><?php echo esc_html($rule['scope']); ?></td>
                    <td><?php echo esc_html($rule['refId'] === 0 ? __('Toàn hệ thống', 'homestay-plugin') : '#' . $rule['refId']); ?></td>
                    <td><?php echo esc_html((string) $rule['slotCount']); ?></td>
                    <td><?php echo esc_html(rtrim(rtrim($rule['discountPercent'], '0'), '.')); ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <h2><?php esc_html_e('Thêm hoặc sửa một mức', 'homestay-plugin'); ?></h2>
    <form method="post" action="<?php echo esc_url($context['actionUrl']); ?>">
        <input type="hidden" name="action" value="hotel_booking_save_combo">
        <?php wp_nonce_field('hotel_booking_save_combo', $context['nonce']); ?>
        <table class="form-table">
            <tr>
                <th><label for="hb-combo-scope"><?php esc_html_e('Phạm vi', 'homestay-plugin'); ?></label></th>
                <td>
                    <select id="hb-combo-scope" name="rules[0][scope]">
                        <option value="global"><?php esc_html_e('Toàn hệ thống', 'homestay-plugin'); ?></option>
                        <option value="branch"><?php esc_html_e('Một cơ sở', 'homestay-plugin'); ?></option>
                        <option value="room"><?php esc_html_e('Một phòng', 'homestay-plugin'); ?></option>
                    </select>
                </td>
            </tr>
            <tr>
                <th><label for="hb-combo-ref"><?php esc_html_e('Mã cơ sở hoặc phòng', 'homestay-plugin'); ?></label></th>
                <td>
                    <input id="hb-combo-ref" name="rules[0][refId]" type="number" min="0" value="0">
                    <p class="description"><?php esc_html_e('Bỏ qua khi chọn phạm vi toàn hệ thống.', 'homestay-plugin'); ?></p>
                </td>
            </tr>
            <tr>
                <th><label for="hb-combo-count"><?php esc_html_e('Số khung giờ liền kề', 'homestay-plugin'); ?></label></th>
                <td><input id="hb-combo-count" name="rules[0][slotCount]" type="number" min="2" max="8" value="2"></td>
            </tr>
            <tr>
                <th><label for="hb-combo-percent"><?php esc_html_e('Phần trăm giảm', 'homestay-plugin'); ?></label></th>
                <td><input id="hb-combo-percent" name="rules[0][discountPercent]" type="text" value="25"></td>
            </tr>
        </table>
        <?php submit_button(__('Lưu quy tắc', 'homestay-plugin')); ?>
    </form>
</div>
```

- [ ] **Step 5: Thêm submenu**

Trong `admin/class-hotel-booking-admin.php`, thêm hằng ngay sau `PAGE_OPERATIONS`:

```php
    public const PAGE_CATALOG = 'hotel-booking-catalog';
```

Thêm vào `register()` sau `Hotel_Booking_Operations_Page::instance()->register();`:

```php
        Hotel_Booking_Catalog_Page::instance()->register();
```

Thêm vào `menu()`, giữa submenu "Vận hành" và "Cấu hình":

```php
        add_submenu_page(
            self::PAGE,
            __('Cơ sở & Phòng', 'homestay-plugin'),
            __('Cơ sở & Phòng', 'homestay-plugin'),
            self::CAPABILITY,
            self::PAGE_CATALOG,
            [Hotel_Booking_Catalog_Page::instance(), 'render']
        );
```

Thêm vào cuối `assets/admin.css`:

```css
.hotel-booking-warning {
    color: #b32d2e;
    font-weight: 600;
}

.hotel-booking-catalog code {
    margin-left: 6px;
    opacity: 0.7;
}
```

- [ ] **Step 6: Kiểm tra tĩnh**

Run:
```
python bin/check-structure.py
python bin/check-templates.py
```
Expected: `Van de : 0` ở cả hai.

- [ ] **Step 7: Kiểm tra bằng tay**

Vào **Homestay → Cơ sở & Phòng**: thấy sáu cơ sở, chín phòng, phòng chưa map hiện cảnh báo đỏ. Bấm Sửa một phòng, đổi giá một ca rồi lưu → giá mới hiện trên lưới ở trang công khai. Sang tab Quy tắc combo, thêm một mức rồi lưu → mức mới xuất hiện trong bảng.

- [ ] **Step 8: Commit**

```bash
git add admin/class-hotel-booking-catalog-page.php admin/views/catalog-branches.php admin/views/catalog-room.php admin/views/catalog-combo.php admin/class-hotel-booking-admin.php assets/admin.css
git commit -m "feat(admin): màn quản trị cơ sở, phòng, khung giờ và quy tắc combo"
```

---

### Task 13: Danh sách đơn website trong màn Đặt phòng

**Files:**
- Modify: `admin/class-hotel-booking-bookings-page.php`
- Modify: `admin/views/bookings-list.php`

**Interfaces:**
- Consumes: `Hotel_Booking_Site_Booking_Repository::recent()` và các hằng `STATUS_*` (Task 8), `Hotel_Booking_Admin::url()`

- [ ] **Step 1: Nạp đơn website vào context của trang**

Trong `admin/class-hotel-booking-bookings-page.php`, tìm nơi dựng mảng `$context` trước lệnh `require ... bookings-list.php` và thêm:

```php
        $siteStatus = isset($_GET['siteStatus']) ? sanitize_key(wp_unslash($_GET['siteStatus'])) : '';
        $context['siteStatus'] = $siteStatus;
        $context['siteBookings'] = Hotel_Booking_Site_Booking_Repository::make()->recent([
            'status' => $siteStatus,
            'limit' => 50,
        ]);
        $context['siteStatuses'] = [
            '' => __('Tất cả', 'homestay-plugin'),
            Hotel_Booking_Site_Booking_Repository::STATUS_CONFIRMED => __('Đã xác nhận', 'homestay-plugin'),
            Hotel_Booking_Site_Booking_Repository::STATUS_UNKNOWN => __('Chờ đối soát', 'homestay-plugin'),
            Hotel_Booking_Site_Booking_Repository::STATUS_FAILED => __('Hỏng', 'homestay-plugin'),
            Hotel_Booking_Site_Booking_Repository::STATUS_PENDING => __('Đang xử lý', 'homestay-plugin'),
        ];
        $context['bookingsUrl'] = Hotel_Booking_Admin::url(Hotel_Booking_Admin::PAGE);
```

- [ ] **Step 2: Thêm bảng đơn website vào view**

Thêm vào `admin/views/bookings-list.php`, ngay trước thẻ đóng `</div>` của `.wrap`:

```php
    <h2><?php esc_html_e('Đơn đặt từ website', 'homestay-plugin'); ?></h2>
    <p class="description">
        <?php esc_html_e('Đơn "Chờ đối soát" là đơn đã giữ chỗ nhưng chưa rõ KiotViet có nhận hay không — giữ nguyên chỗ cho tới khi xác minh xong, đừng xoá thủ công.', 'homestay-plugin'); ?>
    </p>

    <ul class="subsubsub">
        <?php foreach ($context['siteStatuses'] as $key => $label) : ?>
            <li>
                <a href="<?php echo esc_url(add_query_arg('siteStatus', $key, $context['bookingsUrl'])); ?>"
                   class="<?php echo $context['siteStatus'] === $key ? 'current' : ''; ?>">
                    <?php echo esc_html($label); ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>

    <table class="widefat striped">
        <thead>
            <tr>
                <th><?php esc_html_e('Mã đơn', 'homestay-plugin'); ?></th>
                <th><?php esc_html_e('Khách', 'homestay-plugin'); ?></th>
                <th><?php esc_html_e('Nhận phòng', 'homestay-plugin'); ?></th>
                <th><?php esc_html_e('Tổng tiền', 'homestay-plugin'); ?></th>
                <th><?php esc_html_e('Trạng thái', 'homestay-plugin'); ?></th>
                <th><?php esc_html_e('Lỗi đồng bộ', 'homestay-plugin'); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php if ($context['siteBookings'] === []) : ?>
                <tr><td colspan="6"><?php esc_html_e('Chưa có đơn nào.', 'homestay-plugin'); ?></td></tr>
            <?php endif; ?>
            <?php foreach ($context['siteBookings'] as $booking) : ?>
                <tr>
                    <td><code><?php echo esc_html((string) $booking['code']); ?></code></td>
                    <td>
                        <?php echo esc_html((string) $booking['customerName']); ?><br>
                        <small><?php echo esc_html((string) $booking['phone']); ?></small>
                    </td>
                    <td><?php echo esc_html((string) $booking['checkInTime']); ?></td>
                    <td><?php echo esc_html((string) $booking['total']); ?></td>
                    <td><?php echo esc_html($context['siteStatuses'][$booking['status']] ?? (string) $booking['status']); ?></td>
                    <td>
                        <?php if ((string) $booking['syncError'] !== '') : ?>
                            <span class="hotel-booking-warning"><?php echo esc_html((string) $booking['syncError']); ?></span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
```

- [ ] **Step 3: Kiểm tra tĩnh**

Run:
```
python bin/check-structure.py
python bin/check-templates.py
```
Expected: `Van de : 0`

- [ ] **Step 4: Kiểm tra bằng tay**

Vào **Homestay → Đặt phòng**: bảng "Đơn đặt từ website" hiện đơn đã tạo ở Task 11. Bấm bộ lọc "Hỏng" và "Chờ đối soát" → danh sách đổi theo.

- [ ] **Step 5: Commit**

```bash
git add admin/class-hotel-booking-bookings-page.php admin/views/bookings-list.php
git commit -m "feat(admin): danh sách đơn website kèm trạng thái đồng bộ và bộ lọc"
```

---

### Task 14: Cập nhật tài liệu

**Files:**
- Modify: `docs/booking-grid.md`
- Modify: `db.md` (mục 21)

- [ ] **Step 1: Sửa docs/booking-grid.md**

Thay đoạn ở dòng 27-29 bằng:

```markdown
Nguồn dữ liệu mặc định là `Hotel_Booking_Site_Catalog`: nó đọc nhóm bảng `hotel_site_*`
và đổ vào bốn filter bên dưới. Cơ sở, phòng, khung giờ và giá được quản lý ở
**Homestay → Cơ sở & Phòng**. Phòng chưa điền mã hạng phòng KiotViet sẽ không xuất hiện
trên bảng.

Muốn xem bố cục bằng dữ liệu sinh tự động thì dùng `preview="1"`; đó là dữ liệu thuật
toán, không phải dữ liệu thật, và nó chèn lên nguồn mặc định.
```

Thêm vào khối kiến trúc, sau dòng `Hotel_Booking_Grid_Preview_Source`:

```
Hotel_Booking_Site_Catalog         domain/    nguồn mặc định, đọc nhóm bảng hotel_site_*
Hotel_Booking_Combo_Pricer         domain/    tính giá theo dải khung giờ liền kề
Hotel_Booking_Site_Booking_Service domain/    ghi database trước, đẩy KiotViet sau
```

Thêm vào bảng tệp trình duyệt:

```markdown
| `public/js/booking-grid-guest.js` | panel thông tin khách và gửi đơn |
```

Thêm một mục mới ngay trước phần "Cuộn, sticky, responsive":

```markdown
## Ràng buộc chọn ô

Một lượt đặt là **một phòng, một ngày, các khung giờ liền kề**. Đặt hai phòng thì làm
hai lượt.

"Liền kề" là thứ tự khung giờ liên tiếp trong danh sách của phòng, không phải giờ sát
nhau: mọi phòng đều chừa ít nhất một tiếng dọn phòng giữa hai ca.

- Bấm ô ở phòng khác hoặc ngày khác thì lựa chọn cũ bị xoá và bắt đầu lại từ ô đó.
- Bỏ chọn chỉ được ở hai đầu dải; bỏ ô giữa sẽ làm đứt dải nên bị từ chối.

Ràng buộc này bảo đảm mỗi đơn ánh xạ đúng một đơn KiotViet. Cho phép chọn các ca rời rạc
rồi gộp thành một đơn trải dài qua khoảng trống sẽ khiến KiotViet khoá cả ca ở giữa trong
khi bảng vẫn hiện ca đó còn trống.
```

- [ ] **Step 2: Sửa db.md mục 21**

Thêm vào cuối mục 21:

```markdown
**Ngoại lệ đã được duyệt (2026-08-27):** nhóm bảng `hotel_site_*` không thuộc phạm vi
điều cấm trên. Điều cấm nhắm vào việc bịa bảng cho các thực thể KiotViet mà tài liệu
không công bố. Nhóm `hotel_site_*` là dữ liệu **của website** — danh mục do chủ nhà tự
nhập và đơn đặt phát sinh trên web — và website mới là nguồn sự thật của chúng. KiotViet
chỉ nhận đơn, không cung cấp dữ liệu này.

Sáu bảng: `hotel_site_branches`, `hotel_site_rooms`, `hotel_site_slots`,
`hotel_site_combo_rules`, `hotel_site_bookings`, `hotel_site_booking_slots`.
Thiết kế đầy đủ: `docs/superpowers/specs/2026-08-27-database-nguon-su-that-design.md`.
```

- [ ] **Step 3: Chạy toàn bộ kiểm tra**

Run:
```
composer test
python bin/check-structure.py
python bin/check-templates.py
python bin/check-strings.py
node --check public/js/booking-grid-store.js
node --check public/js/booking-grid-components.js
node --check public/js/booking-grid.js
node --check public/js/booking-grid-guest.js
```
Expected: tất cả xanh. Nếu môi trường không có PHP thì bỏ `composer test` và ghi rõ trong commit là chưa chạy được.

- [ ] **Step 4: Commit**

```bash
git add docs/booking-grid.md db.md
git commit -m "docs: cập nhật nguồn dữ liệu lưới và ngoại lệ bảng hotel_site_*"
```

---

## Danh sách kiểm bằng tay cuối cùng

Cơ chế chống đặt trùng nằm trong `includes/repository`, vốn bị loại khỏi coverage PHPUnit vì cần WordPress thật. Kiểm bằng tay là bắt buộc trước khi đưa lên môi trường thật.

- [ ] Mở hai tab trình duyệt trên cùng một trang có lưới.
- [ ] Ở cả hai tab, chọn **cùng một ô** của cùng một phòng, cùng một ngày.
- [ ] Điền thông tin khách ở cả hai tab, **số điện thoại khác nhau** (để hai đơn có Idempotency-Key khác nhau).
- [ ] Bấm xác nhận ở tab 1, đợi thành công.
- [ ] Bấm xác nhận ở tab 2.
- [ ] Kỳ vọng: tab 2 nhận HTTP 409, đọc "Một số khung giờ vừa được người khác đặt mất", bảng tự tải lại và ô đó chuyển sang màu đã đặt.
- [ ] `SELECT COUNT(*) FROM wp_hotel_site_booking_slots WHERE roomId = ? AND slotId = ? AND slotDate = ?` phải bằng đúng 1.
- [ ] `SELECT code, status FROM wp_hotel_site_bookings ORDER BY createdAt DESC LIMIT 5` — chỉ có một đơn cho ô đó; đơn của tab 2 không tồn tại.
