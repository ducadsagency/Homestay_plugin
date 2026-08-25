<?php
/**
 * Value object tiền tệ, lưu theo đơn vị nhỏ nhất (integer minor units).
 *
 * Lý do: cột DB là DECIMAL (db.md §17 cấm FLOAT), nhưng nếu tính toán trung gian bằng
 * float PHP thì cộng dồn nhiều dòng sẽ lệch số. Toàn bộ phép cộng/nhân tiền trong plugin
 * phải đi qua class này.
 *
 * SCALE = 4 khớp đúng DECIMAL(19,4) nên chuyển đổi hai chiều không mất dữ liệu.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Money {
    public const SCALE = 4;
    private const FACTOR = 10000;

    private function __construct(private readonly int $units) {}

    public static function zero(): self {
        return new self(0);
    }

    public static function from_units(int $units): self {
        return new self($units);
    }

    /** @param mixed $value int|float|string số hợp lệ. */
    public static function from(mixed $value): self {
        if ($value instanceof self) {
            return $value;
        }
        if (is_int($value)) {
            return new self($value * self::FACTOR);
        }
        if (is_bool($value) || $value === null) {
            throw new InvalidArgumentException('Giá trị tiền không hợp lệ.');
        }
        $text = is_float($value)
            ? number_format($value, self::SCALE, '.', '')
            : trim((string) $value);
        if (!preg_match('/^(-?)(\d+)(?:\.(\d+))?$/', $text, $match)) {
            throw new InvalidArgumentException('Giá trị tiền không hợp lệ.');
        }
        $sign = $match[1] === '-' ? -1 : 1;
        $fraction = $match[3] ?? '';
        // Làm tròn nửa lên nếu client/KiotViet gửi nhiều hơn 4 chữ số thập phân.
        $rounded = strlen($fraction) > self::SCALE && (int) $fraction[self::SCALE] >= 5;
        $fraction = str_pad(substr($fraction, 0, self::SCALE), self::SCALE, '0');
        $units = (int) $match[2] * self::FACTOR + (int) $fraction + ($rounded ? 1 : 0);
        return new self($sign * $units);
    }

    public function plus(self $other): self {
        return new self($this->units + $other->units);
    }

    public function minus(self $other): self {
        return new self($this->units - $other->units);
    }

    /** Nhân với số lượng nguyên — không dùng float nên không lệch số. */
    public function times(int $quantity): self {
        return new self($this->units * $quantity);
    }

    public function is_negative(): bool {
        return $this->units < 0;
    }

    public function is_zero(): bool {
        return $this->units === 0;
    }

    public function greater_than(self $other): bool {
        return $this->units > $other->units;
    }

    public function units(): int {
        return $this->units;
    }

    /** Chuỗi để ghi vào cột DECIMAL — luôn dùng dạng này, không dùng %f. */
    public function to_decimal(): string {
        $sign = $this->units < 0 ? '-' : '';
        $abs = abs($this->units);
        return $sign . intdiv($abs, self::FACTOR) . '.' . str_pad((string) ($abs % self::FACTOR), self::SCALE, '0', STR_PAD_LEFT);
    }

    /** Số cho JSON response. An toàn vì VND thực tế nằm rất xa giới hạn chính xác của float64. */
    public function to_number(): float {
        return (float) $this->to_decimal();
    }

    /**
     * Số tiền gửi sang KiotViet.
     *
     * Tài liệu mục 9.1 khai báo `roomClasses[].price` và `payment.amount` kiểu **long**
     * và ví dụ dùng chuỗi số nguyên `"20000"`. Gửi `500000.0000` có nguy cơ bị từ chối,
     * nên làm tròn nửa lên về đơn vị nguyên.
     */
    public function to_kiotviet_amount(): string {
        $sign = $this->units < 0 ? -1 : 1;
        $abs = abs($this->units);
        $whole = intdiv($abs, self::FACTOR);
        if ($abs % self::FACTOR >= self::FACTOR / 2) {
            $whole++;
        }
        return (string) ($sign * $whole);
    }
}
