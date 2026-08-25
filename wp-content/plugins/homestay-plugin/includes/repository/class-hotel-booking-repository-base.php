<?php
/**
 * Nền chung cho repository.
 *
 * Quy ước bắt buộc:
 * - Tên bảng/column là hằng số trong code, KHÔNG bao giờ lấy từ input người dùng.
 * - Mọi giá trị đi qua $wpdb->prepare() (db.md yêu cầu, document.md Task 1).
 * - Tiền ghi bằng %s với chuỗi DECIMAL, tuyệt đối không dùng %f (tránh lệch float).
 * - Upsert dùng INSERT ... ON DUPLICATE KEY UPDATE, KHÔNG dùng $wpdb->replace() vì
 *   replace là DELETE + INSERT nên sẽ xoá mất các cột không có trong payload.
 */
defined('ABSPATH') || exit;

abstract class Hotel_Booking_Repository_Base {
    public function __construct(protected wpdb $db) {}

    public static function make(): static {
        global $wpdb;
        return new static($wpdb);
    }

    protected function table(string $suffix): string {
        return $this->db->prefix . $suffix;
    }

    /**
     * @param array<string,mixed> $row column => giá trị
     * @param string[] $intColumns column dùng %d
     * @param string[] $keepOnDuplicate column KHÔNG ghi đè khi bản ghi đã tồn tại
     */
    protected function upsert(string $table, array $row, array $intColumns = [], array $keepOnDuplicate = []): bool {
        if ($row === []) {
            return false;
        }
        $columns = array_keys($row);
        $placeholders = [];
        $values = [];
        foreach ($row as $column => $value) {
            if ($value === null) {
                $placeholders[] = 'NULL';
                continue;
            }
            $placeholders[] = in_array($column, $intColumns, true) ? '%d' : '%s';
            $values[] = in_array($column, $intColumns, true) ? (int) $value : (string) $value;
        }
        $updates = [];
        foreach ($columns as $column) {
            if (!in_array($column, $keepOnDuplicate, true)) {
                $updates[] = "`{$column}` = VALUES(`{$column}`)";
            }
        }
        $sql = "INSERT INTO `{$table}` (`" . implode('`,`', $columns) . '`) VALUES (' . implode(',', $placeholders) . ')';
        if ($updates !== []) {
            $sql .= ' ON DUPLICATE KEY UPDATE ' . implode(', ', $updates);
        }
        $prepared = $values === [] ? $sql : $this->db->prepare($sql, ...$values);
        return $this->db->query($prepared) !== false;
    }

    /** Ép giá trị về int hoặc null, không biến null thành 0. */
    protected static function int_or_null(mixed $value): ?int {
        return is_numeric($value) ? (int) $value : null;
    }

    /** Ép giá trị về chuỗi DECIMAL hoặc null. */
    protected static function money_or_null(mixed $value): ?string {
        if (!is_numeric($value)) {
            return null;
        }
        try {
            return Hotel_Booking_Money::from($value)->to_decimal();
        } catch (InvalidArgumentException $error) {
            return null;
        }
    }

    protected static function bool_or_null(mixed $value): ?int {
        if ($value === null || $value === '') {
            return null;
        }
        $parsed = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        return $parsed === null ? null : ($parsed ? 1 : 0);
    }

    protected static function text_or_null(mixed $value): ?string {
        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }
}
