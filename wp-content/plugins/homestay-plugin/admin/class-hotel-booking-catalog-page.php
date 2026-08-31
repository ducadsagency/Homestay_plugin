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
 * truyền qua transient theo user hiện tại CỘNG một token ngẫu nhiên trong query string
 * (?hb_err=...): token phân biệt các LƯỢT submit khác nhau của CÙNG một user, để hai tab
 * cùng người dùng không đọc/xoá nhầm lỗi của nhau (task-12-fix mục F2; xem fail()/
 * consume_errors()). Chỉ token, không phải danh sách lỗi, đi vào query string.
 *
 * Ghi nhiều dòng (save_slots/save_combo) được bọc trong START TRANSACTION/COMMIT — mất kết
 * nối giữa chừng thì ROLLBACK, không để lại sortOrder trùng/thủng (task-12-fix mục F1; xem
 * transactional_write()). Sáu bảng hotel_site_* đã được ép ENGINE=InnoDB tường minh trong
 * schema nên transaction ở đây có tác dụng thật.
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

        // So khớp CHỈ phát hiện lệch TẬP ID — tức khi cấu trúc bảng ca đổi (ca bị thêm/xoá ở
        // nơi khác) trong lúc tab này đang mở form. Task 12 không có màn thêm/xoá ca nên
        // nhánh này gần như không bao giờ kích hoạt trong thực tế.
        //
        // ĐÂY KHÔNG PHẢI cơ chế chống lost update / chống race giữa hai tab. Nếu hai tab
        // cùng mở, cùng sửa CÙNG một tập ca (id khớp nhau tuyệt đối, chỉ khác giá trị các
        // trường), cả hai đều qua được so khớp này — ai bấm "Lưu" SAU sẽ ghi đè giá trị của
        // ai bấm TRƯỚC mà không có cảnh báo nào (lost update kinh điển). Chặn lost update
        // thật đòi một cột version (optimistic locking) hoặc khoá bi quan — không có trong
        // lượt này (task-12-fix mục F5: mô tả "so khớp tập id để chống race giữa hai tab" ở
        // báo cáo lượt trước là SAI, sửa lại nhận định ở đây).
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
                // Chuẩn hoá dấu phẩy thập phân kiểu Việt Nam ("12,5") trước khi đưa vào
                // Money::from() — lớp đó chỉ nhận dấu chấm (task-12-fix mục F3). Sửa ở đây,
                // KHÔNG sửa Hotel_Booking_Money — lớp dùng chung nhiều nơi.
                $price = Hotel_Booking_Money::from(
                    self::normalize_decimal_comma(sanitize_text_field($slot['price'] ?? '0'))
                );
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
        // Site_Booking_Service::assert_adjacent() (dòng ~422) đều so sortOrder LIÊN TIẾP, không so giờ
        // giấc — thủng một số là hai ca sát nhau bị coi là không liền kề (task-12-addendum.md
        // mục A4). renumber() sắp theo thứ tự admin yêu cầu rồi đánh số lại trọn gói MỘT LẦN
        // trong bộ nhớ trước khi chạm DB — không đánh dở dang (task-12-fix mục F4: tách thuần
        // tuý để test được, xem tests/unit/CatalogPageRenumberTest.php).
        $ordered = self::renumber($valid);

        global $wpdb;
        $table = Hotel_Booking_Schema::table('hotel_site_slots');
        // Vòng ghi N câu UPDATE rời rạc — không transaction thì mất kết nối giữa chừng (ví
        // dụ ghi xong ca #1, #2 rồi đứt ở #3) để lại DB vi phạm đúng bất biến 1..N liên tục
        // ở trên: ca chưa ghi giữ sortOrder CŨ, có thể trùng với sortOrder MỚI của ca đã ghi
        // (task-12-fix mục F1). transactional_write() ROLLBACK và báo lỗi ghi DB (không phải
        // "Đã lưu.") nếu bất kỳ câu nào trả về false.
        $this->transactional_write(function () use ($wpdb, $table, $ordered, $roomId): bool {
            foreach ($ordered as $slot) {
                $result = $wpdb->query($wpdb->prepare(
                    "UPDATE `{$table}` SET label = %s, startMinute = %d, endMinute = %d, crossesMidnight = %d,
                     isOvernight = %d, price = %s, sortOrder = %d, active = %d WHERE id = %d AND roomId = %d",
                    $slot['label'],
                    $slot['startMinute'],
                    $slot['endMinute'],
                    $slot['crossesMidnight'],
                    $slot['isOvernight'],
                    $slot['price'],
                    $slot['sortOrder'],
                    $slot['active'],
                    $slot['id'],
                    $roomId
                ));
                if ($result === false) {
                    return false;
                }
            }
            return true;
        }, ['room' => $roomId]);

        $this->redirect(['room' => $roomId]);
    }

    /**
     * Sắp $valid theo requestedOrder (thứ tự admin nhập ở cột "Thứ tự"), lấy id làm tiêu chí
     * phân xử khi trùng, rồi đánh lại sortOrder thành dãy 1..N liên tục bắt đầu từ 1. THUẦN
     * TUÝ: không đọc $wpdb/$_POST/superglobal nào — chỉ nhận mảng đã qua validate và trả mảng
     * mới, không sửa $valid tại chỗ (task-12-fix mục F4).
     *
     * Bất biến đảm bảo: với MỌI $valid (kể cả requestedOrder trùng nhau hoặc có lỗ hổng số),
     * kết quả luôn có sortOrder là dãy 1..N liên tục, không thủng, không trùng — vì
     * Site_Booking_Service::assert_adjacent() (:422) và Combo_Pricer::runs() (:86) định nghĩa "liền kề"
     * bằng đúng tính liên tục này, không phải theo giờ giấc.
     *
     * @param array<int,array{id:int,requestedOrder:int}&array<string,mixed>> $valid
     * @return array<int,array<string,mixed>> cùng phần tử, đã có thêm khoá 'sortOrder' (int, 1..N)
     */
    public static function renumber(array $valid): array {
        usort($valid, static function (array $a, array $b): int {
            $cmp = $a['requestedOrder'] <=> $b['requestedOrder'];
            return $cmp !== 0 ? $cmp : $a['id'] <=> $b['id'];
        });

        $order = 0;
        return array_map(static function (array $slot) use (&$order): array {
            $slot['sortOrder'] = ++$order;
            return $slot;
        }, $valid);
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
                // Chuẩn hoá dấu phẩy thập phân kiểu Việt Nam ("12,5") — cùng lý do với giá
                // ca trong save_slots() (task-12-fix mục F3).
                $percent = Hotel_Booking_Money::from(
                    self::normalize_decimal_comma(sanitize_text_field($rule['discountPercent'] ?? '0'))
                );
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
        // Cùng lý do với save_slots(): N câu INSERT rời rạc không transaction thì mất kết
        // nối giữa chừng để lại một phần quy tắc được ghi, phần còn lại giữ giá trị cũ, mà
        // admin vẫn thấy "Đã lưu." (task-12-fix mục F1).
        $this->transactional_write(function () use ($wpdb, $table, $valid): bool {
            foreach ($valid as $rule) {
                $result = $wpdb->query($wpdb->prepare(
                    "INSERT INTO `{$table}` (scope, refId, slotCount, discountPercent) VALUES (%s, %d, %d, %s)
                     ON DUPLICATE KEY UPDATE discountPercent = VALUES(discountPercent)",
                    $rule['scope'],
                    $rule['refId'],
                    $rule['slotCount'],
                    $rule['discountPercent']
                ));
                if ($result === false) {
                    return false;
                }
            }
            return true;
        }, ['tab' => self::TAB_COMBO]);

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

    /**
     * Chạy $write bên trong START TRANSACTION/COMMIT; ROLLBACK và đi vào đường lỗi (giống
     * fail(), KHÔNG báo "Đã lưu.") nếu $write trả về false — nghĩa là một trong các
     * $wpdb->query() bên trong nó đã trả về false, tức lỗi ghi CSDL thật (wp-includes/
     * class-wpdb.php:2212-2216 — query() trả false khi thất bại, khác với 0 hàng bị ảnh
     * hưởng). Trước bản vá này, save_slots()/save_combo() chạy N câu UPDATE/INSERT rời rạc
     * không transaction và không kiểm giá trị trả về — mất kết nối giữa chừng để lại DB ở
     * trạng thái ghi dở dang (ví dụ sortOrder trùng/thủng), trong khi redirect() vẫn chạy vô
     * điều kiện và hiện "Đã lưu." (task-12-fix mục F1).
     *
     * VỀ ENGINE: transaction chỉ có tác dụng thật nếu bảng dùng InnoDB, và MyISAM nuốt cả
     * ba lệnh START TRANSACTION/COMMIT/ROLLBACK mà KHÔNG báo lỗi — tức là hỏng âm thầm, tệ
     * hơn không có transaction vì nó tạo cảm giác an toàn giả. Rủi ro đó ĐÃ ĐƯỢC XỬ LÝ:
     * cả sáu bảng hotel_site_* nay ép ENGINE=InnoDB tường minh trong DDL, không còn phụ
     * thuộc default_storage_engine của máy chủ (xem docblock site_statements() trong
     * includes/database/class-hotel-booking-schema.php để biết vì sao phải ép ngay lúc tạo:
     * dbDelta không bao giờ đổi engine của bảng đã tồn tại).
     *
     * Riêng nhóm bảng gương KiotViet (không phải hotel_site_*) vẫn chưa ép engine và có thể
     * là MyISAM trên bản cài cũ — đừng bọc transaction quanh việc ghi các bảng đó mà chưa
     * kiểm, nó sẽ im lặng không rollback.
     *
     * @param callable(): bool $write trả false nếu có $wpdb->query() lỗi giữa chừng
     * @param array<string,mixed> $errorRedirectArgs
     */
    private function transactional_write(callable $write, array $errorRedirectArgs): void {
        global $wpdb;
        // Kiểm cả câu mở transaction: nếu nó thất bại mà ta cứ chạy tiếp, các câu ghi sau
        // sẽ chạy ở chế độ autocommit và ROLLBACK phía dưới không có gì để hoàn tác —
        // tái hiện đúng cái lỗi ghi dở dang mà hàm này sinh ra để chặn.
        if ($wpdb->query('START TRANSACTION') === false) {
            $this->fail(
                [__('Không mở được giao dịch cơ sở dữ liệu, chưa lưu gì cả. Vui lòng thử lại.', 'homestay-plugin')],
                $errorRedirectArgs
            );
            return; // fail() đã exit(); dòng return chỉ để rõ ý cho người đọc.
        }
        $ok = $write();
        if (!$ok) {
            $wpdb->query('ROLLBACK');
            $this->fail(
                [__('Lỗi ghi cơ sở dữ liệu — dữ liệu BẠN NHẬP hợp lệ nhưng chưa được lưu do sự cố kết nối/máy chủ, không phải do sai dữ liệu. Vui lòng thử lại.', 'homestay-plugin')],
                $errorRedirectArgs
            );
            return; // fail() đã exit(); dòng return chỉ để rõ ý cho người đọc.
        }
        $wpdb->query('COMMIT');
    }

    /**
     * Chuẩn hoá dấu phẩy thập phân kiểu Việt Nam ("12,5") thành dấu chấm ("12.5") trước khi
     * đưa vào Hotel_Booking_Money::from() — lớp đó chỉ nhận regex có dấu chấm
     * (includes/support/class-hotel-booking-money.php:41), và KHÔNG được sửa ở đây vì dùng
     * chung nhiều nơi, đổi ngữ nghĩa parse ở đó rủi ro cao hơn ma sát này (task-12-fix F3).
     *
     * CHỈ đổi khi chuỗi có ĐÚNG MỘT dấu phẩy và KHÔNG có dấu chấm nào — "1.234,5" (kiểu phân
     * cách hàng nghìn) bị BỎ QUA, để Money::from() từ chối như cũ thay vì đoán ý người nhập.
     */
    private static function normalize_decimal_comma(string $value): string {
        $value = trim($value);
        if (substr_count($value, ',') === 1 && !str_contains($value, '.')) {
            return str_replace(',', '.', $value);
        }
        return $value;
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
     * Khoá transient khoá theo user (không rò lỗi sang user khác) CỘNG một token ngẫu nhiên
     * sinh mới mỗi lần fail(), gắn vào query string (?hb_err=<token>) của URL chuyển hướng.
     * Trước bản vá này khoá chỉ theo user — cùng một người mở hai tab (ví dụ tab phòng 5 vừa
     * submit lỗi, tab phòng 8 tình cờ render trong cửa sổ ERROR_TTL) thì render() ở tab 8 đọc
     * VÀ XOÁ nhầm transient của tab 5: tab 8 hiện nhầm lỗi, tab 5 khi redirect tới không thấy
     * lỗi nào cũng không có "Đã lưu." — trang tải lại im lặng (task-12-fix mục F2). Token hoá
     * theo LƯỢT submit nên hai tab không còn tranh nhau một transient.
     *
     * Dùng wp_generate_uuid4() thay vì wp_generate_password(): UUID4 sinh ra đúng cho việc
     * này (định danh một lượt, không phải mật khẩu cho người gõ) — luôn là hex thường + dấu
     * gạch ngang nên qua sanitize_key() ở consume_errors() không bị cắt mất ký tự, trong khi
     * wp_generate_password() mặc định trộn hoa/thường/ký tự đặc biệt, phải truyền thêm tham
     * số để tắt mới an toàn cho query string.
     *
     * @param string[] $errors
     * @param array<string,mixed> $redirectArgs
     */
    private function fail(array $errors, array $redirectArgs): void {
        $token = wp_generate_uuid4();
        set_transient(
            self::ERROR_TRANSIENT_PREFIX . get_current_user_id() . '_' . $token,
            $errors,
            self::ERROR_TTL
        );
        wp_safe_redirect(Hotel_Booking_Admin::url(
            Hotel_Booking_Admin::PAGE_CATALOG,
            array_merge($redirectArgs, ['hb_err' => $token])
        ));
        exit;
    }

    /**
     * Lấy lỗi của lần submit trước rồi xoá — chỉ hiện một lần. Không có token hợp lệ trong
     * query string (?hb_err=...) thì KHÔNG đọc transient nào, kể cả khi user hiện tại có một
     * transient lỗi còn hạn từ tab khác — đây chính là phần sửa của F2: trước kia hàm này đọc
     * thẳng theo user, không phân biệt lượt submit nào sinh ra lỗi đó.
     */
    private function consume_errors(): array {
        $token = isset($_GET['hb_err']) ? sanitize_key(wp_unslash($_GET['hb_err'])) : '';
        if ($token === '') {
            return [];
        }
        $key = self::ERROR_TRANSIENT_PREFIX . get_current_user_id() . '_' . $token;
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
