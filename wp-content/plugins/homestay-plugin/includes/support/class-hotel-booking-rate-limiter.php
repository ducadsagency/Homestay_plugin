<?php
/**
 * Rate limit dạng fixed-window, đếm nguyên tử bằng một câu SQL.
 *
 * Lý do bắt buộc: toàn bộ route REST đều public (permission_callback = __return_true)
 * và mỗi request lại gọi thẳng sang KiotViet. Không giới hạn thì bot có thể vắt cạn
 * quota API và tạo Order rác.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Rate_Limiter {
    private const PREFIX = 'hb_rl_';

    /**
     * Tăng bộ đếm và trả về true nếu request còn trong hạn mức.
     *
     * PHẢI nguyên tử. Bản cũ đọc get_transient() rồi mới set_transient() — hai câu tách
     * rời, không khoá. Không có object cache ngoài thì transient chỉ là get_option()/
     * update_option(), tức hai lần chạm bảng wp_options không có gì phân xử ở giữa. Hàng
     * chục request bắn cùng lúc đều đọc được số cũ nên đều thấy mình còn trong hạn mức và
     * đều được đi tiếp; hạn mức 10/60s không giữ nổi một burst. Với route đặt phòng công
     * khai thì mỗi request lọt qua là một lần chiếm ô thật cộng một lần gọi KiotViet.
     *
     * Bản này đếm bằng MỘT câu duy nhất, để MySQL phân xử. Cửa sổ thời gian nằm trong TÊN
     * option chứ không trong giá trị, nhờ vậy giá trị là số thuần và cộng được ngay trong
     * SQL; sang cửa sổ mới thì tên đổi nên bộ đếm tự về 0.
     *
     * Đọc số mới bằng insert_id chứ không SELECT lại — mẹo LAST_INSERT_ID(expr) đặt giá trị
     * đó cho phiên hiện tại. Phải là câu INSERT: wpdb chỉ cập nhật insert_id cho
     * INSERT/REPLACE (class-wpdb.php:2312), một câu UPDATE thuần sẽ để insert_id ở giá trị
     * cũ và bộ đếm đọc ra số rác.
     *
     * rows_affected của MySQL cho ON DUPLICATE KEY UPDATE: 1 = vừa chèn hàng mới (request
     * đầu của cửa sổ), 2 = vừa cộng vào hàng có sẵn. KHÔNG đọc insert_id ở nhánh chèn mới
     * vì khi đó nó là option_id tự tăng, không phải bộ đếm.
     *
     * HỎNG THÌ CHO ĐI TIẾP, không chặn. Rate limit là lớp phòng lạm dụng, không phải lớp
     * đúng đắn nghiệp vụ; một trục trặc ở đây mà chặn hết thì khách không đặt được phòng —
     * tệ hơn hẳn việc tạm thời không giới hạn. Chống đặt trùng nằm ở UNIQUE KEY của
     * hotel_site_booking_slots, hoàn toàn không phụ thuộc hàm này.
     *
     * @param string $bucket Khoá phân nhóm, ví dụ "quote:1.2.3.4".
     */
    public static function check(string $bucket, int $limit, int $window): bool {
        if ($limit <= 0 || $window <= 0) {
            return true;
        }
        global $wpdb;

        $hash = md5($bucket);
        $windowStart = intdiv(time(), $window) * $window;
        $name = self::PREFIX . $hash . '_' . $windowStart;

        $affected = $wpdb->query($wpdb->prepare(
            "INSERT INTO `{$wpdb->options}` (option_name, option_value, autoload)
             VALUES (%s, '1', 'off')
             ON DUPLICATE KEY UPDATE option_value = LAST_INSERT_ID(option_value + 1)",
            $name
        ));

        if ($affected === false) {
            return true;
        }
        if ($affected === 1) {
            self::forget_old_windows($hash, $name);
            return 1 <= $limit;
        }

        $count = (int) $wpdb->insert_id;
        if ($count <= 0) {
            return true;
        }
        return $count <= $limit;
    }

    /**
     * Dọn bộ đếm của các cửa sổ đã qua cho đúng bucket này.
     *
     * Chỉ gọi khi vừa mở một cửa sổ mới, tức nhiều nhất một lần mỗi bucket mỗi cửa sổ —
     * không phải mỗi request. Nhờ vậy wp_options giữ đúng một hàng cho mỗi bucket đang
     * hoạt động thay vì phình theo thời gian.
     *
     * autoload = 'off' nên các hàng này không bao giờ nằm trong alloptions; chúng cũng
     * không bao giờ được đọc qua get_option() nên không có cache nào cần xoá theo.
     */
    private static function forget_old_windows(string $hash, string $keep): void {
        global $wpdb;
        $wpdb->query($wpdb->prepare(
            "DELETE FROM `{$wpdb->options}` WHERE option_name LIKE %s AND option_name <> %s",
            $wpdb->esc_like(self::PREFIX . $hash . '_') . '%',
            $keep
        ));
    }

    /**
     * IP của client.
     *
     * Chỉ tin REMOTE_ADDR. Header X-Forwarded-For do client tự đặt được nên không dùng
     * mặc định; site chạy sau proxy/CDN có thể bật qua filter dưới đây.
     */
    public static function client_ip(): string {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        /**
         * Cho phép site sau reverse proxy chỉ định IP thật.
         *
         * @param string $ip IP suy ra từ REMOTE_ADDR.
         */
        $ip = (string) apply_filters('hotel_booking_client_ip', $ip);
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
    }
}
