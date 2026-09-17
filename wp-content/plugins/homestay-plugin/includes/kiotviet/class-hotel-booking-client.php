<?php
/**
 * Client KiotViet Hotel: allow-list endpoint, gắn PublicApiKey, retry có kiểm soát.
 *
 * CẢNH BÁO PHẠM VI: base URL và các đường dẫn catalog đang là GIẢ ĐỊNH vì tài liệu
 * được cung cấp mới chỉ gồm 9.1/9.2/9.3/10.1 (db.md §30). Tất cả giả định gom vào đây
 * và ghi trong docs/missing-kiotviet-docs.md để khi có tài liệu chỉ phải sửa một chỗ.
 */
defined('ABSPATH') || exit;

final class Hotel_Booking_Client {
    /** GIẢ ĐỊNH — cần đối chiếu tài liệu. */
    public const ASSUMED_BASE_URL = 'https://api-integration-hotel.kiotviet.vn/public/';

    /**
     * Chỉ được gọi endpoint tài liệu đã công bố (document.md §11).
     * Frontend không bao giờ truyền URL KiotViet.
     */
    private const ALLOWED_PATHS = [
        'branches',
        'room-class',
        'product',
        'pricebook',
        'order',
        'order/list',
        'sale-channels',
    ];

    /**
     * Endpoint có tham số id trên đường dẫn. Chỉ chấp nhận id là số nguyên để không thể
     * chèn đường dẫn tuỳ ý qua biến.
     */
    private const ALLOWED_ID_PATHS = ['customer', 'pricebook', 'room-class', 'order'];

    private const TIMEOUT = 15;
    private const MAX_RETRIES = 2;

    public function __construct(private readonly Hotel_Booking_Transport $transport) {}

    public static function create(): self {
        return new self(new Hotel_Booking_Http_Transport());
    }

    /**
     * @param array<string,mixed> $query
     * @return array<string,mixed>
     */
    public function get(string $path, array $query = []): array {
        return $this->request($path, 'GET', $query, null);
    }

    /**
     * @param array<string,mixed> $body
     * @return array<string,mixed>
     */
    public function post(string $path, array $body): array {
        return $this->request($path, 'POST', [], $body);
    }

    /**
     * @param array<string,mixed> $query
     * @param array<string,mixed>|null $body
     * @return array<string,mixed>
     */
    private function request(string $path, string $method, array $query, ?array $body): array {
        $path = ltrim($path, '/');
        if (!self::is_allowed($path)) {
            throw new Hotel_Booking_Api_Exception('KiotViet endpoint không được phép.');
        }
        $key = Hotel_Booking_Settings::public_api_key();
        if ($key === '') {
            throw new Hotel_Booking_Api_Exception('Chưa cấu hình PublicApiKey KiotViet.');
        }

        $url = self::base_url() . $path;
        if ($query !== []) {
            $url .= '?' . http_build_query($query);
        }
        $headers = ['PublicApiKey' => $key, 'Accept' => 'application/json'];
        $payload = null;
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
            $payload = (string) wp_json_encode($body);
        }

        // Chỉ retry method an toàn. POST /order KHÔNG được retry: KiotViet có thể đã tạo
        // Order trước khi kết nối đứt, retry sẽ tạo booking trùng.
        $attempts = $method === 'GET' ? self::MAX_RETRIES : 0;
        return $this->send_with_retry($url, $method, $headers, $payload, $attempts);
    }

    /**
     * @param array<string,string> $headers
     * @return array<string,mixed>
     */
    private function send_with_retry(string $url, string $method, array $headers, ?string $payload, int $retries): array {
        $attempt = 0;
        while (true) {
            try {
                return $this->decode($this->transport->send($url, $method, $headers, $payload, self::TIMEOUT));
            } catch (Hotel_Booking_Api_Exception $error) {
                if (!$error->is_retryable() || $attempt >= $retries) {
                    throw $error;
                }
                $attempt++;
                usleep(200000 * $attempt);
            }
        }
    }

    /**
     * @param array{status:int,body:string} $response
     * @return array<string,mixed>
     */
    private function decode(array $response): array {
        $status = $response['status'];
        if ($status === 429 || $status >= 500) {
            throw new Hotel_Booking_Api_Exception('KiotViet tạm thời không phản hồi.', $status, true);
        }
        $data = json_decode($response['body'], true);
        if ($status < 200 || $status >= 300) {
            // Message của KiotViet có thể chứa dữ liệu nhạy cảm nên không đưa nguyên văn ra.
            Hotel_Booking_Logger::debug('KiotViet trả lỗi HTTP ' . $status);
            throw new Hotel_Booking_Api_Exception('KiotViet trả về lỗi ' . $status . '.', $status);
        }
        if (!is_array($data)) {
            throw new Hotel_Booking_Api_Exception('KiotViet trả về dữ liệu không hợp lệ.', $status);
        }
        return $data;
    }

    /** Allow-list endpoint (document.md §11). Frontend không bao giờ truyền URL KiotViet. */
    private static function is_allowed(string $path): bool {
        if (in_array($path, self::ALLOWED_PATHS, true)) {
            return true;
        }
        $parts = explode('/', $path);
        return count($parts) === 2
            && in_array($parts[0], self::ALLOWED_ID_PATHS, true)
            && $parts[1] !== ''
            && ctype_digit($parts[1]);
    }

    /** Cho phép override base URL khi chạy sandbox, nhưng KHÔNG nhận từ frontend. */
    public static function base_url(): string {
        $url = defined('HOTEL_BOOKING_KIOTVIET_BASE_URL') && is_string(HOTEL_BOOKING_KIOTVIET_BASE_URL)
            ? HOTEL_BOOKING_KIOTVIET_BASE_URL
            : self::ASSUMED_BASE_URL;
        return trailingslashit($url);
    }

    /**
     * Bóc danh sách bản ghi khỏi lớp bọc response.
     *
     * GIẢ ĐỊNH: tài liệu chưa mô tả quy ước bọc chung nên chấp nhận cả `data` lẫn
     * `result.data` (xem docs/missing-kiotviet-docs.md §2).
     *
     * @param array<string,mixed> $response
     * @return array<int,array<string,mixed>>
     */
    public static function rows(array $response): array {
        $rows = $response['data'] ?? ($response['result']['data'] ?? []);
        if (!is_array($rows)) {
            return [];
        }
        return array_values(array_filter($rows, 'is_array'));
    }

    /**
     * Bóc một object khỏi lớp bọc response.
     *
     * @param array<string,mixed> $response
     * @return array<string,mixed>
     */
    public static function object(array $response): array {
        foreach ([$response['data'] ?? null, $response['result'] ?? null] as $candidate) {
            if (is_array($candidate) && $candidate !== []) {
                return $candidate;
            }
        }
        return $response;
    }
}
