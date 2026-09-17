<?php
/**
 * Mirror Order + Order Detail + Attachment.
 *
 * Toàn bộ tên column giữ nguyên 100% theo tài liệu KiotViet (db.md §3, §7, §13).
 * Hai column duy nhất do plugin thêm là `rawPayload` và `syncedAt` (PLUGIN EXTENSION),
 * cùng `orderUuid` ở bảng attachment — xem docs/kiotviet-field-mapping.md.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Order_Repository extends Hotel_Booking_Repository_Base {
    /** 26 field Order theo db.md §3, đúng thứ tự tài liệu. */
    public const ORDER_FIELDS = [
        'uuid', 'customerId', 'purchaseDate', 'code', 'branchId', 'status', 'modifiedDate',
        'retailerId', 'discount', 'soldById', 'createdDate', 'createdBy', 'createdByName',
        'modifiedBy', 'discountRatio', 'total', 'totalPayment', 'surcharge', 'saleChannelId',
        'originVersion', 'historyNote', 'isCompletedPayment', 'adultQuantity', 'childQuantity',
        'subTotal', 'discountValue',
    ];

    /** Field đọc thêm do plugin bổ sung từ Customer API, không thuộc payload Order. */
    private const ORDER_READ_FIELDS = [
        'uuid', 'customerId', 'customerName', 'purchaseDate', 'code', 'branchId', 'status', 'modifiedDate',
        'retailerId', 'discount', 'soldById', 'createdDate', 'createdBy', 'createdByName',
        'modifiedBy', 'discountRatio', 'total', 'totalPayment', 'surcharge', 'saleChannelId',
        'originVersion', 'historyNote', 'isCompletedPayment', 'adultQuantity', 'childQuantity',
        'subTotal', 'discountValue',
    ];

    /** 25 field Order Detail theo db.md §7. */
    public const DETAIL_FIELDS = [
        'id', 'orderId', 'uuid', 'productId', 'quantity', 'price', 'discount', 'createdDate',
        'discountRatio', 'modifiedDate', 'orderUuid', 'isDeleted', 'roomId', 'roomName',
        'checkInTime', 'checkOutTime', 'status', 'productType', 'counterType', 'retailerId',
        'branchId', 'basePrice', 'subTotal', 'parentUuid', 'extraFeeId',
    ];

    /** 4 field Attachment theo db.md §13. */
    public const ATTACHMENT_FIELDS = ['id', 'attachmentUrl', 'fileName', 'createdDate'];

    private const ORDER_INT = [
        'customerId', 'branchId', 'status', 'retailerId', 'soldById', 'createdBy',
        'modifiedBy', 'saleChannelId', 'adultQuantity', 'childQuantity', 'isCompletedPayment',
    ];
    private const ORDER_MONEY = ['discount', 'total', 'totalPayment', 'surcharge', 'subTotal', 'discountValue', 'discountRatio'];
    private const ORDER_DATE = ['purchaseDate', 'modifiedDate', 'createdDate'];

    private const DETAIL_INT = [
        'id', 'orderId', 'productId', 'roomId', 'status', 'productType', 'counterType',
        'retailerId', 'branchId', 'extraFeeId', 'isDeleted',
    ];
    private const DETAIL_MONEY = ['quantity', 'price', 'discount', 'basePrice', 'subTotal', 'discountRatio'];
    private const DETAIL_DATE = ['createdDate', 'modifiedDate', 'checkInTime', 'checkOutTime'];

    /**
     * Ghi Order kèm toàn bộ Order Detail và Attachment đi cùng response.
     *
     * @param array<string,mixed> $order
     */
    public function upsert_order(array $order): bool {
        $uuid = self::text_or_null($order['uuid'] ?? null);
        if ($uuid === null) {
            return false;
        }
        $row = $this->map($order, self::ORDER_FIELDS, self::ORDER_INT, self::ORDER_MONEY, self::ORDER_DATE);
        $row['rawPayload'] = (string) wp_json_encode($order);
        $row['syncedAt'] = Hotel_Booking_DateTime::utc_now();
        $ok = $this->upsert($this->table('hotel_orders'), $row, self::ORDER_INT);

        foreach ($this->collection($order, ['orderDetails', 'details']) as $detail) {
            $this->upsert_detail($detail, $uuid, self::int_or_null($order['branchId'] ?? null));
        }
        foreach ($this->collection($order, ['attachments', 'orderAttachments']) as $attachment) {
            $this->upsert_attachment($attachment, $uuid);
        }
        return $ok;
    }

    /** @param array<string,mixed> $detail */
    public function upsert_detail(array $detail, string $orderUuid, ?int $fallbackBranchId = null): bool {
        if (self::text_or_null($detail['uuid'] ?? null) === null) {
            return false;
        }
        $detail['orderUuid'] = $detail['orderUuid'] ?? $orderUuid;
        $detail['branchId'] = $detail['branchId'] ?? $fallbackBranchId;
        $row = $this->map($detail, self::DETAIL_FIELDS, self::DETAIL_INT, self::DETAIL_MONEY, self::DETAIL_DATE);
        $row['rawPayload'] = (string) wp_json_encode($detail);
        $row['syncedAt'] = Hotel_Booking_DateTime::utc_now();
        return $this->upsert($this->table('hotel_order_details'), $row, self::DETAIL_INT);
    }

    /** @param array<string,mixed> $attachment */
    public function upsert_attachment(array $attachment, string $orderUuid): bool {
        if (self::int_or_null($attachment['id'] ?? null) === null) {
            return false;
        }
        $row = $this->map($attachment, self::ATTACHMENT_FIELDS, ['id'], [], ['createdDate']);
        $row['orderUuid'] = $orderUuid;
        $row['rawPayload'] = (string) wp_json_encode($attachment);
        return $this->upsert($this->table('hotel_order_attachments'), $row, ['id']);
    }

    /**
     * Đọc một Order từ cột mirror (KHÔNG đọc rawPayload) kèm detail và attachment.
     *
     * @return array<string,mixed>|null
     */
    public function find(string $uuid): ?array {
        $columns = '`' . implode('`,`', self::ORDER_READ_FIELDS) . '`';
        $order = $this->db->get_row(
            $this->db->prepare("SELECT {$columns} FROM `{$this->table('hotel_orders')}` WHERE uuid = %s", $uuid),
            ARRAY_A
        );
        if (!is_array($order)) {
            return null;
        }
        $order['orderDetails'] = $this->details($uuid);
        $order['attachments'] = $this->attachments($uuid);
        return $order;
    }

    /** Cập nhật tên đã xác minh từ Customer API cho toàn bộ booking của khách. */
    public function update_customer_name(int $customerId, string $customerName): bool {
        if ($customerId <= 0 || $customerName === '') {
            return false;
        }
        return $this->db->update(
            $this->table('hotel_orders'),
            ['customerName' => $customerName],
            ['customerId' => $customerId],
            ['%s'],
            ['%d']
        ) !== false;
    }

    /** @return array<int,array<string,mixed>> */
    public function details(string $orderUuid): array {
        $columns = '`' . implode('`,`', self::DETAIL_FIELDS) . '`';
        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT {$columns} FROM `{$this->table('hotel_order_details')}` WHERE orderUuid = %s ORDER BY id ASC",
                $orderUuid
            ),
            ARRAY_A
        );
        return is_array($rows) ? $rows : [];
    }

    /** @return array<int,array<string,mixed>> */
    public function attachments(string $orderUuid): array {
        $columns = '`' . implode('`,`', self::ATTACHMENT_FIELDS) . '`';
        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT {$columns} FROM `{$this->table('hotel_order_attachments')}` WHERE orderUuid = %s ORDER BY id ASC",
                $orderUuid
            ),
            ARRAY_A
        );
        return is_array($rows) ? $rows : [];
    }

    /**
     * Thời gian lưu trú đầu/cuối của các booking trên một trang admin.
     *
     * @param array<int,string> $orderUuids
     * @return array<string,array{checkInTime:string,checkOutTime:string}>
     */
    public function stay_times(array $orderUuids): array {
        $orderUuids = array_values(array_unique(array_filter($orderUuids, [self::class, 'is_uuid'])));
        if ($orderUuids === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($orderUuids), '%s'));
        $table = $this->table('hotel_order_details');
        $sql = "SELECT orderUuid, MIN(checkInTime) AS checkInTime, MAX(checkOutTime) AS checkOutTime
FROM `{$table}`
WHERE orderUuid IN ({$placeholders})
AND (isDeleted IS NULL OR isDeleted = 0)
GROUP BY orderUuid";
        $rows = $this->db->get_results($this->db->prepare($sql, ...$orderUuids), ARRAY_A);
        $times = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $uuid = is_string($row['orderUuid'] ?? null) ? $row['orderUuid'] : '';
            if ($uuid === '') {
                continue;
            }
            $times[$uuid] = [
                'checkInTime' => (string) ($row['checkInTime'] ?? ''),
                'checkOutTime' => (string) ($row['checkOutTime'] ?? ''),
            ];
        }
        return $times;
    }

    /**
     * Danh sách booking, phân trang bằng cursor (createdDate + uuid) để không lệch khi
     * có bản ghi mới chèn vào giữa lúc frontend đang duyệt.
     *
     * @param array{branchId?:int|null,status?:int|null,createdFrom?:string|null,createdTo?:string|null,cursor?:string|null} $filters
     * @return array{items:array<int,array<string,mixed>>,nextCursor:string|null}
     */
    public function paginate(array $filters, int $pageSize): array {
        [$where, $args] = $this->build_where($filters);
        $cursor = self::decode_cursor($filters['cursor'] ?? null);
        if ($cursor !== null) {
            $where[] = '(createdDate < %s OR (createdDate = %s AND uuid < %s))';
            $args[] = $cursor['createdDate'];
            $args[] = $cursor['createdDate'];
            $args[] = $cursor['uuid'];
        }
        $columns = '`' . implode('`,`', self::ORDER_READ_FIELDS) . '`';
        $sql = "SELECT {$columns} FROM `{$this->table('hotel_orders')}` WHERE " . implode(' AND ', $where)
            . ' ORDER BY createdDate DESC, uuid DESC LIMIT %d';
        $args[] = $pageSize + 1;
        $rows = $this->db->get_results($this->db->prepare($sql, ...$args), ARRAY_A);
        $rows = is_array($rows) ? $rows : [];

        $nextCursor = null;
        if (count($rows) > $pageSize) {
            $rows = array_slice($rows, 0, $pageSize);
            $last = $rows[count($rows) - 1];
            $nextCursor = self::encode_cursor((string) ($last['createdDate'] ?? ''), (string) ($last['uuid'] ?? ''));
        }
        return ['items' => $rows, 'nextCursor' => $nextCursor];
    }

    /**
     * Điều kiện WHERE dùng chung cho phân trang cursor (REST) và offset (admin).
     *
     * @param array<string,mixed> $filters
     * @return array{0:string[],1:array<int,mixed>}
     */
    private function build_where(array $filters): array {
        $where = ['1=1'];
        $args = [];
        if (!empty($filters['branchId'])) {
            $where[] = 'branchId = %d';
            $args[] = (int) $filters['branchId'];
        }
        if (isset($filters['status']) && $filters['status'] !== null && $filters['status'] !== '') {
            $where[] = 'status = %d';
            $args[] = (int) $filters['status'];
        }
        if (!empty($filters['createdFrom'])) {
            $where[] = 'createdDate >= %s';
            $args[] = (string) $filters['createdFrom'];
        }
        if (!empty($filters['createdTo'])) {
            $where[] = 'createdDate <= %s';
            $args[] = (string) $filters['createdTo'];
        }
        if (!empty($filters['search'])) {
            // Chỉ tìm theo mã đặt phòng và uuid — hai field không phải dữ liệu cá nhân.
            $like = '%' . $this->db->esc_like((string) $filters['search']) . '%';
            $where[] = '(code LIKE %s OR uuid LIKE %s)';
            $args[] = $like;
            $args[] = $like;
        }
        return [$where, $args];
    }

    /**
     * Phân trang theo offset cho màn hình quản trị.
     *
     * REST dùng cursor để không lệch khi có bản ghi mới chèn vào giữa, nhưng giao diện
     * admin cần số trang và tổng số bản ghi nên dùng offset.
     *
     * @param array<string,mixed> $filters
     * @return array<int,array<string,mixed>>
     */
    public function search(array $filters, int $perPage, int $offset): array {
        [$where, $args] = $this->build_where($filters);
        $columns = '`' . implode('`,`', self::ORDER_READ_FIELDS) . '`';
        $sql = "SELECT {$columns} FROM `{$this->table('hotel_orders')}` WHERE " . implode(' AND ', $where)
            . ' ORDER BY createdDate DESC, uuid DESC LIMIT %d OFFSET %d';
        $args[] = max(1, $perPage);
        $args[] = max(0, $offset);
        $rows = $this->db->get_results($this->db->prepare($sql, ...$args), ARRAY_A);
        return is_array($rows) ? $rows : [];
    }

    /**
     * Tổng số bản ghi khớp bộ lọc.
     *
     * @param array<string,mixed> $filters
     */
    public function count(array $filters): int {
        [$where, $args] = $this->build_where($filters);
        $sql = "SELECT COUNT(*) FROM `{$this->table('hotel_orders')}` WHERE " . implode(' AND ', $where);
        $total = $args === []
            ? $this->db->get_var($sql)
            : $this->db->get_var($this->db->prepare($sql, ...$args));
        return is_numeric($total) ? (int) $total : 0;
    }

    /** Số booking theo từng trạng thái, dùng cho bộ lọc nhanh ở admin. */
    /**
     * Offset pagination for the booking dashboard's local mirror filters.
     *
     * @param array<string,mixed> $filters
     * @return array<int,array<string,mixed>>
     */
    public function search_admin(array $filters, int $limit, int $offset): array {
        [$join, $where, $args, $orderBy, $order] = $this->admin_query_parts($filters);
        $columns = 'o.`' . implode('`,o.`', self::ORDER_READ_FIELDS) . '`';
        $sql = "SELECT {$columns} FROM `{$this->table('hotel_orders')}` o{$join} WHERE " . implode(' AND ', $where)
            . " ORDER BY {$orderBy} {$order}, o.uuid DESC LIMIT %d OFFSET %d";
        $args[] = max(1, $limit);
        $args[] = max(0, $offset);
        $rows = $this->db->get_results($this->db->prepare($sql, ...$args), ARRAY_A);
        return is_array($rows) ? $rows : [];
    }

    /**
     * @param array<string,mixed> $filters
     */
    public function count_admin(array $filters): int {
        [$join, $where, $args] = $this->admin_query_parts($filters);
        $sql = "SELECT COUNT(*) FROM `{$this->table('hotel_orders')}` o{$join} WHERE " . implode(' AND ', $where);
        $total = $args === []
            ? $this->db->get_var($sql)
            : $this->db->get_var($this->db->prepare($sql, ...$args));
        return is_numeric($total) ? (int) $total : 0;
    }

    /**
     * @param array<string,mixed> $filters
     * @return Generator<int,array<string,mixed>>
     */
    public function stream_admin(array $filters, int $batchSize): Generator {
        $batchSize = max(1, $batchSize);
        $offset = 0;
        do {
            $rows = $this->search_admin($filters, $batchSize, $offset);
            $stayTimes = $this->stay_times(array_column($rows, 'uuid'));
            foreach ($rows as $row) {
                $uuid = (string) ($row['uuid'] ?? '');
                yield array_merge($row, $stayTimes[$uuid] ?? []);
            }
            $count = count($rows);
            $offset += $count;
        } while ($count === $batchSize);
    }

    /** @return array<int,int> */
    public function admin_branch_ids(): array {
        $rows = $this->db->get_col(
            "SELECT DISTINCT branchId FROM `{$this->table('hotel_orders')}` WHERE branchId > 0 ORDER BY branchId ASC"
        );
        $branchIds = [];
        foreach (is_array($rows) ? $rows : [] as $branchId) {
            if (is_numeric($branchId) && (int) $branchId > 0) {
                $branchIds[] = (int) $branchId;
            }
        }
        return array_values(array_unique($branchIds));
    }

    /**
     * @param array<string,mixed> $filters
     * @return array{0:string,1:string[],2:array<int,mixed>,3:string,4:string}
     */
    private function admin_query_parts(array $filters): array {
        $where = ['1=1'];
        $args = [];
        if (!empty($filters['branchId'])) {
            $where[] = 'o.branchId = %d';
            $args[] = (int) $filters['branchId'];
        }
        if (isset($filters['status']) && $filters['status'] !== null && $filters['status'] !== '') {
            $where[] = 'o.status = %d';
            $args[] = (int) $filters['status'];
        }
        if (!empty($filters['saleChannelId'])) {
            $where[] = 'o.saleChannelId = %d';
            $args[] = (int) $filters['saleChannelId'];
        }
        if (($filters['payment'] ?? null) === 'paid' || ($filters['payment'] ?? null) === 'unpaid') {
            $where[] = 'o.isCompletedPayment = %d';
            $args[] = $filters['payment'] === 'paid' ? 1 : 0;
        }
        foreach (['createdFrom' => '>=', 'createdTo' => '<='] as $filter => $operator) {
            if (!empty($filters[$filter])) {
                $where[] = "o.createdDate {$operator} %s";
                $args[] = (string) $filters[$filter];
            }
        }
        if (!empty($filters['search'])) {
            $like = '%' . $this->db->esc_like((string) $filters['search']) . '%';
            $where[] = '(o.code LIKE %s OR o.customerName LIKE %s)';
            $args[] = $like;
            $args[] = $like;
        }

        $stayRequested = in_array((string) ($filters['orderby'] ?? ''), ['checkInTime', 'checkOutTime'], true);
        foreach (['checkInFrom', 'checkInTo', 'checkOutFrom', 'checkOutTo'] as $filter) {
            if (!empty($filters[$filter])) {
                $stayRequested = true;
                $column = str_starts_with($filter, 'checkIn') ? 'checkInTime' : 'checkOutTime';
                $operator = str_ends_with($filter, 'From') ? '>=' : '<=';
                $where[] = "stay.{$column} {$operator} %s";
                $args[] = (string) $filters[$filter];
            }
        }

        $join = '';
        if ($stayRequested) {
            $details = $this->table('hotel_order_details');
            $join = " LEFT JOIN (SELECT orderUuid, MIN(checkInTime) AS checkInTime, MAX(checkOutTime) AS checkOutTime FROM `{$details}` WHERE isDeleted IS NULL OR isDeleted = 0 GROUP BY orderUuid) stay ON stay.orderUuid = o.uuid";
        }

        $orderBy = match ($filters['orderby'] ?? null) {
            'code' => 'o.code',
            'customerName' => 'o.customerName',
            'saleChannel' => 'o.saleChannelId',
            'checkInTime' => 'stay.checkInTime',
            'checkOutTime' => 'stay.checkOutTime',
            'total' => 'o.total',
            default => 'o.createdDate',
        };
        $order = ($filters['order'] ?? null) === 'ASC' ? 'ASC' : 'DESC';

        return [$join, $where, $args, $orderBy, $order];
    }

    public function count_by_status(): array {
        $rows = $this->db->get_results(
            "SELECT status, COUNT(*) AS total FROM `{$this->table('hotel_orders')}` GROUP BY status",
            ARRAY_A
        );
        $out = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $out[(int) ($row['status'] ?? 0)] = (int) ($row['total'] ?? 0);
        }
        return $out;
    }

    /**
     * Phát hiện double-booking trên dữ liệu mirror (db.md §20).
     *
     * Logic overlap đúng theo tài liệu:
     *   requestedCheckIn < existingCheckOut AND requestedCheckOut > existingCheckIn
     *
     * LƯU Ý PHẠM VI: đây là logic của plugin, KHÔNG phải quy tắc của KiotViet. Vì khách
     * không chọn roomId khi đặt (document.md §1) nên hàm này dùng để GIÁM SÁT sau khi
     * sync, không dùng để chặn lúc tạo booking.
     *
     * @return array<int,array<string,mixed>>
     */
    public function find_overlaps(int $roomId, string $checkInTime, string $checkOutTime, string $excludeUuid = ''): array {
        $table = $this->table('hotel_order_details');
        $sql = "SELECT `uuid`,`orderUuid`,`roomId`,`roomName`,`checkInTime`,`checkOutTime`,`status`
FROM `{$table}`
WHERE roomId = %d
AND (isDeleted IS NULL OR isDeleted = 0)
AND status IN (1,2,5)
AND checkInTime < %s
AND checkOutTime > %s
AND uuid <> %s";
        $rows = $this->db->get_results(
            $this->db->prepare($sql, $roomId, $checkOutTime, $checkInTime, $excludeUuid),
            ARRAY_A
        );
        return is_array($rows) ? $rows : [];
    }

    /**
     * Chuẩn hoá payload KiotViet thành row DB, chỉ giữ đúng field tài liệu công bố.
     *
     * @param array<string,mixed> $source
     * @param string[] $fields
     * @param string[] $intFields
     * @param string[] $moneyFields
     * @param string[] $dateFields
     * @return array<string,mixed>
     */
    private function map(array $source, array $fields, array $intFields, array $moneyFields, array $dateFields): array {
        $row = [];
        foreach ($fields as $field) {
            $value = $source[$field] ?? null;
            if (in_array($field, $dateFields, true)) {
                $row[$field] = Hotel_Booking_DateTime::for_storage($value);
            } elseif (in_array($field, $moneyFields, true)) {
                $row[$field] = self::money_or_null($value);
            } elseif ($field === 'isDeleted' || $field === 'isCompletedPayment') {
                $row[$field] = self::bool_or_null($value);
            } elseif (in_array($field, $intFields, true)) {
                $row[$field] = self::int_or_null($value);
            } else {
                $row[$field] = self::text_or_null($value);
            }
        }
        return $row;
    }

    /**
     * @param array<string,mixed> $source
     * @param string[] $keys
     * @return array<int,array<string,mixed>>
     */
    private function collection(array $source, array $keys): array {
        foreach ($keys as $key) {
            if (is_array($source[$key] ?? null)) {
                return array_values(array_filter($source[$key], 'is_array'));
            }
        }
        return [];
    }

    private static function encode_cursor(string $createdDate, string $uuid): string {
        return rtrim(strtr(base64_encode($createdDate . '|' . $uuid), '+/', '-_'), '=');
    }

    private static function is_uuid(mixed $value): bool {
        return is_string($value) && (bool) preg_match(
            '/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/',
            $value
        );
    }

    /** @return array{createdDate:string,uuid:string}|null */
    private static function decode_cursor(mixed $cursor): ?array {
        if (!is_string($cursor) || $cursor === '') {
            return null;
        }
        $decoded = base64_decode(strtr($cursor, '-_', '+/'), true);
        if (!is_string($decoded) || !str_contains($decoded, '|')) {
            return null;
        }
        [$createdDate, $uuid] = explode('|', $decoded, 2);
        if (Hotel_Booking_DateTime::try_parse($createdDate) === null) {
            return null;
        }
        return ['createdDate' => $createdDate, 'uuid' => $uuid];
    }
}
