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

    public function test_lam_tron_nua_len_dung_ranh_gioi_giua_phan_tram(): void {
        // Với giá tròn nghìn và phần trăm tròn số như bảng giá thật, product % divisor luôn
        // bằng 0 nên nhánh làm tròn nửa lên trong apply_percent() không bao giờ được chạy tới.
        // Ép base về đúng 1 đơn vị nhỏ nhất (0.0001) bằng một ca giá '0.0001' và một ca giá '0'
        // để đẩy product/divisor rơi đúng vào ranh giới 50%, từ đó bắt được cả hai phía.
        $lines = [
            ['roomId' => 1, 'branchId' => 1, 'slotId' => 101, 'slotDate' => '2026-09-01', 'sortOrder' => 1, 'price' => '0.0001'],
            ['roomId' => 1, 'branchId' => 1, 'slotId' => 102, 'slotDate' => '2026-09-01', 'sortOrder' => 2, 'price' => '0'],
        ];

        // base = 1 đơn vị, rate = 50% -> product = 1 x 500000 = 500000 = divisor/2: làm tròn LÊN, discount ăn hết 1 đơn vị.
        $tronRanhGioi = Hotel_Booking_Combo_Pricer::price($lines, [
            ['scope' => 'global', 'refId' => 0, 'slotCount' => 2, 'discountPercent' => '50'],
        ]);
        self::assertSame('0.0000', $tronRanhGioi['total']);

        // base = 1 đơn vị, rate = 49.9999% -> product = 1 x 499999 = 499999 < divisor/2: làm tròn XUỐNG, discount = 0.
        $duoiRanhGioi = Hotel_Booking_Combo_Pricer::price($lines, [
            ['scope' => 'global', 'refId' => 0, 'slotCount' => 2, 'discountPercent' => '49.9999'],
        ]);
        self::assertSame('0.0001', $duoiRanhGioi['total']);
    }

    public function test_runs_sap_xep_lai_sortorder_truoc_khi_gom_dai(): void {
        // Dòng sortOrder=2 đứng trước dòng sortOrder=1 trong mảng đầu vào. Nếu runs() không
        // usort() lại theo sortOrder thì hai dòng này bị coi là không liền kề (gặp 2 rồi 1,
        // không phải 1 rồi 2) và tách thành hai dải riêng, giữ nguyên giá — lines() không bắt
        // được lỗi này vì helper luôn phát sortOrder tăng dần theo đúng thứ tự mảng.
        $lines = [
            ['roomId' => 1, 'branchId' => 1, 'slotId' => 102, 'slotDate' => '2026-09-01', 'sortOrder' => 2, 'price' => '240000'],
            ['roomId' => 1, 'branchId' => 1, 'slotId' => 101, 'slotDate' => '2026-09-01', 'sortOrder' => 1, 'price' => '240000'],
        ];

        $result = Hotel_Booking_Combo_Pricer::price($lines, self::rules());

        self::assertCount(1, $result['runs']);
        self::assertSame(2, $result['runs'][0]['count']);
        self::assertSame('25', $result['runs'][0]['percent']);
        self::assertSame('360000.0000', $result['runs'][0]['total']);
    }
}
