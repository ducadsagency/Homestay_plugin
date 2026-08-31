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
 *   3. Timeout / 5xx            -> unknown, GIỮ ô, Site_Booking_Reconciler dò lại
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
            return $this->present_same_request($existing, $request->hash());
        }

        $room = $this->catalog->room($request->roomId);
        if ($room === null || (int) $room['active'] !== 1) {
            throw new InvalidArgumentException(__('Phòng không còn nhận đặt.', 'homestay-plugin'));
        }
        if ((int) $room['kiotvietRoomClassId'] <= 0) {
            throw new InvalidArgumentException(__('Phòng chưa sẵn sàng nhận đặt trực tuyến.', 'homestay-plugin'));
        }

        $lines = $this->lines($room, $request);
        $this->assert_adjacent($lines);
        $this->assert_future($request->date, $lines[0]);

        $priced = Hotel_Booking_Combo_Pricer::price($lines, $this->catalog->combo_rules());

        $uuid = wp_generate_uuid4();
        $code = $this->code();
        $window = $this->window($request->date, $lines);
        $row = $this->booking_row($uuid, $code, $room, $request, $lines, $priced, $window, $idempotencyKey);

        // $code có thể được cập nhật bên trong nếu phải retry vì trùng code; truyền tham
        // chiếu để push() ở cuối dùng đúng code đã thực sự được ghi.
        $duplicate = $this->insert_booking_with_retry($row, $idempotencyKey, $code);
        if ($duplicate !== null) {
            return $duplicate;
        }

        // Chiếm ô TRƯỚC khi gọi mạng: không ai chen vào được lúc đang chờ KiotViet.
        $lost = $this->bookings->claim_slots($uuid, array_map(static fn(array $line): array => [
            'roomId' => $line['roomId'],
            'slotId' => $line['slotId'],
            'slotDate' => $line['slotDate'],
            'price' => $line['price'],
        ], $lines));

        if ($lost !== []) {
            $this->reject_lost_slots($uuid, $lost);
        }

        return $this->push($uuid, $code, $room, $request, $lines, $priced, $window);
    }

    /* ------------------------------------------------------------ nội bộ */

    /**
     * Ghi bản ghi đặt phòng; nếu trùng khoá, phân biệt hai nguyên nhân rồi xử lý đúng loại.
     *
     * insert_booking() là INSERT thuần (không ON DUPLICATE KEY UPDATE), nên trùng khoá trả
     * false thay vì âm thầm ghi đè — nhưng có HAI nguyên nhân trùng khoá khác hẳn nhau,
     * không được xử lý như một: trùng idempotencyKey là hai request song song của cùng một
     * khách (đúng nghiệp vụ idempotency, không phải lỗi), còn trùng code là va chạm ngẫu
     * nhiên hiếm gặp của bảng chữ 32 ký tự x 6 vị trí — chỉ trường hợp này mới đáng retry.
     *
     * Retry duy nhất một lần bằng cách sinh code mới. Đây là retry ghi vào database của
     * chính plugin, không phải retry POST /order sang KiotViet — nguyên tắc không retry
     * mạng ở push() không bị vi phạm.
     *
     * @param array<string,mixed> $row
     * @return array<string,mixed>|null null nếu ghi thành công (thường hoặc sau retry, $code
     *                                   đã được cập nhật qua tham chiếu); response present()
     *                                   sẵn nếu đây thực ra là cú bấm đúp trùng idempotencyKey
     */
    /**
     * Trả về đơn đã tồn tại — nhưng CHỈ KHI nội dung yêu cầu khớp với lần ghi đầu.
     *
     * Cả ba nơi tra theo Idempotency-Key đều đi qua đây thay vì gọi thẳng present(), để
     * không nơi nào lỡ quên bước so sánh. Trả thẳng bản ghi tìm được là đưa mã đơn, trạng
     * thái và số tiền cho một yêu cầu chưa chứng minh được nó là chủ đơn đó — khoá
     * idempotency chỉ là một chuỗi client tự đặt, không phải bằng chứng danh tính.
     *
     * hash_equals() thay vì !== : đang so chuỗi băm nên dùng phép so thời gian hằng định.
     *
     * Chuỗi rỗng = hàng ghi trước khi có cột requestHash. Không có gì để so thì giữ nguyên
     * hành vi cũ, đừng từ chối oan một khách hợp lệ vì dữ liệu cũ.
     *
     * @param array<string,mixed> $existing
     * @return array<string,mixed>
     */
    private function present_same_request(array $existing, string $requestHash): array {
        $storedHash = (string) ($existing['requestHash'] ?? '');
        if ($storedHash !== '' && !hash_equals($storedHash, $requestHash)) {
            throw new Hotel_Booking_Idempotency_Conflict_Exception(
                __('Idempotency-Key này đã được dùng cho một đơn khác. Hãy gửi lại bằng khoá mới.', 'homestay-plugin')
            );
        }
        return $this->present($existing);
    }

    private function insert_booking_with_retry(array $row, string $idempotencyKey, string &$code): ?array {
        if ($this->bookings->insert_booking($row)) {
            return null;
        }

        $existing = $this->bookings->find_by_idempotency($idempotencyKey);
        if ($existing !== null) {
            // Đóng lỗ TOCTOU: request kia ghi xong đúng vào khoảng giữa lần kiểm tra ở
            // đầu book() và lần INSERT ở trên. Trả về đơn đó, đừng báo lỗi cho một cú
            // bấm đúp — nhưng vẫn phải là ĐƠN CỦA CÙNG YÊU CẦU, xem present_same_request().
            return $this->present_same_request($existing, (string) $row['requestHash']);
        }

        // Không phải trùng idempotencyKey thì chỉ còn khả năng trùng code: sinh code mới
        // rồi thử lại đúng một lần.
        $row['code'] = $code = $this->code();
        if ($this->bookings->insert_booking($row)) {
            return null;
        }

        // Lần thất bại thứ hai KHÔNG chỉ có thể là trùng code lần nữa — nó cũng có thể là
        // cùng khe TOCTOU ở trên nhưng xảy ra muộn hơn: một request song song vừa ghi xong
        // đúng idempotencyKey này trong khoảng giữa hai lần INSERT. Kiểm tra lại lần cuối
        // trước khi kết luận là lỗi thật, kẻo báo lỗi oan cho một cú bấm đúp.
        $existing = $this->bookings->find_by_idempotency($idempotencyKey);
        if ($existing !== null) {
            return $this->present_same_request($existing, (string) $row['requestHash']);
        }

        throw new RuntimeException('Không ghi được đơn đặt phòng.');
    }

    /**
     * Phân loại lý do mất ô rồi ném đúng ngoại lệ. Luôn ném — không bao giờ trả về bình
     * thường — vì claim_slots() thất bại nghĩa là book() không còn gì để tiếp tục.
     *
     * @param array<int,array<string,mixed>> $lost
     */
    private function reject_lost_slots(string $uuid, array $lost): never {
        // Chưa gọi mạng lần nào nên dọn sạch được, không để lại rác.
        $this->bookings->delete_slots($uuid);
        $this->bookings->delete_booking($uuid);

        $hasWriteFailure = false;
        foreach ($lost as $slot) {
            if ($slot['reason'] === 'write_failed') {
                $hasWriteFailure = true;
                break;
            }
        }
        if ($hasWriteFailure) {
            // write_failed nghĩa là INSERT IGNORE ở claim_slots() thất bại vì lỗi ghi
            // thật sự (tràn số, chuỗi DECIMAL sai định dạng...), không phải vì ô đã bị
            // ai giành mất — xem docblock slot_owner() trong Site_Booking_Repository.
            // Đây là lỗi máy chủ, trả 409 sẽ khiến khách tưởng chỉ cần thử ô khác trong
            // khi ô đó vẫn còn trống.
            throw new RuntimeException('Không ghi được ô đặt phòng, vui lòng thử lại.');
        }

        throw Hotel_Booking_Conflict_Exception::from(
            $lost,
            __('Một số khung giờ vừa được người khác đặt mất.', 'homestay-plugin')
        );
    }

    /**
     * Đẩy đơn sang KiotViet: dựng payload, chốt chặn whitelist, gọi create_order() và phân
     * loại kết quả.
     *
     * @param array<string,mixed> $room
     * @param array<int,array<string,mixed>> $lines
     * @param array<string,mixed> $priced
     * @param array{checkIn:DateTimeImmutable,checkOut:DateTimeImmutable} $window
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
        $payload = $this->order_payload($code, $room, $request, $lines, $priced, $window);
        $this->assert_allowed_payload($uuid, $payload);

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

        return $this->on_order_created($uuid, $code, $priced, $order);
    }

    /**
     * Dựng payload gửi KiotViet cho POST /order.
     *
     * @param array<string,mixed> $room
     * @param array<int,array<string,mixed>> $lines
     * @param array<string,mixed> $priced
     * @param array{checkIn:DateTimeImmutable,checkOut:DateTimeImmutable} $window
     * @return array<string,mixed>
     */
    private function order_payload(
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

        return [
            'phone' => $request->phone,
            'customerName' => $request->customerName,
            'email' => $request->email,
            // Đi qua for_kiotviet() để đổi sang Hotel_Booking_Settings::kiotviet_timezone()
            // trước khi format — giống hệt luồng cũ qua Order_Builder::build(), xem
            // docblock window().
            'checkInTime' => Hotel_Booking_DateTime::for_kiotviet($window['checkIn']),
            'checkOutTime' => Hotel_Booking_DateTime::for_kiotviet($window['checkOut']),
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
    }

    /**
     * Chốt chặn cuối trước khi gửi đi: field lạ lọt vào thì dừng ngay. Dùng lại hằng của
     * Order_Builder thay vì chép lại danh sách field ở đây — một nguồn sự thật duy nhất cho
     * whitelist mà KiotViet chấp nhận (document.md §11).
     *
     * Dọn ô + booking trước khi ném: chốt chặn này chạy TRƯỚC create_order(), tức trước MỌI
     * lời gọi mạng sang KiotViet trong lượt push() này, nên biết chắc chắn KiotViet chưa
     * từng thấy đơn — dọn ở đây an toàn tuyệt đối, không có rủi ro "KiotViet đã nhận đơn
     * thành công" như hai nhánh lỗi mạng khác (on_api_error/on_unknown). Không dọn thì
     * booking kẹt vĩnh viễn ở pending với ô bị chiếm, không ai dọn.
     *
     * @param array<string,mixed> $payload
     */
    private function assert_allowed_payload(string $uuid, array $payload): void {
        $unexpected = array_diff(array_keys($payload), Hotel_Booking_Order_Builder::ALLOWED_FIELDS);
        if ($unexpected === []) {
            return;
        }
        $this->bookings->delete_slots($uuid);
        $this->bookings->delete_booking($uuid);
        throw new LogicException('Payload KiotViet chứa field không được phép: ' . implode(', ', $unexpected));
    }

    /**
     * Đơn tạo thành công tại KiotViet: chốt CONFIRMED trong nguồn sự thật rồi ghi mirror.
     *
     * @param array<string,mixed> $priced
     * @param array<string,mixed> $order
     * @return array<string,mixed>
     */
    private function on_order_created(string $uuid, string $code, array $priced, array $order): array {
        $this->bookings->mark(
            $uuid,
            Hotel_Booking_Site_Booking_Repository::STATUS_CONFIRMED,
            ['kiotvietOrderUuid' => (string) $order['uuid']]
        );

        // Không nuốt lỗi ghi mirror: kiểm giá trị trả về, hỏng thì log rõ để không ai phải
        // đoán. KHÔNG đổi phản hồi trả khách — đơn đã CONFIRMED trong hotel_site_bookings,
        // đó mới là nguồn sự thật của luồng này; hotel_orders chỉ là bảng mirror để tra cứu.
        if (!Hotel_Booking_Order_Repository::make()->upsert_order($order)) {
            Hotel_Booking_Logger::error(
                'Ghi mirror hotel_orders thất bại cho đơn website đã CONFIRMED (uuid=' . $uuid
                . '): dữ liệu nguồn sự thật (hotel_site_bookings) vẫn đúng, chỉ bảng mirror bị'
                . ' lệch, cần đối soát thủ công.'
            );
        }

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
     * Không biết đơn có được tạo hay không: GIỮ ô lại và HẸN DÒ LẠI.
     *
     * Xoá ô ở đây mà thực ra KiotViet đã nhận đơn thì phòng bị khoá bên đó còn web vẫn
     * hiện trống, và khách sau đặt vào sẽ bị từ chối mà không ai truy được nguyên nhân.
     * Thà giữ chỗ thừa vài phút còn hơn bán trùng.
     *
     * "Vài phút" chỉ đúng nhờ dòng enqueue_site_reconcile() bên dưới cộng cron quét của
     * Scheduler: Site_Booking_Reconciler sẽ dò lại KiotViet để hoặc chốt CONFIRMED, hoặc
     * trả ô (failed), hoặc đẩy sang xử lý tay. Thiếu nó thì ô bị giữ VĨNH VIỄN — chính là
     * lỗi đã tồn tại trước khi có reconciler.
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
        Hotel_Booking_Scheduler::enqueue_site_reconcile($uuid);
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

    /**
     * Timeout và 5xx là "không biết kết quả"; 4xx là "chắc chắn hỏng".
     *
     * Không được dò chuỗi trong getMessage(): class-hotel-booking-http-transport.php:24 và
     * class-hotel-booking-client.php:118 — hai nơi DUY NHẤT dựng lỗi loại-3 (retryable) —
     * cố tình dùng thông điệp cố định ('Không thể kết nối KiotViet.', 'KiotViet tạm thời
     * không phản hồi.') để không lộ chi tiết nội bộ ra log/response. Thông điệp không bao
     * giờ chứa 'timeout'/'curl'/mã status, nên dò chuỗi ở đây luôn trả false — is_retryable()
     * là tín hiệu đúng, được set true chính xác cho đúng hai trường hợp đó, dùng thẳng nó.
     */
    private function is_indeterminate(Hotel_Booking_Api_Exception $error): bool {
        return $error->is_retryable();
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
                throw new InvalidArgumentException(__('Khung giờ không còn tồn tại, vui lòng tải lại bảng.', 'homestay-plugin'));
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
                throw new InvalidArgumentException(__('Chỉ đặt được các khung giờ liền kề trong cùng một ngày.', 'homestay-plugin'));
            }
        }
    }

    /** @param array<string,mixed> $firstLine */
    private function assert_future(string $date, array $firstLine): void {
        try {
            $start = new DateTimeImmutable($date . ' 00:00:00', wp_timezone());
        } catch (Exception $error) {
            throw new InvalidArgumentException(__('Ngày không hợp lệ.', 'homestay-plugin'));
        }
        $start = $start->modify('+' . (int) $firstLine['startMinute'] . ' minutes');
        if (!$start instanceof DateTimeImmutable || $start->getTimestamp() <= time()) {
            throw new InvalidArgumentException(__('Khung giờ đã qua, vui lòng chọn thời điểm khác.', 'homestay-plugin'));
        }
    }

    /**
     * Giờ nhận và giờ trả, suy ra từ ca đầu và ca cuối.
     *
     * Trả về DateTimeImmutable, không phải chuỗi đã format sẵn: cột DB lưu theo giờ tường
     * thuật của web (wp_timezone()), còn payload gửi KiotViet phải đổi qua
     * Hotel_Booking_Settings::kiotviet_timezone() bằng Hotel_Booking_DateTime::for_kiotviet()
     * trước khi format — giống hệt luồng cũ đi qua Hotel_Booking_Order_Builder::build().
     * Format sẵn thành chuỗi ở đây sẽ buộc payload dùng lại đúng chuỗi theo giờ web, gửi
     * lệch ca sang KiotViet nếu hai timezone từng khác nhau.
     *
     * @param array<int,array<string,mixed>> $lines
     * @return array{checkIn:DateTimeImmutable,checkOut:DateTimeImmutable}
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

        return ['checkIn' => $checkIn, 'checkOut' => $checkOut];
    }

    /**
     * Dựng hàng ghi vào hotel_site_bookings. Giá lấy từ $priced — kết quả của
     * Combo_Pricer::price() tính trên giá đọc từ database — không bao giờ từ $request.
     *
     * @param array<string,mixed> $room
     * @param array<int,array<string,mixed>> $lines
     * @param array<string,mixed> $priced
     * @param array{checkIn:DateTimeImmutable,checkOut:DateTimeImmutable} $window
     * @return array<string,mixed>
     */
    private function booking_row(
        string $uuid,
        string $code,
        array $room,
        Hotel_Booking_Site_Booking_Request $request,
        array $lines,
        array $priced,
        array $window,
        string $idempotencyKey
    ): array {
        return [
            'uuid' => $uuid,
            'code' => $code,
            'branchId' => (int) $room['branchId'],
            'customerName' => $request->customerName,
            'phone' => $request->phone,
            'email' => $request->email,
            'note' => $request->note,
            'adultQuantity' => $request->adultQuantity,
            'childQuantity' => $request->childQuantity,
            // Giờ tường thuật của web (wp_timezone()) — payload KiotViet đổi múi giờ riêng
            // ở push(), xem docblock window().
            'checkInTime' => $window['checkIn']->format('Y-m-d H:i:s'),
            'checkOutTime' => $window['checkOut']->format('Y-m-d H:i:s'),
            'subtotal' => $priced['subtotal'],
            'discount' => $priced['discount'],
            'total' => $priced['total'],
            'status' => Hotel_Booking_Site_Booking_Repository::STATUS_PENDING,
            'linesSnapshot' => (string) wp_json_encode(['lines' => $lines, 'priced' => $priced]),
            // NULL chứ không phải chuỗi rỗng: hai cột là char(36) NULL / text NULL. upsert()
            // trong Repository_Base đã hiểu $value === null thành NULL thật sự.
            'kiotvietOrderUuid' => null,
            'syncError' => null,
            'idempotencyKey' => $idempotencyKey,
            'requestHash' => $request->hash(),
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
