<?php
/**
 * Worker đồng bộ Order (document.md §7, Task 6).
 *
 * Khác bản cũ ở chỗ KHÔNG nuốt lỗi im lặng nữa: mọi thất bại đều được ghi vào
 * hotel_sync_state và hotel_webhook_events.processError để vận hành nhìn thấy.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Order_Sync {
    private const RESOURCE = 'order';
    private const LIST_RESOURCE = 'order_list';

    /** @var array<int,true> Customer đã đồng bộ trong lần chạy hiện tại. */
    private array $syncedCustomerIds = [];

    public function __construct(
        private readonly Hotel_Booking_Order_Gateway $gateway,
        private readonly Hotel_Booking_Customer_Gateway $customers,
        private readonly Hotel_Booking_Order_Repository $orders,
        private readonly Hotel_Booking_Sale_Channel_Repository $saleChannels,
        private readonly Hotel_Booking_Sync_State_Repository $syncState,
        private readonly Hotel_Booking_Webhook_Repository $events
    ) {}

    public static function create(): self {
        return new self(
            Hotel_Booking_Order_Gateway::create(),
            Hotel_Booking_Customer_Gateway::create(),
            Hotel_Booking_Order_Repository::make(),
            Hotel_Booking_Sale_Channel_Repository::make(),
            Hotel_Booking_Sync_State_Repository::make(),
            Hotel_Booking_Webhook_Repository::make()
        );
    }

    /** Tải lại Order từ KiotViet và cập nhật mirror. */
    public function sync_order(string $uuid): bool {
        if ($uuid === '') {
            return false;
        }
        try {
            $order = $this->gateway->order($uuid);
            if (!is_array($order) || empty($order['uuid'])) {
                throw new Hotel_Booking_Api_Exception('KiotViet không trả về Order cho uuid đã cho.');
            }
            $this->orders->upsert_order($order);
            $this->sync_sale_channel($order);
            $this->sync_customer_name($order);
            Hotel_Booking_Catalog_Gateway::invalidate(
                isset($order['branchId']) ? (int) $order['branchId'] : null
            );
            $this->syncState->touch(self::RESOURCE, $uuid);
            return true;
        } catch (Throwable $error) {
            $message = 'Sync Order ' . $uuid . ' thất bại: ' . $error->getMessage();
            Hotel_Booking_Logger::error($message);
            $this->syncState->record_error(self::RESOURCE, $message);
            return false;
        }
    }

    /**
     * Đồng bộ toàn bộ booking hiện có từ KiotViet vào mirror WordPress.
     *
     * Mỗi UUID phải đi qua sync_order() để luôn có Order Detail và Attachment
     * đầy đủ trước khi upsert, kể cả khi response order/list là bản rút gọn.
     *
     * @return array{total:int,synced:int,failed:int,listFailed:bool}
     */
    public function sync_all_orders(): array {
        // Dùng mirror kênh bán khi dựng danh sách; lỗi catalog không làm hỏng import Order.
        $this->sync_sale_channels();
        try {
            $uuids = $this->gateway->all_order_uuids();
        } catch (Throwable $error) {
            $message = 'Không thể tải danh sách Order từ KiotViet: ' . $error->getMessage();
            Hotel_Booking_Logger::error($message);
            $this->syncState->record_error(self::LIST_RESOURCE, $message);

            return [
                'total' => 0,
                'synced' => 0,
                'failed' => 0,
                'listFailed' => true,
            ];
        }

        $synced = 0;
        $failed = 0;
        foreach ($uuids as $uuid) {
            if ($this->sync_order($uuid)) {
                $synced++;
            } else {
                $failed++;
            }
        }

        $this->syncState->touch(self::LIST_RESOURCE);
        if ($failed > 0) {
            $this->syncState->record_error(
                self::LIST_RESOURCE,
                sprintf('Đồng bộ %d/%d Order; %d Order thất bại.', $synced, count($uuids), $failed)
            );
        }

        return [
            'total' => count($uuids),
            'synced' => $synced,
            'failed' => $failed,
            'listFailed' => false,
        ];
    }

    /** Xử lý một webhook đã lưu: lấy uuid rồi đồng bộ, cập nhật processedAt/processError. */
    public function process_webhook(string $eventId): bool {
        if ($eventId === '') {
            return false;
        }
        $payload = $this->events->find_payload($eventId);
        if ($payload === null) {
            $this->events->mark_processed($eventId, 'Không tìm thấy payload của event.');
            return false;
        }
        $event = json_decode($payload, true);
        $uuid = is_array($event) ? self::extract_uuid($event) : '';
        if ($uuid === '') {
            $this->events->mark_processed($eventId, 'Không tìm thấy Order uuid trong payload.');
            return false;
        }
        $ok = $this->sync_order($uuid);
        $this->events->mark_processed($eventId, $ok ? null : 'Sync Order thất bại, xem hotel_sync_state.');
        return $ok;
    }

    /** Đồng bộ danh sách kênh bán (db.md §14 / document.md Task 6). */
    public function sync_sale_channels(): int {
        try {
            $rows = Hotel_Booking_Catalog_Gateway::create()->sale_channels();
            $count = 0;
            foreach ($rows as $row) {
                if ($this->saleChannels->upsert_channel($row)) {
                    $count++;
                }
            }
            $this->syncState->touch('sale_channel');
            return $count;
        } catch (Throwable $error) {
            $message = 'Sync Sale Channel thất bại: ' . $error->getMessage();
            Hotel_Booking_Logger::error($message);
            $this->syncState->record_error('sale_channel', $message);
            return 0;
        }
    }

    /** @param array<string,mixed> $order */
    private function sync_sale_channel(array $order): void {
        $channel = $order['saleChannel'] ?? null;
        if (is_array($channel) && isset($channel['id'])) {
            $this->saleChannels->upsert_channel($channel);
        }
    }

    /** @param array<string,mixed> $order */
    private function sync_customer_name(array $order): void {
        $customerId = isset($order['customerId']) && is_numeric($order['customerId'])
            ? (int) $order['customerId']
            : 0;
        if ($customerId <= 0 || isset($this->syncedCustomerIds[$customerId])) {
            return;
        }
        $this->syncedCustomerIds[$customerId] = true;

        try {
            $customer = $this->customers->customer($customerId);
            $name = isset($customer['name']) && is_scalar($customer['name'])
                ? trim((string) $customer['name'])
                : '';
            if ($name === '') {
                throw new Hotel_Booking_Api_Exception('KiotViet không trả về tên khách hàng.');
            }
            $this->orders->update_customer_name($customerId, $name);
            $this->syncState->touch('customer', (string) $customerId);
        } catch (Throwable $error) {
            $message = 'Sync Customer ' . $customerId . ' thất bại: ' . $error->getMessage();
            Hotel_Booking_Logger::error($message);
            $this->syncState->record_error('customer', $message);
        }
    }

    /** @param array<string,mixed> $event */
    private static function extract_uuid(array $event): string {
        foreach ([$event['data'] ?? null, $event['Data'] ?? null, $event] as $candidate) {
            if (is_array($candidate) && !empty($candidate['uuid']) && is_scalar($candidate['uuid'])) {
                return (string) $candidate['uuid'];
            }
        }
        return '';
    }
}
