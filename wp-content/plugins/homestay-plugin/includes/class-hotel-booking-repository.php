<?php
defined('ABSPATH') || exit;

final class Hotel_Booking_Repository {
    public function __construct(private wpdb $db) {}

    public static function install(): void {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $table = $wpdb->prefix . 'hotel_';
        dbDelta("CREATE TABLE {$table}orders (uuid char(36) NOT NULL, code varchar(64) NULL, branchId bigint unsigned NULL, status int NULL, customerId bigint unsigned NULL, createdDate datetime NULL, modifiedDate datetime NULL, payload longtext NOT NULL, PRIMARY KEY (uuid), KEY branch_status (branchId,status), KEY createdDate (createdDate)) $charset;");
        dbDelta("CREATE TABLE {$table}order_details (uuid char(36) NOT NULL, orderUuid char(36) NOT NULL, productId bigint unsigned NULL, roomId bigint unsigned NULL, branchId bigint unsigned NULL, status int NULL, productType int NULL, checkInTime datetime NULL, checkOutTime datetime NULL, payload longtext NOT NULL, PRIMARY KEY (uuid), KEY orderUuid (orderUuid), KEY room_status_time (roomId,status,checkInTime,checkOutTime)) $charset;");
        dbDelta("CREATE TABLE {$table}sale_channels (id bigint unsigned NOT NULL, isActive tinyint(1) NULL, payload longtext NOT NULL, PRIMARY KEY (id), KEY isActive (isActive)) $charset;");
        dbDelta("CREATE TABLE {$table}product_cache (productId bigint unsigned NOT NULL, branchId bigint unsigned NOT NULL, payload longtext NOT NULL, cachedAt datetime NOT NULL, expiresAt datetime NOT NULL, PRIMARY KEY (productId,branchId), KEY expiresAt (expiresAt)) $charset;");
        dbDelta("CREATE TABLE {$table}room_class_cache (roomClassId bigint unsigned NOT NULL, branchId bigint unsigned NOT NULL, payload longtext NOT NULL, cachedAt datetime NOT NULL, expiresAt datetime NOT NULL, PRIMARY KEY (roomClassId,branchId), KEY expiresAt (expiresAt)) $charset;");
        dbDelta("CREATE TABLE {$table}booking_intents (id bigint unsigned NOT NULL AUTO_INCREMENT, idempotencyKey varchar(128) NOT NULL, requestHash char(64) NOT NULL, state varchar(16) NOT NULL, orderUuid char(36) NULL, response longtext NULL, createdAt datetime NOT NULL, updatedAt datetime NOT NULL, PRIMARY KEY (id), UNIQUE KEY idempotencyKey (idempotencyKey)) $charset;");
        dbDelta("CREATE TABLE {$table}webhook_events (eventId varchar(64) NOT NULL, eventType varchar(32) NOT NULL, payloadHash char(64) NOT NULL, payload longtext NOT NULL, receivedAt datetime NOT NULL, processedAt datetime NULL, processError text NULL, PRIMARY KEY (eventId), KEY processedAt (processedAt)) $charset;");
        dbDelta("CREATE TABLE {$table}sync_state (resource varchar(64) NOT NULL, cursorValue varchar(255) NULL, lastSyncedAt datetime NULL, lastError text NULL, PRIMARY KEY (resource)) $charset;");
        dbDelta("CREATE TABLE {$table}booking_addons (id bigint unsigned NOT NULL AUTO_INCREMENT, orderUuid char(36) NOT NULL, productId bigint unsigned NOT NULL, quantity int NOT NULL, unitPrice decimal(18,2) NOT NULL, lineTotal decimal(18,2) NOT NULL, syncState varchar(32) NOT NULL, createdAt datetime NOT NULL, PRIMARY KEY (id), KEY orderUuid (orderUuid)) $charset;");
        dbDelta("CREATE TABLE {$table}plugin_order_discounts (id bigint unsigned NOT NULL AUTO_INCREMENT, orderUuid char(36) NOT NULL, ruleCode varchar(64) NOT NULL, amount decimal(18,2) NOT NULL, meta longtext NULL, createdAt datetime NOT NULL, PRIMARY KEY (id), KEY orderUuid (orderUuid)) $charset;");
    }

    public static function request_hash(array $input): string {
        $body = [
            'customerName' => $input['customerName'] ?? null, 'phone' => $input['phone'] ?? null, 'email' => $input['email'] ?? null,
            'branchId' => $input['branchId'] ?? null, 'counterType' => $input['counterType'] ?? null,
            'checkInTime' => $input['checkInTime'] ?? null, 'checkOutTime' => $input['checkOutTime'] ?? null,
            'adultQuantity' => $input['adultQuantity'] ?? null, 'childQuantity' => $input['childQuantity'] ?? null, 'note' => $input['note'] ?? null,
            'roomClasses' => array_map(static fn($x) => ['id' => $x['id'] ?? null, 'quantity' => $x['quantity'] ?? null, 'note' => $x['note'] ?? null], is_array($input['roomClasses'] ?? null) ? $input['roomClasses'] : []),
            'addonItems' => array_map(static fn($x) => ['productId' => $x['productId'] ?? null, 'quantity' => $x['quantity'] ?? null], is_array($input['addonItems'] ?? null) ? $input['addonItems'] : []),
            'payment' => is_array($input['payment'] ?? null) ? ['method' => $input['payment']['method'] ?? null, 'amount' => $input['payment']['amount'] ?? null] : null,
        ];
        return hash('sha256', wp_json_encode($body));
    }

    public function claim_intent(string $key, string $hash): array {
        if ($key === '' || strlen($key) > 128) throw new InvalidArgumentException('Idempotency-Key không hợp lệ.');
        $table = $this->db->prefix . 'hotel_booking_intents';
        $now = current_time('mysql', true);
        $inserted = $this->db->query($this->db->prepare("INSERT IGNORE INTO {$table} (idempotencyKey,requestHash,state,createdAt,updatedAt) VALUES (%s,%s,'processing',%s,%s)", $key, $hash, $now, $now));
        if ($inserted === 1) return ['state' => 'claimed'];
        $row = $this->db->get_row($this->db->prepare("SELECT requestHash,state,response FROM {$table} WHERE idempotencyKey=%s", $key), ARRAY_A);
        if (!is_array($row) || !hash_equals((string) $row['requestHash'], $hash)) return ['state' => 'conflict'];
        if ($row['state'] === 'succeeded') return ['state' => 'replay', 'response' => json_decode((string) $row['response'], true)];
        return ['state' => 'processing'];
    }

    public function complete_intent(string $key, string $orderUuid, array $response): void {
        $table = $this->db->prefix . 'hotel_booking_intents';
        $this->db->query($this->db->prepare("UPDATE {$table} SET state='succeeded',orderUuid=%s,response=%s,updatedAt=%s WHERE idempotencyKey=%s", $orderUuid, wp_json_encode($response), current_time('mysql', true), $key));
    }

    public function fail_intent(string $key): void {
        $table = $this->db->prefix . 'hotel_booking_intents';
        $this->db->query($this->db->prepare("UPDATE {$table} SET state='failed',updatedAt=%s WHERE idempotencyKey=%s", current_time('mysql', true), $key));
    }

    public function mark_intent_unknown(string $key): void {
        $table = $this->db->prefix . 'hotel_booking_intents';
        $this->db->query($this->db->prepare("UPDATE {$table} SET state='unknown',updatedAt=%s WHERE idempotencyKey=%s", current_time('mysql', true), $key));
    }

    public function save_addons(string $orderUuid, array $lines): void {
        $table = $this->db->prefix . 'hotel_booking_addons';
        foreach ($lines as $line) {
            $this->db->query($this->db->prepare("INSERT INTO {$table} (orderUuid,productId,quantity,unitPrice,lineTotal,syncState,createdAt) VALUES (%s,%d,%d,%f,%f,'pending_contract',%s)", $orderUuid, (int) $line['productId'], (int) $line['quantity'], (float) $line['unitPrice'], (float) $line['lineTotal'], current_time('mysql', true)));
        }
    }

    public function upsert_order(array $order): void {
        $uuid = (string) ($order['uuid'] ?? '');
        if ($uuid === '') return;
        $table = $this->db->prefix . 'hotel_orders';
        $this->db->replace($table, ['uuid' => $uuid, 'code' => (string) ($order['code'] ?? ''), 'branchId' => (int) ($order['branchId'] ?? 0), 'status' => (int) ($order['status'] ?? 0), 'customerId' => (int) ($order['customerId'] ?? 0), 'createdDate' => $this->date($order['createdDate'] ?? null), 'modifiedDate' => $this->date($order['modifiedDate'] ?? null), 'payload' => wp_json_encode($order)]);
        foreach (($order['orderDetails'] ?? []) as $detail) {
            if (!is_array($detail) || empty($detail['uuid'])) continue;
            $this->db->replace($this->db->prefix . 'hotel_order_details', ['uuid' => (string) $detail['uuid'], 'orderUuid' => $uuid, 'productId' => (int) ($detail['productId'] ?? 0), 'roomId' => (int) ($detail['roomId'] ?? 0), 'branchId' => (int) ($detail['branchId'] ?? ($order['branchId'] ?? 0)), 'status' => (int) ($detail['status'] ?? 0), 'productType' => (int) ($detail['productType'] ?? 0), 'checkInTime' => $this->date($detail['checkInTime'] ?? null), 'checkOutTime' => $this->date($detail['checkOutTime'] ?? null), 'payload' => wp_json_encode($detail)]);
        }
    }

    public function find_order(string $uuid): ?array {
        $payload = $this->db->get_var($this->db->prepare("SELECT payload FROM {$this->db->prefix}hotel_orders WHERE uuid=%s", $uuid));
        return is_string($payload) ? json_decode($payload, true) : null;
    }

    public function list_orders(array $filters, int $page, int $pageSize): array {
        $where = ['1=1']; $args = [];
        foreach (['branchId' => '%d', 'status' => '%d'] as $field => $format) {
            if (isset($filters[$field]) && $filters[$field] !== '') { $where[] = "{$field}={$format}"; $args[] = (int) $filters[$field]; }
        }
        $sql = "SELECT payload FROM {$this->db->prefix}hotel_orders WHERE " . implode(' AND ', $where) . ' ORDER BY createdDate DESC LIMIT %d OFFSET %d';
        $args[] = $pageSize; $args[] = ($page - 1) * $pageSize;
        $rows = $this->db->get_col($this->db->prepare($sql, ...$args));
        return array_values(array_filter(array_map(static fn($payload) => json_decode((string) $payload, true), $rows)));
    }

    public function store_webhook(array $event, string $raw): bool {
        $eventId = (string) ($event['requestId'] ?? '');
        if ($eventId === '') return false;
        return $this->db->query($this->db->prepare("INSERT IGNORE INTO {$this->db->prefix}hotel_webhook_events (eventId,eventType,payloadHash,payload,receivedAt) VALUES (%s,%s,%s,%s,%s)", $eventId, (string) ($event['eventName'] ?? ''), hash('sha256', $raw), $raw, current_time('mysql', true))) === 1;
    }

    private function date(mixed $value): ?string { $time = is_string($value) ? strtotime($value) : false; return $time === false ? null : gmdate('Y-m-d H:i:s', $time); }
}
