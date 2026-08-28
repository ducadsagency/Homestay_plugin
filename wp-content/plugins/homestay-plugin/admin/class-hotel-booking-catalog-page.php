<?php
/**
 * Màn quản trị danh mục: cơ sở, phòng, ca, giá, quy tắc combo.
 *
 * Khác với các màn hiện có (chỉ đọc mirror KiotViet), màn này GHI vào nhóm bảng
 * hotel_site_* — vì database mới là nguồn sự thật của danh mục.
 *
 * sortOrder của ca quyết định thế nào là "liền kề" (Combo_Pricer, Site_Booking_Service đọc
 * thẳng cột này, không đọc giờ giấc), nên nó được hiện rõ, sửa được, và sau mỗi lần lưu
 * PHẢI là dãy 1..N liên tục — không thủng, không trùng.
 *
 * Đọc danh mục bằng Hotel_Booking_Site_Catalog_Admin_Repository, KHÔNG dùng repository của
 * mặt tiền (Hotel_Booking_Site_Catalog_Repository): repository đó lọc active = 1 nên tắt
 * một ca/phòng/cơ sở là nó biến mất khỏi màn này vĩnh viễn, không có đường bật lại
 * (task-12-addendum.md mục A11).
 *
 * Mọi handler ghi đều kiểm TOÀN BỘ dữ liệu gửi lên trước, chỉ ghi khi sạch lỗi — không
 * "continue" bỏ qua dòng hỏng rồi vẫn báo "Đã lưu." (task-12-addendum.md mục A3). Lỗi được
 * truyền qua transient theo user hiện tại thay vì nhét vào query string, vì danh sách lỗi
 * có thể dài và chứa ký tự cần escape.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Catalog_Page {
    public const TAB_CATALOG = 'catalog';
    public const TAB_COMBO = 'combo';

    public const ACTION_SAVE_ROOM = 'hotel_booking_save_room';
    public const ACTION_SAVE_SLOTS = 'hotel_booking_save_slots';
    public const ACTION_SAVE_COMBO = 'hotel_booking_save_combo';
    public const ACTION_DELETE_COMBO = 'hotel_booking_delete_combo';

    /** Tên field nonce trong form — action thật nằm ở tham số truyền cho check_admin_referer(). */
    private const NONCE = 'hotel_booking_catalog';
    private const NONCE_DELETE = 'hotel_booking_catalog_delete';

    private const ERROR_TRANSIENT_PREFIX = 'hotel_booking_catalog_errors_';
    /** Đủ để sống sót qua một lần redirect ngay sau khi submit, không cần lâu hơn. */
    private const ERROR_TTL = 60;

    private static ?self $instance = null;

    public static function instance(): self {
        return self::$instance ??= new self();
    }

    public function register(): void {
        add_action('admin_post_' . self::ACTION_SAVE_ROOM, [$this, 'save_room']);
        add_action('admin_post_' . self::ACTION_SAVE_SLOTS, [$this, 'save_slots']);
        add_action('admin_post_' . self::ACTION_SAVE_COMBO, [$this, 'save_combo']);
        add_action('admin_post_' . self::ACTION_DELETE_COMBO, [$this, 'delete_combo']);
    }

    public function render(): void {
        if (!current_user_can(Hotel_Booking_Admin::CAPABILITY)) {
            wp_die(esc_html__('Bạn không có quyền xem trang này.', 'homestay-plugin'), 403);
        }
        $repository = Hotel_Booking_Site_Catalog_Admin_Repository::make();
        $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : self::TAB_CATALOG;
        $roomId = isset($_GET['room']) ? absint(wp_unslash($_GET['room'])) : 0;

        $context = [
            'tab' => $tab,
            'nonce' => self::NONCE,
            'deleteNonce' => self::NONCE_DELETE,
            'catalogUrl' => Hotel_Booking_Admin::url(Hotel_Booking_Admin::PAGE_CATALOG),
            'comboUrl' => Hotel_Booking_Admin::url(Hotel_Booking_Admin::PAGE_CATALOG, ['tab' => self::TAB_COMBO]),
            'actionUrl' => admin_url('admin-post.php'),
            'notice' => isset($_GET['saved']) ? __('Đã lưu.', 'homestay-plugin') : '',
            'errors' => $this->consume_errors(),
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
        $roomId = $this->guard(self::ACTION_SAVE_ROOM);
        $errors = [];

        $name = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
        if ($name === '') {
            $errors[] = __('Tên phòng không được để trống.', 'homestay-plugin');
        }

        // sanitize_text_field không đủ: accentColor chảy thẳng vào node.style.setProperty()
        // ở booking-grid-components.js — ô nhập tự do đổ vào thuộc tính CSS thì phải qua
        // đúng hàm WordPress dành cho việc đó (task-12-addendum.md mục A6).
        $accentColor = sanitize_hex_color(trim(wp_unslash((string) ($_POST['accentColor'] ?? ''))));
        if ($accentColor === null) {
            $errors[] = __('Màu nhận diện phải ở dạng mã hex, ví dụ #1a73e8 (hoặc để trống).', 'homestay-plugin');
        }

        $kiotvietRoomClassId = absint($_POST['kiotvietRoomClassId'] ?? 0);
        $sortOrder = absint($_POST['sortOrder'] ?? 0);
        $active = empty($_POST['active']) ? 0 : 1;

        if ($errors !== []) {
            $this->fail($errors, ['room' => $roomId]);
        }

        global $wpdb;
        $table = Hotel_Booking_Schema::table('hotel_site_rooms');
        $wpdb->query($wpdb->prepare(
            "UPDATE `{$table}` SET name = %s, accentColor = %s, kiotvietRoomClassId = %d, sortOrder = %d, active = %d
             WHERE id = %d",
            $name,
            (string) $accentColor,
            $kiotvietRoomClassId,
            $sortOrder,
            $active,
            $roomId
        ));
        $this->redirect(['room' => $roomId]);
    }

    public function save_slots(): void {
        $roomId = $this->guard(self::ACTION_SAVE_SLOTS);

        $repository = Hotel_Booking_Site_Catalog_Admin_Repository::make();
        $room = $repository->room($roomId);
        if ($room === null) {
            wp_die(esc_html__('Không tìm thấy phòng.', 'homestay-plugin'), 404);
        }

        $submitted = is_array($_POST['slots'] ?? null) ? wp_unslash($_POST['slots']) : [];

        // Form luôn render TRỌN VẸN danh sách ca của phòng (repository quản trị không lọc
        // active). Nếu id gửi lên không khớp id thật 1:1 thì có khả năng một tab cũ đang
        // sửa trên dữ liệu đã lệch (ca vừa được thêm/xoá ở nơi khác) — từ chối thay vì đánh
        // lại sortOrder trên một tập thiếu, vì đó chính là cách A4 mô tả đã hỏng.
        $expectedIds = array_map(static fn(array $slot): int => (int) $slot['id'], $room['slots']);
        sort($expectedIds);
        $submittedIds = array_map('absint', array_keys($submitted));
        sort($submittedIds);

        if ($submittedIds !== $expectedIds) {
            $this->fail(
                [__('Danh sách khung giờ không khớp với dữ liệu hiện tại — có thể vừa có người khác sửa. Tải lại trang rồi thử lại.', 'homestay-plugin')],
                ['room' => $roomId]
            );
        }

        $errors = [];
        $valid = [];
        foreach ($submitted as $slotId => $slot) {
            $slotId = absint($slotId);
            $label = sanitize_text_field($slot['label'] ?? '');
            if ($label === '') {
                $errors[] = sprintf(
                    /* translators: %d: id nội bộ của ca */
                    __('Ca #%d: nhãn không được để trống.', 'homestay-plugin'),
                    $slotId
                );
                continue;
            }

            // Phút chỉ được chặn bằng max="1439" ở HTML — POST tay là qua thẳng absint() nếu
            // không kiểm lại ở đây (task-12-addendum.md mục A7).
            $start = filter_var($slot['startMinute'] ?? null, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 0, 'max_range' => 1439],
            ]);
            $end = filter_var($slot['endMinute'] ?? null, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 0, 'max_range' => 1439],
            ]);
            if ($start === false || $end === false) {
                $errors[] = sprintf(
                    /* translators: %d: id nội bộ của ca */
                    __('Ca #%d: giờ bắt đầu/kết thúc phải là số phút hợp lệ từ 0 đến 1439.', 'homestay-plugin'),
                    $slotId
                );
                continue;
            }
            // start === end gõ nhầm sẽ bị crossesMidnight = 1 biến thành ca "qua đêm" dài
            // trọn 24 giờ nếu không chặn ở đây.
            if ($start === $end) {
                $errors[] = sprintf(
                    /* translators: %d: id nội bộ của ca */
                    __('Ca #%d: giờ bắt đầu và kết thúc không được trùng nhau.', 'homestay-plugin'),
                    $slotId
                );
                continue;
            }

            try {
                $price = Hotel_Booking_Money::from(sanitize_text_field($slot['price'] ?? '0'));
            } catch (InvalidArgumentException $error) {
                $errors[] = sprintf(
                    /* translators: %d: id nội bộ của ca */
                    __('Ca #%d: giá không hợp lệ.', 'homestay-plugin'),
                    $slotId
                );
                continue;
            }
            if ($price->is_negative()) {
                $errors[] = sprintf(
                    /* translators: %d: id nội bộ của ca */
                    __('Ca #%d: giá không được âm.', 'homestay-plugin'),
                    $slotId
                );
                continue;
            }

            $order = filter_var($slot['sortOrder'] ?? null, FILTER_VALIDATE_INT);
            if ($order === false) {
                $errors[] = sprintf(
                    /* translators: %d: id nội bộ của ca */
                    __('Ca #%d: thứ tự phải là số nguyên.', 'homestay-plugin'),
                    $slotId
                );
                continue;
            }

            $valid[] = [
                'id' => $slotId,
                'label' => $label,
                'startMinute' => $start,
                'endMinute' => $end,
                'crossesMidnight' => $end <= $start ? 1 : 0,
                'isOvernight' => empty($slot['isOvernight']) ? 0 : 1,
                'price' => $price->to_decimal(),
                'active' => empty($slot['active']) ? 0 : 1,
                'requestedOrder' => $order,
            ];
        }

        if ($errors !== []) {
            $this->fail($errors, ['room' => $roomId]);
        }

        // Bất biến bắt buộc sau khi ghi: sortOrder của một phòng phải là dãy 1..N liên tục,
        // không thủng, không trùng. "Liền kề" ở Combo_Pricer::runs() và ràng buộc chọn ô ở
        // Site_Booking_Service::book() (dòng ~422) đều so sortOrder LIÊN TIẾP, không so giờ
        // giấc — thủng một số là hai ca sát nhau bị coi là không liền kề (task-12-addendum.md
        // mục A4). Sắp theo thứ tự admin yêu cầu rồi đánh số lại trọn gói, không đánh dở dang.
        usort($valid, static function (array $a, array $b): int {
            $cmp = $a['requestedOrder'] <=> $b['requestedOrder'];
            return $cmp !== 0 ? $cmp : $a['id'] <=> $b['id'];
        });

        global $wpdb;
        $table = Hotel_Booking_Schema::table('hotel_site_slots');
        $order = 0;
        foreach ($valid as $slot) {
            $order++;
            $wpdb->query($wpdb->prepare(
                "UPDATE `{$table}` SET label = %s, startMinute = %d, endMinute = %d, crossesMidnight = %d,
                 isOvernight = %d, price = %s, sortOrder = %d, active = %d WHERE id = %d AND roomId = %d",
                $slot['label'],
                $slot['startMinute'],
                $slot['endMinute'],
                $slot['crossesMidnight'],
                $slot['isOvernight'],
                $slot['price'],
                $order,
                $slot['active'],
                $slot['id'],
                $roomId
            ));
        }
        $this->redirect(['room' => $roomId]);
    }

    public function save_combo(): void {
        $this->guard(self::ACTION_SAVE_COMBO);
        $rules = is_array($_POST['rules'] ?? null) ? wp_unslash($_POST['rules']) : [];
        $allowedScopes = [
            Hotel_Booking_Combo_Pricer::SCOPE_GLOBAL,
            Hotel_Booking_Combo_Pricer::SCOPE_BRANCH,
            Hotel_Booking_Combo_Pricer::SCOPE_ROOM,
        ];
        // 100% mốc trên hợp lệ cho phần trăm giảm — so bằng Money để không lệch số như float.
        $hundred = Hotel_Booking_Money::from('100');

        $errors = [];
        $valid = [];
        foreach ($rules as $rule) {
            $scope = sanitize_key($rule['scope'] ?? '');
            if (!in_array($scope, $allowedScopes, true)) {
                $errors[] = __('Phạm vi quy tắc combo không hợp lệ.', 'homestay-plugin');
                continue;
            }

            $slotCount = absint($rule['slotCount'] ?? 0);
            if ($slotCount < 2 || $slotCount > 8) {
                $errors[] = __('Số khung giờ liền kề phải từ 2 đến 8.', 'homestay-plugin');
                continue;
            }

            try {
                $percent = Hotel_Booking_Money::from(sanitize_text_field($rule['discountPercent'] ?? '0'));
            } catch (InvalidArgumentException $error) {
                $errors[] = __('Phần trăm giảm không hợp lệ.', 'homestay-plugin');
                continue;
            }
            // Combo_Pricer::percent_for()/apply_percent() nhân THẲNG giá trị này vào tiền,
            // không tự kẹp biên đâu cả — gõ nhầm 250 thay vì 25 sẽ ra tổng tiền ÂM, đơn âm
            // tiền đó đi tiếp vào Site_Booking_Service rồi đẩy lên KiotViet
            // (task-12-addendum.md mục A2). Việc kẹp ở tầng Combo_Pricer để lượt khác, vì
            // lớp đó đã qua review và ngoài phạm vi Task 12.
            if ($percent->is_negative() || $percent->greater_than($hundred)) {
                $errors[] = __('Phần trăm giảm phải từ 0 đến 100.', 'homestay-plugin');
                continue;
            }

            $refId = $scope === Hotel_Booking_Combo_Pricer::SCOPE_GLOBAL ? 0 : absint($rule['refId'] ?? 0);
            if ($scope === Hotel_Booking_Combo_Pricer::SCOPE_BRANCH && !$this->branch_exists($refId)) {
                $errors[] = __('Không tìm thấy cơ sở với mã đã nhập.', 'homestay-plugin');
                continue;
            }
            if ($scope === Hotel_Booking_Combo_Pricer::SCOPE_ROOM && !$this->room_exists($refId)) {
                $errors[] = __('Không tìm thấy phòng với mã đã nhập.', 'homestay-plugin');
                continue;
            }

            $valid[] = [
                'scope' => $scope,
                'refId' => $refId,
                'slotCount' => $slotCount,
                'discountPercent' => $percent->to_decimal(),
            ];
        }

        if ($errors !== []) {
            $this->fail($errors, ['tab' => self::TAB_COMBO]);
        }

        global $wpdb;
        $table = Hotel_Booking_Schema::table('hotel_site_combo_rules');
        foreach ($valid as $rule) {
            $wpdb->query($wpdb->prepare(
                "INSERT INTO `{$table}` (scope, refId, slotCount, discountPercent) VALUES (%s, %d, %d, %s)
                 ON DUPLICATE KEY UPDATE discountPercent = VALUES(discountPercent)",
                $rule['scope'],
                $rule['refId'],
                $rule['slotCount'],
                $rule['discountPercent']
            ));
        }
        $this->redirect(['tab' => self::TAB_COMBO]);
    }

    /** Xoá một quy tắc combo. Nonce riêng, chỉ nhận id (task-12-addendum.md mục A8). */
    public function delete_combo(): void {
        if (!current_user_can(Hotel_Booking_Admin::CAPABILITY)) {
            wp_die(esc_html__('Bạn không có quyền thực hiện thao tác này.', 'homestay-plugin'), 403);
        }
        check_admin_referer(self::ACTION_DELETE_COMBO, self::NONCE_DELETE);

        $id = absint($_POST['id'] ?? 0);
        if ($id > 0) {
            global $wpdb;
            $table = Hotel_Booking_Schema::table('hotel_site_combo_rules');
            $wpdb->query($wpdb->prepare("DELETE FROM `{$table}` WHERE id = %d", $id));
        }

        wp_safe_redirect(Hotel_Booking_Admin::url(
            Hotel_Booking_Admin::PAGE_CATALOG,
            ['tab' => self::TAB_COMBO, 'saved' => 1]
        ));
        exit;
    }

    private function branch_exists(int $id): bool {
        if ($id <= 0) {
            return false;
        }
        global $wpdb;
        $table = Hotel_Booking_Schema::table('hotel_site_branches');
        return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM `{$table}` WHERE id = %d", $id)) > 0;
    }

    private function room_exists(int $id): bool {
        if ($id <= 0) {
            return false;
        }
        global $wpdb;
        $table = Hotel_Booking_Schema::table('hotel_site_rooms');
        return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM `{$table}` WHERE id = %d", $id)) > 0;
    }

    /** Kiểm tra quyền và nonce; trả về roomId nếu form có gửi. */
    private function guard(string $action): int {
        if (!current_user_can(Hotel_Booking_Admin::CAPABILITY)) {
            wp_die(esc_html__('Bạn không có quyền thực hiện thao tác này.', 'homestay-plugin'), 403);
        }
        check_admin_referer($action, self::NONCE);
        return absint($_POST['roomId'] ?? 0);
    }

    /**
     * Không ghi gì cả, giữ lỗi lại cho lần render tiếp theo rồi chuyển hướng — thay cho
     * kiểu "continue" im lặng nhưng vẫn báo Đã lưu của brief gốc (task-12-addendum.md A3).
     *
     * @param string[] $errors
     * @param array<string,mixed> $redirectArgs
     */
    private function fail(array $errors, array $redirectArgs): void {
        set_transient(self::ERROR_TRANSIENT_PREFIX . get_current_user_id(), $errors, self::ERROR_TTL);
        wp_safe_redirect(Hotel_Booking_Admin::url(Hotel_Booking_Admin::PAGE_CATALOG, $redirectArgs));
        exit;
    }

    /** Lấy lỗi của lần submit trước (nếu có) rồi xoá — chỉ hiện một lần. */
    private function consume_errors(): array {
        $key = self::ERROR_TRANSIENT_PREFIX . get_current_user_id();
        $errors = get_transient($key);
        delete_transient($key);
        return is_array($errors) ? $errors : [];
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
