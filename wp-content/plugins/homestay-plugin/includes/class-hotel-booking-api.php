<?php
defined('ABSPATH') || exit;

final class Hotel_Booking_Api {
    private const BASE_URL = 'https://api-integration-hotel.kiotviet.vn/public/';
    private const ALLOWED_PATHS = ['branches', 'room-class', 'product', 'pricebook', 'order', 'order/list', 'sale-channels'];

    public function request(string $path, string $method = 'GET', ?array $body = null): array {
        $path = ltrim($path, '/');
        $route = explode('?', $path, 2)[0];
        if (!in_array($route, self::ALLOWED_PATHS, true)) {
            throw new InvalidArgumentException('KiotViet endpoint không được phép.');
        }
        $key = (string) get_option('hotel_booking_public_api_key', '');
        if ($key === '') {
            throw new RuntimeException('Chưa cấu hình PublicApiKey KiotViet.');
        }
        $args = ['method' => $method, 'timeout' => 15, 'headers' => ['PublicApiKey' => $key, 'Accept' => 'application/json']];
        if ($body !== null) {
            $args['headers']['Content-Type'] = 'application/json';
            $args['body'] = wp_json_encode($body);
        }
        $response = wp_remote_request(self::BASE_URL . $path, $args);
        if (is_wp_error($response)) {
            throw new RuntimeException('Không thể kết nối KiotViet.');
        }
        $status = (int) wp_remote_retrieve_response_code($response);
        $data = json_decode((string) wp_remote_retrieve_body($response), true);
        if ($status < 200 || $status >= 300 || !is_array($data)) {
            throw new RuntimeException('KiotViet trả về lỗi ' . $status . '.');
        }
        return $data;
    }

    public function branches(): array { return $this->request('branches?' . http_build_query(['pageSize' => 100, 'pageIndex' => 1])); }
    public function room_classes(int $branchId, string $start, string $end): array { return $this->request('room-class?' . http_build_query(['branchIds[]' => $branchId, 'startDate' => $start, 'endDate' => $end, 'pageSize' => 100, 'pageIndex' => 1])); }
    public function products(int $branchId, array $filters = []): array { return $this->request('product?' . http_build_query(array_merge(['branchId' => $branchId, 'pageSize' => 100, 'pageIndex' => 1], $filters))); }
    public function pricebook(array $filters = []): array { return $this->request('pricebook?' . http_build_query(array_merge(['pageSize' => 100, 'pageIndex' => 1], $filters))); }
    public function create_order(array $payload): array { return $this->request('order', 'POST', $payload); }
    public function order(string $uuid): array { if ($uuid === '') throw new InvalidArgumentException('Order uuid không hợp lệ.'); return $this->request('order?' . http_build_query(['uuid' => $uuid])); }
    public function orders(array $filters): array { return $this->request('order/list?' . http_build_query($filters)); }
    public function sale_channels(array $filters = []): array { return $this->request('sale-channels?' . http_build_query(array_merge(['pageSize' => 100, 'pageIndex' => 1], $filters))); }
}
