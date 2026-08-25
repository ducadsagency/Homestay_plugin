<?php
/**
 * Migration theo kiến trúc db.md §23.
 *
 *   Plugin load -> đọc DB version đã cài -> so với version đích
 *   -> chạy phần còn thiếu -> CHỈ khi thành công mới update version.
 *
 * Ràng buộc: không mất dữ liệu, không DROP khi update, không chạy lại vô hạn,
 * không tạo duplicate column, không tạo dữ liệu demo (db.md §23, §24).
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Migrator {
    public const OPTION = 'hotel_booking_db_version';
    private const LOCK = 'hotel_booking_migration_lock';
    private const LOCK_TTL = 120;

    /**
     * Fixup dữ liệu theo từng version. dbDelta chạy riêng ở sync_schema() vì nó
     * vốn idempotent và cần chạy cho cả cài mới lẫn nâng cấp.
     *
     * @var array<string,string>
     */
    private const FIXUPS = [
        '1.1.0' => 'fixup_1_1_0',
    ];

    public static function installed_version(): string {
        $version = get_option(self::OPTION, '0.0.0');
        return is_string($version) && $version !== '' ? $version : '0.0.0';
    }

    public static function target_version(): string {
        return defined('HOTEL_BOOKING_DB_VERSION') ? (string) HOTEL_BOOKING_DB_VERSION : '0.0.0';
    }

    public static function needs_upgrade(): bool {
        return version_compare(self::installed_version(), self::target_version(), '<');
    }

    /** Gọi ở activate và ở plugins_loaded (deploy qua FTP/git pull không chạy activate). */
    public static function maybe_upgrade(): bool {
        return self::needs_upgrade() ? self::run() : true;
    }

    public static function run(): bool {
        if (get_transient(self::LOCK)) {
            return false;
        }
        set_transient(self::LOCK, 1, self::LOCK_TTL);
        try {
            if (!self::sync_schema()) {
                return false;
            }
            foreach (self::FIXUPS as $version => $method) {
                if (version_compare(self::installed_version(), $version, '>=')) {
                    continue;
                }
                if (self::{$method}() !== true) {
                    Hotel_Booking_Logger::error('Migration thất bại tại version ' . $version);
                    return false;
                }
                update_option(self::OPTION, $version, false);
            }
            update_option(self::OPTION, self::target_version(), false);
            return true;
        } finally {
            delete_transient(self::LOCK);
        }
    }

    /** Chạy dbDelta cho toàn bộ bảng rồi xác minh bảng thật sự tồn tại. */
    private static function sync_schema(): bool {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        foreach (Hotel_Booking_Schema::statements() as $sql) {
            dbDelta($sql);
        }
        $missing = [];
        foreach (Hotel_Booking_Schema::TABLES as $suffix) {
            if (!self::table_exists(Hotel_Booking_Schema::table($suffix))) {
                $missing[] = $suffix;
            }
        }
        if ($missing !== []) {
            Hotel_Booking_Logger::error('Không tạo được bảng: ' . implode(', ', $missing));
            return false;
        }
        return true;
    }

    /**
     * 1.1.0 — chuyển từ schema "payload-only" (1.0.0) sang mirror 1:1 + rawPayload.
     *
     * Bản 1.0.0 khai báo `payload longtext NOT NULL`. Nếu chỉ thêm cột mới mà giữ
     * NOT NULL, mọi INSERT sau này sẽ fail. Vì db.md §23 cấm mất dữ liệu nên KHÔNG
     * drop cột: sao chép sang rawPayload rồi nới NOT NULL thành NULL.
     */
    private static function fixup_1_1_0(): bool {
        global $wpdb;
        foreach (['hotel_orders', 'hotel_order_details', 'hotel_sale_channels'] as $suffix) {
            $table = Hotel_Booking_Schema::table($suffix);
            if (!self::column_exists($table, 'payload') || !self::column_exists($table, 'rawPayload')) {
                continue;
            }
            $copied = $wpdb->query(
                "UPDATE `{$table}` SET rawPayload = payload WHERE rawPayload IS NULL AND payload IS NOT NULL"
            );
            if ($copied === false) {
                return false;
            }
            if ($wpdb->query("ALTER TABLE `{$table}` MODIFY payload longtext NULL") === false) {
                return false;
            }
        }
        return true;
    }

    public static function table_exists(string $table): bool {
        global $wpdb;
        return (string) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;
    }

    public static function column_exists(string $table, string $column): bool {
        global $wpdb;
        if (!self::table_exists($table)) {
            return false;
        }
        $found = $wpdb->get_results($wpdb->prepare("SHOW COLUMNS FROM `{$table}` LIKE %s", $wpdb->esc_like($column)));
        return is_array($found) && $found !== [];
    }
}
